<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateFlashcardLearningObject;
use App\Jobs\GenerateMindmapLearningObject;
use App\Jobs\GenerateQuizLearningObject;
use App\Jobs\GenerateSlideLearningObject;
use App\Models\Course;
use App\Models\DocumentSection;
use App\Models\LearningObject;
use App\Models\LearningObjectGenerationRun;
use App\Models\LearningObjectVersion;
use App\Models\Quiz;
use App\Services\ClassSectionScope;
use App\Services\SystemSettingService;
use App\Services\TopicGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LearningObjectController
{
    /**
     * Lấy danh sách học liệu của khóa học theo quyền của giảng viên hoặc sinh viên.
     */
    public function index(Request $request, Course $course): JsonResponse
    {
        $this->ensureCourseAccess($request, $course);
        $query = $course->learningObjects()->with(['creator:id,name', 'classSection', 'quiz', 'latestVersion', 'publishedVersion', 'latestGenerationRun'])->withMax('versions', 'version_number');
        $scope = app(ClassSectionScope::class);
        if ($request->user()->role === 'student') {
            // A student only lists published objects of their own section.
            $query->where('status', 'published')->where('class_section_id', $scope->studentSectionId($course, $request->user()));
        } elseif ($section = $scope->optionalFilter($request, $course)) {
            $query->where('class_section_id', $section->id);
        }

        $objects = $query->latest()->get()->map(fn (LearningObject $object) => $this->summary($object));
        return response()->json(['learning_objects' => $objects]);
    }

    /**
     * Tạo học liệu bài kiểm tra (quiz) mới và đưa tác vụ sinh nội dung AI vào hàng đợi.
     */
    public function storeQuiz(Request $request, Course $course): JsonResponse
    {
        $this->ensureOwner($request, $course);
        if ($blocked = app(SystemSettingService::class)->ensureGenerationAllowed($request->user())) {
            return response()->json(['message' => $blocked], 429);
        }
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'topic' => ['required', 'string', 'min:3', 'max:500'],
            'difficulty' => ['required', 'in:easy,medium,hard'],
            'question_count' => ['required', 'integer', 'min:3', 'max:20'],
            'document_ids' => ['nullable', 'array', 'max:50'],
            'document_ids.*' => ['integer'],
            'top_k' => ['nullable', 'integer', 'min:3', 'max:15'],
            'scope_mode' => ['nullable', 'in:topic,whole_document'],
            'section_ids' => ['nullable', 'array', 'max:100'],
            'section_ids.*' => ['integer'],
            'time_limit_minutes' => ['nullable', 'integer', 'min:1', 'max:480'],
            'passing_score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'request_id' => ['required', 'uuid'],
        ]);
        $section = app(ClassSectionScope::class)->sectionForCreation($request, $course);
        $documentIds = array_values(array_unique($data['document_ids'] ?? []));
        if (($data['scope_mode'] ?? 'topic') === 'whole_document' && $documentIds === []) {
            return response()->json(['message' => 'Hãy chọn ít nhất một tài liệu đã xử lý để tổng hợp toàn tài liệu.'], 422);
        }
        if ($documentIds !== [] && $course->documents()->whereIn('id', $documentIds)->where('processing_status', 'processed')->count() !== count($documentIds)) {
            return response()->json(['message' => 'Mọi tài liệu được chọn phải thuộc khóa học này và đã xử lý xong.'], 422);
        }
        $sectionKeys = DocumentSection::scopeKeys($course, $documentIds, ($data['scope_mode'] ?? 'topic') === 'whole_document' ? ($data['section_ids'] ?? []) : []);
        if ($sectionKeys === null) {
            return response()->json(['message' => 'Chương đã chọn không thuộc các tài liệu đã chọn. Hãy tải lại trang và chọn lại.'], 422);
        }

        $existingRun = LearningObjectGenerationRun::with('learningObject')->where('request_id', $data['request_id'])->first();
        if ($existingRun) {
            abort_unless($existingRun->learningObject->course_id === $course->id && $existingRun->learningObject->created_by === $request->user()->id, 409);
            return response()->json(['learning_object' => $this->detail($existingRun->learningObject)], 202);
        }

        $parameters = [
            'topic' => $data['topic'],
            'difficulty' => $data['difficulty'],
            'question_count' => $data['question_count'],
            'document_ids' => $documentIds,
            'top_k' => $data['top_k'] ?? 8,
            'scope_mode' => $data['scope_mode'] ?? 'topic',
            'section_keys' => $sectionKeys,
            'requested_title' => $data['title'] ?? null,
            'requested_description' => $data['description'] ?? null,
            'time_limit_minutes' => $data['time_limit_minutes'] ?? null,
            'passing_score' => $data['passing_score'] ?? 60,
        ];
        if ($rejection = $this->topicRejection($course, 'quiz', $parameters)) {
            return $rejection;
        }

        [$learningObject, $run] = DB::transaction(function () use ($request, $course, $data, $parameters, $section) {
            $object = LearningObject::create([
                'course_id' => $course->id,
                'class_section_id' => $section->id,
                'type' => 'quiz',
                'title' => ($data['title'] ?? null) ?: 'Quiz: '.$data['topic'],
                'description' => $data['description'] ?? null,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);
            $run = $object->generationRuns()->create([
                'request_id' => $data['request_id'],
                'attempt_number' => 1,
                'status' => 'queued',
                'generation_params' => $parameters,
            ]);
            return [$object, $run];
        });
        $this->dispatchGeneration($learningObject, $run);

        return response()->json(['learning_object' => $this->detail($learningObject->fresh())], 202);
    }

    /**
     * Tạo bộ thẻ ghi nhớ (flashcard) mới và đưa tác vụ sinh nội dung AI vào hàng đợi.
     */
    public function storeFlashcards(Request $request, Course $course): JsonResponse
    {
        $this->ensureOwner($request, $course);
        if ($blocked = app(SystemSettingService::class)->ensureGenerationAllowed($request->user())) {
            return response()->json(['message' => $blocked], 429);
        }
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'topic' => ['required', 'string', 'min:3', 'max:500'],
            'difficulty' => ['required', 'in:easy,medium,hard'],
            'card_count' => ['required', 'integer', 'min:5', 'max:15'],
            'document_ids' => ['nullable', 'array', 'max:50'],
            'document_ids.*' => ['integer'],
            'top_k' => ['nullable', 'integer', 'min:3', 'max:15'],
            'max_pages' => ['nullable', 'integer', 'min:1', 'max:10'],
            'scope_mode' => ['nullable', 'in:topic,whole_document'],
            'section_ids' => ['nullable', 'array', 'max:100'],
            'section_ids.*' => ['integer'],
            'request_id' => ['required', 'uuid'],
        ]);
        $section = app(ClassSectionScope::class)->sectionForCreation($request, $course);
        $documentIds = array_values(array_unique($data['document_ids'] ?? []));
        if (($data['scope_mode'] ?? 'topic') === 'whole_document' && $documentIds === []) {
            return response()->json(['message' => 'Hãy chọn ít nhất một tài liệu đã xử lý để tổng hợp toàn tài liệu.'], 422);
        }
        if ($documentIds !== [] && $course->documents()->whereIn('id', $documentIds)->where('processing_status', 'processed')->count() !== count($documentIds)) {
            return response()->json(['message' => 'Mọi tài liệu được chọn phải thuộc khóa học này và đã xử lý xong.'], 422);
        }
        $sectionKeys = DocumentSection::scopeKeys($course, $documentIds, ($data['scope_mode'] ?? 'topic') === 'whole_document' ? ($data['section_ids'] ?? []) : []);
        if ($sectionKeys === null) {
            return response()->json(['message' => 'Chương đã chọn không thuộc các tài liệu đã chọn. Hãy tải lại trang và chọn lại.'], 422);
        }

        $existingRun = LearningObjectGenerationRun::with('learningObject')->where('request_id', $data['request_id'])->first();
        if ($existingRun) {
            abort_unless($existingRun->learningObject->course_id === $course->id && $existingRun->learningObject->created_by === $request->user()->id, 409);
            return response()->json(['learning_object' => $this->detail($existingRun->learningObject)], 202);
        }

        $parameters = [
            'topic' => $data['topic'],
            'difficulty' => $data['difficulty'],
            'card_count' => $data['card_count'],
            'document_ids' => $documentIds,
            'top_k' => $data['top_k'] ?? 10,
            'max_pages' => $data['max_pages'] ?? 5,
            'scope_mode' => $data['scope_mode'] ?? 'topic',
            'section_keys' => $sectionKeys,
            'requested_title' => $data['title'] ?? null,
            'requested_description' => $data['description'] ?? null,
        ];
        if ($rejection = $this->topicRejection($course, 'flashcard', $parameters)) {
            return $rejection;
        }

        [$learningObject, $run] = DB::transaction(function () use ($request, $course, $data, $parameters, $section) {
            $object = LearningObject::create([
                'course_id' => $course->id,
                'class_section_id' => $section->id,
                'type' => 'flashcard',
                'title' => ($data['title'] ?? null) ?: 'Flashcard: '.$data['topic'],
                'description' => $data['description'] ?? null,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);
            $run = $object->generationRuns()->create([
                'request_id' => $data['request_id'],
                'attempt_number' => 1,
                'status' => 'queued',
                'generation_params' => $parameters,
            ]);
            return [$object, $run];
        });
        $this->dispatchGeneration($learningObject, $run);

        return response()->json(['learning_object' => $this->detail($learningObject->fresh())], 202);
    }

    /**
     * Tạo học liệu sơ đồ tư duy (mindmap) mới và đưa vào hàng đợi sinh nội dung.
     */
    public function storeMindmap(Request $request, Course $course): JsonResponse
    {
        return $this->storeVersionedLearningObject($request, $course, 'mindmap');
    }

    /**
     * Tạo học liệu bài giảng (slide) mới và đưa vào hàng đợi sinh nội dung.
     */
    public function storeSlides(Request $request, Course $course): JsonResponse
    {
        return $this->storeVersionedLearningObject($request, $course, 'slide');
    }

    /**
     * Thử tạo lại học liệu khi lần sinh nội dung trước bị lỗi và chưa có dữ liệu lưu.
     */
    public function retryGeneration(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->ensureObjectCourse($course, $learningObject);
        $this->ensureOwner($request, $course);
        if ($blocked = app(SystemSettingService::class)->ensureGenerationAllowed($request->user())) {
            return response()->json(['message' => $blocked], 429);
        }
        $latest = $learningObject->generationRuns()->latest('attempt_number')->firstOrFail();
        $hasPersistedContent = $learningObject->type === 'quiz'
            ? $learningObject->quiz()->exists()
            : $learningObject->versions()->exists();
        abort_unless($latest->status === 'failed' && !$hasPersistedContent, 422, 'Chỉ có thể thử lại lần tạo học liệu đã bị lỗi.');
        if ($rejection = $this->topicRejection($course, $learningObject->type, $latest->generation_params ?? [])) {
            return $rejection;
        }

        $run = $learningObject->generationRuns()->create([
            'request_id' => (string) Str::uuid(),
            'attempt_number' => $latest->attempt_number + 1,
            'status' => 'queued',
            'generation_params' => $latest->generation_params,
        ]);
        $this->dispatchGeneration($learningObject, $run);

        return response()->json(['learning_object' => $this->detail($learningObject->fresh())], 202);
    }

    /**
     * Tạo phiên bản nội dung mới cho học liệu bằng AI dựa trên tham số cập nhật.
     */
    public function regenerate(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->ensureObjectCourse($course, $learningObject);
        $this->ensureOwner($request, $course);
        if ($blocked = app(SystemSettingService::class)->ensureGenerationAllowed($request->user())) {
            return response()->json(['message' => $blocked], 429);
        }
        abort_if($learningObject->status === 'archived', 422, 'Không thể tạo lại học liệu đã lưu trữ.');
        abort_if($learningObject->generationRuns()->whereIn('status', ['queued', 'generating'])->exists(), 409, 'Học liệu này đang được tạo. Vui lòng chờ hoàn tất.');

        $latestVersion = $learningObject->versions()->latest('version_number')->firstOrFail();
        $base = $latestVersion->generation_params ?? [];
        $rules = [
            'request_id' => ['required', 'uuid'],
            'topic' => ['nullable', 'string', 'min:3', 'max:500'],
            'difficulty' => ['nullable', 'in:easy,medium,hard'],
            'document_ids' => ['nullable', 'array', 'max:50'],
            'document_ids.*' => ['integer'],
            'top_k' => ['nullable', 'integer', 'min:3', 'max:15'],
            'max_pages' => ['nullable', 'integer', 'min:1', 'max:10'],
        ];
        $rules += match ($learningObject->type) {
            'quiz' => ['question_count' => ['nullable', 'integer', 'min:3', 'max:20']],
            'flashcard' => ['card_count' => ['nullable', 'integer', 'min:5', 'max:15']],
            'mindmap' => ['depth' => ['nullable', 'integer', 'min:2', 'max:5']],
            'slide' => ['slide_count' => ['nullable', 'integer', 'min:5', 'max:10']],
        };
        $data = $request->validate($rules);
        $existing = LearningObjectGenerationRun::where('request_id', $data['request_id'])->first();
        if ($existing) {
            abort_unless($existing->learning_object_id === $learningObject->id, 409);
            return response()->json(['learning_object' => $this->detail($learningObject->fresh())], 202);
        }

        $parameters = array_merge($base, collect($data)->except('request_id')->filter(fn ($value) => $value !== null)->all());
        $parameters['requested_title'] = null;
        $parameters['requested_description'] = null;
        $documentIds = array_values(array_unique($parameters['document_ids'] ?? []));
        if ($documentIds !== [] && $course->documents()->whereIn('id', $documentIds)->where('processing_status', 'processed')->count() !== count($documentIds)) {
            return response()->json(['message' => 'Mọi tài liệu được chọn phải thuộc khóa học này và đã xử lý xong.'], 422);
        }
        $parameters['document_ids'] = $documentIds;
        abort_unless(!empty($parameters['topic']), 422, 'Cần có chủ đề để tạo lại học liệu này.');
        if ($rejection = $this->topicRejection($course, $learningObject->type, $parameters)) {
            return $rejection;
        }

        $run = $learningObject->generationRuns()->create([
            'request_id' => $data['request_id'],
            'attempt_number' => ((int) $learningObject->generationRuns()->max('attempt_number')) + 1,
            'status' => 'queued',
            'generation_params' => $parameters,
        ]);
        $this->dispatchGeneration($learningObject, $run);
        return response()->json(['learning_object' => $this->detail($learningObject->fresh())], 202);
    }

    /**
     * Lấy lịch sử các phiên bản của một học liệu.
     */
    public function versions(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->ensureObjectCourse($course, $learningObject);
        $this->ensureOwner($request, $course);
        $versions = $learningObject->versions()->with('creator:id,name')->latest('version_number')->get();
        return response()->json(['versions' => $versions->map(fn ($version) => $this->versionSummary($learningObject, $version))]);
    }

    /**
     * Khôi phục một phiên bản cũ thành phiên bản nháp mới nhất của học liệu.
     */
    public function restoreVersion(Request $request, Course $course, LearningObject $learningObject, LearningObjectVersion $version): JsonResponse
    {
        $this->ensureObjectCourse($course, $learningObject);
        $this->ensureOwner($request, $course);
        abort_unless($version->learning_object_id === $learningObject->id, 404);
        abort_if($learningObject->status === 'archived', 422, 'Không thể khôi phục phiên bản cho học liệu đã lưu trữ.');
        $restored = $learningObject->versions()->create([
            'version_number' => ((int) $learningObject->versions()->max('version_number')) + 1,
            'title' => $version->title ?: $learningObject->title,
            'description' => $version->description,
            'content_payload' => $version->content_payload,
            'generation_params' => $version->generation_params,
            'change_type' => 'restored',
            'created_by' => $request->user()->id,
        ]);
        return response()->json([
            'learning_object' => $this->detail($learningObject->fresh()),
            'message' => "Version {$version->version_number} was restored as version {$restored->version_number}.",
        ], 201);
    }

    /**
     * Xem chi tiết nội dung và các phiên bản của một học liệu.
     */
    public function show(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->ensureObjectCourse($course, $learningObject);
        $this->ensureCourseAccess($request, $course);
        if ($request->user()->role === 'student') {
            app(ClassSectionScope::class)->ensureStudentCanReach($course, $request->user(), $learningObject);
            abort_unless($learningObject->status === 'published', 404);
        }
        return response()->json(['learning_object' => $this->detail($learningObject, $request->user()->role === 'student')]);
    }

    /**
     * Chỉnh sửa nội dung học liệu hiện tại và lưu thành một phiên bản nháp mới.
     */
    public function update(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->ensureObjectCourse($course, $learningObject);
        $this->ensureOwner($request, $course);
        abort_unless($learningObject->status === 'draft' || $this->hasUnpublishedVersion($learningObject), 422, 'Hãy tạo hoặc khôi phục một phiên bản nháp trước khi chỉnh sửa.');
        if ($learningObject->type === 'flashcard') {
            return $this->updateFlashcards($request, $learningObject);
        }
        if ($learningObject->type === 'mindmap') {
            return $this->updateMindmap($request, $learningObject);
        }
        if ($learningObject->type === 'slide') {
            return $this->updateSlides($request, $learningObject);
        }
        abort_unless($learningObject->type === 'quiz', 422, 'Loại học liệu này chưa hỗ trợ chỉnh sửa.');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'time_limit_minutes' => ['nullable', 'integer', 'min:1', 'max:480'],
            'passing_score' => ['required', 'integer', 'min:0', 'max:100'],
            'questions' => ['required', 'array', 'min:3', 'max:20'],
            'questions.*.question_text' => ['required', 'string', 'min:3', 'max:2000'],
            'questions.*.explanation' => ['required', 'string', 'min:3', 'max:4000'],
            'questions.*.options' => ['required', 'array', 'size:4'],
            'questions.*.options.*' => ['required', 'string', 'min:1', 'max:1000'],
            'questions.*.correct_index' => ['required', 'integer', 'min:0', 'max:3'],
            'questions.*.citations' => ['required', 'array', 'min:1'],
            'questions.*.citations.*.vector_id' => ['required', 'string', 'max:255'],
            'questions.*.citations.*.source_locator' => ['nullable', 'string', 'max:255'],
            'questions.*.citations.*.document_id' => ['nullable', 'integer'],
            'questions.*.citations.*.document_name' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $learningObject, $data) {
            if ($learningObject->status === 'draft') {
                $learningObject->update(['title' => $data['title'], 'description' => $data['description'] ?? null]);
            }
            $previous = $learningObject->versions()->latest('version_number')->first();
            $learningObject->versions()->create([
                'version_number' => ((int) $previous?->version_number) + 1,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'content_payload' => $this->quizSnapshotFromInput($data),
                'generation_params' => $previous?->generation_params ?? [],
                'change_type' => 'edited',
                'created_by' => $request->user()->id,
            ]);
        });

        return response()->json(['learning_object' => $this->detail($learningObject->fresh())]);
    }

    /**
     * Kiểm tra tính đầy đủ của phiên bản mới nhất và xuất bản học liệu cho sinh viên.
     */
    public function publish(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->ensureObjectCourse($course, $learningObject);
        $this->ensureOwner($request, $course);
        abort_unless($learningObject->status !== 'archived', 422, 'Không thể xuất bản học liệu đã lưu trữ.');
        $version = $learningObject->versions()->latest('version_number')->firstOrFail();
        abort_if($learningObject->published_version_id === $version->id, 422, 'Phiên bản này đã được xuất bản.');
        if ($learningObject->type === 'flashcard') {
            $cards = $version->content_payload['cards'] ?? [];
            abort_unless(count($cards) >= 3, 422, 'Bộ Flashcard cần ít nhất ba thẻ để xuất bản.');
            foreach ($cards as $card) {
                abort_unless(!empty($card['front']) && !empty($card['back']) && !empty($card['citations']), 422, 'Mỗi thẻ Flashcard cần mặt trước, mặt sau và trích dẫn nguồn.');
            }
            $this->markVersionPublished($learningObject, $version);
            return response()->json(['learning_object' => $this->detail($learningObject->fresh()), 'message' => 'Đã xuất bản bộ Flashcard.']);
        }
        if ($learningObject->type === 'mindmap') {
            $root = $version->content_payload['root'] ?? null;
            abort_unless(is_array($root) && count($root['children'] ?? []) >= 2 && $this->mindmapIsGrounded($root), 422, 'Mindmap cần nội dung có trích dẫn và ít nhất hai nhánh chính để xuất bản.');
            $this->markVersionPublished($learningObject, $version);
            return response()->json(['learning_object' => $this->detail($learningObject->fresh()), 'message' => 'Đã xuất bản Mindmap.']);
        }
        if ($learningObject->type === 'slide') {
            $slides = $version->content_payload['slides'] ?? [];
            abort_unless(count($slides) >= 5, 422, 'Bài giảng cần ít nhất năm slide để xuất bản.');
            foreach ($slides as $slide) {
                abort_unless(!empty($slide['title']) && count($slide['bullet_points'] ?? []) >= 3 && !empty($slide['speaker_notes']) && !empty($slide['citations']), 422, 'Mỗi slide cần nội dung, ghi chú cho giảng viên và trích dẫn nguồn.');
            }
            $this->markVersionPublished($learningObject, $version);
            return response()->json(['learning_object' => $this->detail($learningObject->fresh()), 'message' => 'Đã xuất bản bài giảng.']);
        }
        abort_unless($learningObject->type === 'quiz', 422, 'Loại học liệu này chưa hỗ trợ xuất bản.');
        $snapshot = $version->content_payload;
        abort_unless(count($snapshot['questions'] ?? []) >= 3, 422, 'Quiz cần ít nhất ba câu hỏi để xuất bản.');
        foreach ($snapshot['questions'] as $question) {
            abort_unless(count($question['options'] ?? []) === 4 && collect($question['options'])->where('is_correct', true)->count() === 1, 422, 'Mỗi câu hỏi cần bốn lựa chọn và đúng một đáp án đúng.');
            abort_unless(!empty($question['explanation']) && !empty($question['citations']), 422, 'Mỗi câu hỏi cần lời giải thích và trích dẫn nguồn.');
        }
        DB::transaction(function () use ($learningObject, $version, $snapshot) {
            $quiz = $version->quiz;
            if (!$quiz) {
                $quiz = $learningObject->quizzes()->create([
                    'learning_object_version_id' => $version->id,
                    'time_limit_minutes' => $snapshot['time_limit_minutes'] ?? null,
                    'passing_score' => $snapshot['passing_score'] ?? 60,
                    'total_questions' => count($snapshot['questions']),
                ]);
                $this->replaceQuestions($quiz, collect($snapshot['questions'])->map(fn ($question) => [
                    'question_text' => $question['question_text'],
                    'explanation' => $question['explanation'],
                    'citations' => $question['citations'],
                    'options' => collect($question['options'])->pluck('option_text')->all(),
                    'correct_index' => collect($question['options'])->search(fn ($option) => (bool) $option['is_correct']),
                ])->all());
            }
            $this->markVersionPublished($learningObject, $version);
        });
        return response()->json(['learning_object' => $this->detail($learningObject->fresh()), 'message' => 'Đã xuất bản Quiz.']);
    }

    /**
     * Chuyển trạng thái học liệu sang lưu trữ (archived).
     */
    public function archive(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->ensureObjectCourse($course, $learningObject);
        $this->ensureOwner($request, $course);
        abort_if($learningObject->status === 'archived', 422, 'Học liệu này đã được lưu trữ.');
        $learningObject->update(['status' => 'archived']);
        return response()->json(['learning_object' => $this->detail($learningObject->fresh()), 'message' => 'Đã lưu trữ học liệu.']);
    }

    /**
     * Bỏ lưu trữ: học liệu từng xuất bản trở lại "đã xuất bản", chưa từng xuất bản thì về bản nháp.
     */
    public function unarchive(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->ensureObjectCourse($course, $learningObject);
        $this->ensureOwner($request, $course);
        abort_unless($learningObject->status === 'archived', 422, 'Học liệu này chưa được lưu trữ.');
        $learningObject->update(['status' => $learningObject->published_version_id ? 'published' : 'draft']);
        return response()->json(['learning_object' => $this->detail($learningObject->fresh()), 'message' => 'Đã bỏ lưu trữ học liệu.']);
    }

    /**
     * Lưu trữ nhiều học liệu của khóa học cùng lúc.
     */
    public function bulkArchive(Request $request, Course $course): JsonResponse
    {
        $this->ensureOwner($request, $course);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer']]);
        $count = $course->learningObjects()->whereIn('id', $data['ids'])->where('status', '!=', 'archived')->update(['status' => 'archived']);
        return response()->json(['archived' => $count, 'message' => "Đã lưu trữ {$count} học liệu."]);
    }

    /**
     * Sao chép học liệu sang một lớp học phần của cùng khóa học, thành bản nháp mới (không gọi AI).
     */
    public function copy(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->ensureObjectCourse($course, $learningObject);
        $this->ensureOwner($request, $course);
        $data = $request->validate(['class_section_id' => ['required', 'integer']]);
        // Citations point to this course's documents, so a copy never leaves the course.
        $section = $course->classSections()->findOrFail($data['class_section_id']);
        $source = $learningObject->publishedVersion ?: $learningObject->versions()->latest('version_number')->first();
        abort_unless($source, 422, 'Học liệu này chưa có nội dung để sao chép.');

        $copy = DB::transaction(function () use ($request, $course, $learningObject, $section, $source) {
            $copy = LearningObject::create([
                'course_id' => $course->id,
                'class_section_id' => $section->id,
                'copied_from_id' => $learningObject->id,
                'type' => $learningObject->type,
                'title' => $source->title ?: $learningObject->title,
                'description' => $source->description,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);
            $copy->versions()->create([
                'version_number' => 1,
                'title' => $copy->title,
                'description' => $copy->description,
                'content_payload' => $source->content_payload,
                'generation_params' => $source->generation_params ?? [],
                'change_type' => 'copied',
                'created_by' => $request->user()->id,
            ]);
            return $copy;
        });

        return response()->json([
            'learning_object' => $this->detail($copy->fresh()),
            'message' => "Đã sao chép sang {$section->name} dưới dạng bản nháp.",
        ], 201);
    }

    /**
     * Xóa vĩnh viễn học liệu khỏi khóa học.
     */
    public function destroy(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->ensureObjectCourse($course, $learningObject);
        $this->ensureOwner($request, $course);

        DB::transaction(function () use ($learningObject) {
            $learningObject->delete();
        });

        return response()->json(['message' => 'Đã xóa học liệu thành công.']);
    }


    /**
     * Thay thế toàn bộ câu hỏi và lựa chọn của một bản ghi Quiz.
     */
    private function replaceQuestions(Quiz $quiz, array $questions): void
    {
        $quiz->questions()->delete();
        foreach (array_values($questions) as $questionIndex => $questionData) {
            $question = $quiz->questions()->create([
                'question_index' => $questionIndex,
                'question_text' => $questionData['question_text'] ?? $questionData['question'],
                'question_type' => 'single_choice',
                'explanation' => $questionData['explanation'],
                'citations' => $questionData['citations'],
            ]);
            foreach (array_values($questionData['options']) as $optionIndex => $optionText) {
                $question->options()->create([
                    'option_index' => $optionIndex,
                    'option_text' => $optionText,
                    'is_correct' => $optionIndex === (int) $questionData['correct_index'],
                ]);
            }
        }
    }

    /**
     * Chuyển đổi dữ liệu bản ghi Quiz hiện tại thành mảng snapshot để lưu phiên bản.
     */
    private function contentSnapshot(Quiz $quiz): array
    {
        return [
            'time_limit_minutes' => $quiz->time_limit_minutes,
            'passing_score' => $quiz->passing_score,
            'questions' => $quiz->questions->map(fn ($question) => [
                'question_text' => $question->question_text,
                'question_type' => $question->question_type,
                'explanation' => $question->explanation,
                'citations' => $question->citations,
                'options' => $question->options->map(fn ($option) => [
                    'option_text' => $option->option_text,
                    'is_correct' => $option->is_correct,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * Chuyển đổi dữ liệu câu hỏi từ request chỉnh sửa thành snapshot nội dung Quiz.
     */
    private function quizSnapshotFromInput(array $data): array
    {
        return [
            'time_limit_minutes' => $data['time_limit_minutes'] ?? null,
            'passing_score' => $data['passing_score'],
            'questions' => collect($data['questions'])->values()->map(fn ($question) => [
                'question_text' => $question['question_text'],
                'question_type' => 'single_choice',
                'explanation' => $question['explanation'],
                'citations' => array_values($question['citations']),
                'options' => collect($question['options'])->values()->map(fn ($text, $index) => [
                    'option_text' => $text,
                    'is_correct' => $index === (int) $question['correct_index'],
                ])->all(),
            ])->all(),
        ];
    }

    /**
     * Tạo dữ liệu tóm tắt của học liệu để hiển thị trong danh sách.
     */
    private function summary(LearningObject $object): array
    {
        $latestPayload = $object->latestVersion?->content_payload
            ?? $object->versions()->latest('version_number')->first()?->content_payload
            ?? [];
        return [
            'id' => $object->id, 'course_id' => $object->course_id,
            'class_section_id' => $object->class_section_id, 'class_section' => ClassSectionScope::present($object->classSection),
            'copied_from_id' => $object->copied_from_id,
            'type' => $object->type,
            'title' => $object->title, 'description' => $object->description, 'status' => $object->status,
            'published_at' => $object->published_at, 'created_at' => $object->created_at,
            'creator' => $object->creator,
            // A draft quiz (e.g. a fresh copy) has no quiz row until it is published; count its latest version.
            'total_questions' => $object->quiz?->total_questions ?? ($object->type === 'quiz' ? count($latestPayload['questions'] ?? []) : null),
            'total_cards' => $object->type === 'flashcard' ? count($latestPayload['cards'] ?? []) : null,
            'total_nodes' => $object->type === 'mindmap' ? $this->countMindmapNodes($latestPayload['root'] ?? null) : null,
            'total_slides' => $object->type === 'slide' ? count($latestPayload['slides'] ?? []) : null,
            'current_version' => (int) ($object->versions_max_version_number ?? $object->versions()->max('version_number')),
            'published_version' => $object->publishedVersion?->version_number,
            'has_unpublished_changes' => $this->hasUnpublishedVersion($object),
            'generation' => $this->generationSummary($object->latestGenerationRun ?? $object->generationRuns()->latest('attempt_number')->first()),
        ];
    }

    /**
     * Tạo dữ liệu chi tiết của học liệu, ẩn đáp án hoặc ghi chú giảng viên nếu là sinh viên.
     */
    private function detail(LearningObject $object, bool $studentView = false): array
    {
        $object->load(['creator:id,name', 'versions' => fn ($query) => $query->latest('version_number'), 'latestVersion.quiz.questions.options', 'publishedVersion.quiz.questions.options', 'latestGenerationRun']);
        $selectedVersion = $studentView ? ($object->publishedVersion ?: $object->latestVersion) : $object->latestVersion;
        $quiz = $selectedVersion?->quiz;
        $data = $this->summary($object);
        if ($selectedVersion) {
            $data['title'] = $selectedVersion->title ?: $object->title;
            $data['description'] = $selectedVersion->description;
            $data['current_version'] = $selectedVersion->version_number;
            $data['total_questions'] = $object->type === 'quiz' ? count($selectedVersion->content_payload['questions'] ?? []) : $data['total_questions'];
            $data['total_cards'] = $object->type === 'flashcard' ? count($selectedVersion->content_payload['cards'] ?? []) : $data['total_cards'];
            $data['total_nodes'] = $object->type === 'mindmap' ? $this->countMindmapNodes($selectedVersion->content_payload['root'] ?? null) : $data['total_nodes'];
            $data['total_slides'] = $object->type === 'slide' ? count($selectedVersion->content_payload['slides'] ?? []) : $data['total_slides'];
        }
        $data['versions'] = $object->versions->map(fn ($version) => [
            'id' => $version->id, 'version_number' => $version->version_number,
            'title' => $version->title ?: $object->title, 'change_type' => $version->change_type,
            'is_published' => $object->published_version_id === $version->id,
            'created_by' => $version->created_by, 'created_at' => $version->created_at,
        ])->values();
        $quizPayload = $selectedVersion?->content_payload;
        $data['quiz'] = $object->type === 'quiz' && $selectedVersion ? ($quiz ? [
            'id' => $quiz->id,
            'time_limit_minutes' => $quiz->time_limit_minutes,
            'passing_score' => $quiz->passing_score,
            'total_questions' => $quiz->total_questions,
            'questions' => $quiz->questions->map(function ($question) use ($studentView) {
                $questionData = [
                    'id' => $question->id,
                    'question_index' => $question->question_index,
                    'question_text' => $question->question_text,
                    'question_type' => $question->question_type,
                    'options' => $question->options->map(function ($option) use ($studentView) {
                        $optionData = ['id' => $option->id, 'option_index' => $option->option_index, 'option_text' => $option->option_text];
                        if (!$studentView) $optionData['is_correct'] = $option->is_correct;
                        return $optionData;
                    })->values(),
                ];
                if (!$studentView) {
                    $questionData['explanation'] = $question->explanation;
                    $questionData['citations'] = $question->citations;
                }
                return $questionData;
            })->values(),
        ] : $this->quizPayloadFromSnapshot($quizPayload ?? [], $studentView)) : null;
        $data['flashcard'] = $object->type === 'flashcard' && $selectedVersion
            ? $this->flashcardPayloadForVersion($object, $selectedVersion)
            : null;
        $data['mindmap'] = $object->type === 'mindmap' && $selectedVersion
            ? $selectedVersion->content_payload
            : null;
        $data['slides'] = $object->type === 'slide' && $selectedVersion
            ? $this->slidePayload($selectedVersion->content_payload, $studentView)
            : null;
        return $data;
    }

    /**
     * Xác thực và lưu phiên bản chỉnh sửa mới cho bộ thẻ ghi nhớ.
     */
    private function updateFlashcards(Request $request, LearningObject $learningObject): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'cards' => ['required', 'array', 'min:3', 'max:50'],
            'cards.*.card_uuid' => ['nullable', 'string', 'max:100'],
            'cards.*.front' => ['required', 'string', 'min:1', 'max:2000'],
            'cards.*.back' => ['required', 'string', 'min:1', 'max:4000'],
            'cards.*.hint' => ['nullable', 'string', 'max:2000'],
            'cards.*.citations' => ['required', 'array', 'min:1'],
            'cards.*.citations.*.vector_id' => ['required', 'string', 'max:255'],
            'cards.*.citations.*.source_locator' => ['nullable', 'string', 'max:255'],
            'cards.*.citations.*.document_id' => ['nullable', 'integer'],
            'cards.*.citations.*.document_name' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $learningObject, $data) {
            if ($learningObject->status === 'draft') {
                $learningObject->update(['title' => $data['title'], 'description' => $data['description'] ?? null]);
            }
            $previous = $learningObject->versions()->latest('version_number')->first();
            $previousCards = collect($previous?->content_payload['cards'] ?? []);
            $cards = collect($data['cards'])->values()->map(fn (array $card, int $index) => [
                'id' => $index + 1,
                'card_uuid' => $card['card_uuid'] ?? ($previousCards[$index]['card_uuid'] ?? (string) Str::uuid()),
                'front' => $card['front'],
                'back' => $card['back'],
                'hint' => $card['hint'] ?? '',
                'citations' => array_values($card['citations']),
            ])->all();
            $learningObject->versions()->create([
                'version_number' => ((int) $previous?->version_number) + 1,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'content_payload' => ['cards' => $cards],
                'generation_params' => $previous?->generation_params ?? [],
                'change_type' => 'edited',
                'created_by' => $request->user()->id,
            ]);
        });

        return response()->json(['learning_object' => $this->detail($learningObject->fresh())]);
    }

    /**
     * Lấy payload thẻ ghi nhớ từ phiên bản mới nhất của học liệu.
     */
    private function flashcardPayload(LearningObject $object): array
    {
        return $this->flashcardPayloadForVersion($object, $object->latestVersion);
    }

    /**
     * Chuẩn hóa payload thẻ ghi nhớ của một phiên bản, bảo đảm mỗi thẻ có card_uuid.
     */
    private function flashcardPayloadForVersion(LearningObject $object, LearningObjectVersion $version): array
    {
        $payload = $version->content_payload;
        $payload['cards'] = collect($payload['cards'] ?? [])->values()->map(function (array $card, int $index) use ($object) {
            $card['card_uuid'] = (string) ($card['card_uuid'] ?? "legacy-{$object->id}-".($card['id'] ?? $index + 1));
            return $card;
        })->all();
        return $payload;
    }

    /**
     * Đẩy job sinh nội dung AI vào hàng đợi tương ứng với loại học liệu.
     */
    private function dispatchGeneration(LearningObject $learningObject, LearningObjectGenerationRun $run): void
    {
        match ($learningObject->type) {
            'flashcard' => GenerateFlashcardLearningObject::dispatch($run->id),
            'mindmap' => GenerateMindmapLearningObject::dispatch($run->id),
            'slide' => GenerateSlideLearningObject::dispatch($run->id),
            default => GenerateQuizLearningObject::dispatch($run->id),
        };
    }

    /**
     * Tạo học liệu dạng phiên bản (mindmap hoặc slide) và đưa tác vụ sinh nội dung vào hàng đợi.
     */
    private function storeVersionedLearningObject(Request $request, Course $course, string $type): JsonResponse
    {
        $this->ensureOwner($request, $course);
        if ($blocked = app(SystemSettingService::class)->ensureGenerationAllowed($request->user())) {
            return response()->json(['message' => $blocked], 429);
        }
        $typeRules = $type === 'mindmap'
            ? [
                'depth' => ['required', 'integer', 'min:2', 'max:5'],
                'scope_mode' => ['nullable', 'in:topic,whole_document'],
            'section_ids' => ['nullable', 'array', 'max:100'],
            'section_ids.*' => ['integer'],
                'target_node_count' => ['nullable', 'integer', 'min:10', 'max:120'],
            ]
            : [
                'slide_count' => ['required', 'integer', 'min:5', 'max:10'],
                'scope_mode' => ['nullable', 'in:topic,whole_document'],
            'section_ids' => ['nullable', 'array', 'max:100'],
            'section_ids.*' => ['integer'],
            ];
        $data = $request->validate(array_merge([
            'title' => ['nullable', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:2000'],
            'topic' => ['required', 'string', 'min:3', 'max:500'], 'difficulty' => ['required', 'in:easy,medium,hard'],
            'document_ids' => ['nullable', 'array', 'max:50'], 'document_ids.*' => ['integer'],
            'top_k' => ['nullable', 'integer', 'min:3', 'max:15'], 'max_pages' => ['nullable', 'integer', 'min:1', 'max:10'],
            'request_id' => ['required', 'uuid'],
        ], $typeRules));
        $section = app(ClassSectionScope::class)->sectionForCreation($request, $course);
        $documentIds = array_values(array_unique($data['document_ids'] ?? []));
        if (($data['scope_mode'] ?? 'topic') === 'whole_document' && $documentIds === []) {
            return response()->json(['message' => 'Hãy chọn ít nhất một tài liệu đã xử lý để tổng hợp toàn tài liệu.'], 422);
        }
        if ($documentIds !== [] && $course->documents()->whereIn('id', $documentIds)->where('processing_status', 'processed')->count() !== count($documentIds)) {
            return response()->json(['message' => 'Mọi tài liệu được chọn phải thuộc khóa học này và đã xử lý xong.'], 422);
        }
        $sectionKeys = DocumentSection::scopeKeys($course, $documentIds, ($data['scope_mode'] ?? 'topic') === 'whole_document' ? ($data['section_ids'] ?? []) : []);
        if ($sectionKeys === null) {
            return response()->json(['message' => 'Chương đã chọn không thuộc các tài liệu đã chọn. Hãy tải lại trang và chọn lại.'], 422);
        }
        $existingRun = LearningObjectGenerationRun::with('learningObject')->where('request_id', $data['request_id'])->first();
        if ($existingRun) {
            abort_unless($existingRun->learningObject->course_id === $course->id && $existingRun->learningObject->created_by === $request->user()->id, 409);
            return response()->json(['learning_object' => $this->detail($existingRun->learningObject)], 202);
        }
        $parameters = [
            'topic' => $data['topic'], 'difficulty' => $data['difficulty'], 'document_ids' => $documentIds,
            'top_k' => $data['top_k'] ?? 10, 'max_pages' => $data['max_pages'] ?? 5,
            'requested_title' => $data['title'] ?? null, 'requested_description' => $data['description'] ?? null,
        ];
        $parameters[$type === 'mindmap' ? 'depth' : 'slide_count'] = $data[$type === 'mindmap' ? 'depth' : 'slide_count'];
        $parameters['scope_mode'] = $data['scope_mode'] ?? 'topic';
        $parameters['section_keys'] = $sectionKeys;
        if ($type === 'mindmap') {
            $parameters['target_node_count'] = $data['target_node_count'] ?? 30;
        }
        if ($rejection = $this->topicRejection($course, $type, $parameters)) {
            return $rejection;
        }
        [$object, $run] = DB::transaction(function () use ($request, $course, $data, $parameters, $type, $section) {
            $label = $type === 'mindmap' ? 'Mindmap' : 'Slides';
            $object = LearningObject::create([
                'course_id' => $course->id, 'class_section_id' => $section->id, 'type' => $type, 'title' => ($data['title'] ?? null) ?: $label.': '.$data['topic'],
                'description' => $data['description'] ?? null, 'status' => 'draft', 'created_by' => $request->user()->id,
            ]);
            $run = $object->generationRuns()->create(['request_id' => $data['request_id'], 'attempt_number' => 1, 'status' => 'queued', 'generation_params' => $parameters]);
            return [$object, $run];
        });
        $this->dispatchGeneration($object, $run);
        return response()->json(['learning_object' => $this->detail($object->fresh())], 202);
    }

    /**
     * Cập nhật nhãn các nút sơ đồ tư duy mà vẫn giữ nguyên cấu trúc và trích dẫn gốc.
     */
    private function updateMindmap(Request $request, LearningObject $learningObject): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:2000'],
            'root' => ['required', 'array'], 'root.id' => ['required', 'string'], 'root.label' => ['required', 'string', 'max:500'],
            'root.children' => ['required', 'array', 'min:2'],
        ]);
        $previous = $learningObject->versions()->latest('version_number')->firstOrFail();
        $root = $this->mergeMindmapLabels($data['root'], $previous->content_payload['root']);
        DB::transaction(function () use ($request, $learningObject, $data, $previous, $root) {
            if ($learningObject->status === 'draft') {
                $learningObject->update(['title' => $data['title'], 'description' => $data['description'] ?? null]);
            }
            $learningObject->versions()->create([
                'version_number' => $previous->version_number + 1,
                'title' => $data['title'], 'description' => $data['description'] ?? null,
                'content_payload' => ['root' => $root, 'markdown' => $this->mindmapMarkdown($root)],
                'generation_params' => $previous->generation_params ?? [], 'change_type' => 'edited', 'created_by' => $request->user()->id,
            ]);
        });
        return response()->json(['learning_object' => $this->detail($learningObject->fresh())]);
    }

    /**
     * Cập nhật nội dung bài giảng slide mà vẫn giữ nguyên cấu trúc và trích dẫn của từng slide.
     */
    private function updateSlides(Request $request, LearningObject $learningObject): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:2000'],
            'slides' => ['required', 'array', 'min:5', 'max:10'], 'slides.*.slide_number' => ['required', 'integer', 'min:1'],
            'slides.*.title' => ['required', 'string', 'max:500'], 'slides.*.layout' => ['required', 'in:title,bullet_points,summary'],
            'slides.*.bullet_points' => ['required', 'array', 'min:3', 'max:5'], 'slides.*.bullet_points.*' => ['required', 'string', 'max:1000'],
            'slides.*.speaker_notes' => ['required', 'string', 'max:4000'],
        ]);
        $previous = $learningObject->versions()->latest('version_number')->firstOrFail();
        $previousSlides = collect($previous->content_payload['slides'] ?? [])->keyBy('slide_number');
        $slides = collect($data['slides'])->values()->map(function (array $slide, int $index) use ($previousSlides) {
            $old = $previousSlides->get($slide['slide_number']);
            abort_unless($old, 422, 'Không thể thay đổi cấu trúc slide khi chỉnh sửa.');
            return [
                'slide_number' => $index + 1, 'title' => $slide['title'], 'layout' => $slide['layout'],
                'bullet_points' => array_values($slide['bullet_points']), 'speaker_notes' => $slide['speaker_notes'],
                'citations' => array_values($old['citations'] ?? []),
            ];
        })->all();
        DB::transaction(function () use ($request, $learningObject, $data, $previous, $slides) {
            if ($learningObject->status === 'draft') {
                $learningObject->update(['title' => $data['title'], 'description' => $data['description'] ?? null]);
            }
            $learningObject->versions()->create([
                'version_number' => $previous->version_number + 1, 'title' => $data['title'], 'description' => $data['description'] ?? null,
                'content_payload' => ['slides' => $slides],
                'generation_params' => $previous->generation_params ?? [], 'change_type' => 'edited', 'created_by' => $request->user()->id,
            ]);
        });
        return response()->json(['learning_object' => $this->detail($learningObject->fresh())]);
    }

    /**
     * Ghép nhãn mới vào cây sơ đồ tư duy gốc và kiểm tra tính toàn vẹn cấu trúc.
     */
    private function mergeMindmapLabels(array $submitted, array $original): array
    {
        abort_unless(($submitted['id'] ?? null) === ($original['id'] ?? null), 422, 'Không thể thay đổi cấu trúc Mindmap khi chỉnh sửa.');
        $submittedChildren = array_values($submitted['children'] ?? []);
        $originalChildren = array_values($original['children'] ?? []);
        abort_unless(count($submittedChildren) === count($originalChildren), 422, 'Không thể thay đổi cấu trúc Mindmap khi chỉnh sửa.');
        $label = trim((string) ($submitted['label'] ?? ''));
        abort_unless($label !== '' && mb_strlen($label) <= 500, 422, 'Mỗi nút Mindmap cần một nhãn hợp lệ (tối đa 500 ký tự).');
        return [
            'id' => $original['id'], 'label' => $label, 'citations' => array_values($original['citations'] ?? []),
            'children' => array_map(fn ($child, $index) => $this->mergeMindmapLabels($child, $originalChildren[$index]), $submittedChildren, array_keys($submittedChildren)),
        ];
    }

    /**
     * Chuyển đổi cây sơ đồ tư duy thành chuỗi Markdown phân cấp.
     */
    private function mindmapMarkdown(array $node, int $level = 1): string
    {
        $lines = [str_repeat('#', min($level, 6)).' '.$node['label']];
        foreach ($node['children'] ?? [] as $child) $lines[] = $this->mindmapMarkdown($child, $level + 1);
        return implode("\n", $lines);
    }

    /**
     * Kiểm tra toàn bộ các nút trong sơ đồ tư duy đều có nhãn và trích dẫn nguồn.
     */
    private function mindmapIsGrounded(array $node): bool
    {
        if (empty($node['label']) || empty($node['citations'])) return false;
        foreach ($node['children'] ?? [] as $child) if (!$this->mindmapIsGrounded($child)) return false;
        return true;
    }

    /**
     * Đếm đệ quy tổng số nút trong cây sơ đồ tư duy.
     */
    private function countMindmapNodes(?array $node): int
    {
        if (!$node) return 0;
        return 1 + array_sum(array_map(fn ($child) => $this->countMindmapNodes($child), $node['children'] ?? []));
    }

    /**
     * Chuẩn hóa payload slide, ẩn ghi chú giảng viên khi trả về cho sinh viên.
     */
    private function slidePayload(array $payload, bool $studentView): array
    {
        if (!$studentView) return $payload;
        $payload['slides'] = array_map(function (array $slide) {
            unset($slide['speaker_notes']);
            return $slide;
        }, $payload['slides'] ?? []);
        return $payload;
    }

    /**
     * Dựng payload Quiz từ snapshot nội dung phiên bản, ẩn đáp án nếu là chế độ xem sinh viên.
     */
    private function quizPayloadFromSnapshot(array $snapshot, bool $studentView): array
    {
        return [
            'id' => null,
            'time_limit_minutes' => $snapshot['time_limit_minutes'] ?? null,
            'passing_score' => $snapshot['passing_score'] ?? 60,
            'total_questions' => count($snapshot['questions'] ?? []),
            'questions' => collect($snapshot['questions'] ?? [])->values()->map(function ($question, $questionIndex) use ($studentView) {
                $data = [
                    'id' => null,
                    'question_index' => $questionIndex,
                    'question_text' => $question['question_text'],
                    'question_type' => $question['question_type'] ?? 'single_choice',
                    'options' => collect($question['options'] ?? [])->values()->map(function ($option, $optionIndex) use ($studentView) {
                        $result = ['id' => null, 'option_index' => $optionIndex, 'option_text' => $option['option_text']];
                        if (!$studentView) $result['is_correct'] = (bool) ($option['is_correct'] ?? false);
                        return $result;
                    }),
                ];
                if (!$studentView) {
                    $data['explanation'] = $question['explanation'] ?? '';
                    $data['citations'] = $question['citations'] ?? [];
                }
                return $data;
            }),
        ];
    }

    /**
     * Cập nhật học liệu sang trạng thái đã xuất bản với phiên bản chỉ định.
     */
    private function markVersionPublished(LearningObject $object, LearningObjectVersion $version): void
    {
        $object->update([
            'title' => $version->title ?: $object->title,
            'description' => $version->description,
            'status' => 'published',
            'published_at' => now(),
            'published_version_id' => $version->id,
        ]);
    }

    /**
     * Kiểm tra học liệu có phiên bản mới hơn phiên bản đang xuất bản hay không.
     */
    private function hasUnpublishedVersion(LearningObject $object): bool
    {
        $latestId = $object->latestVersion?->id ?? $object->versions()->latest('version_number')->value('id');
        return $latestId !== null && (int) $object->published_version_id !== (int) $latestId;
    }

    /**
     * Tạo dữ liệu tóm tắt của một phiên bản học liệu kèm số lượng phần tử nội dung.
     */
    private function versionSummary(LearningObject $object, LearningObjectVersion $version): array
    {
        $payload = $version->content_payload;
        return [
            'id' => $version->id,
            'version_number' => $version->version_number,
            'title' => $version->title ?: $object->title,
            'description' => $version->description,
            'change_type' => $version->change_type,
            'generation_params' => $version->generation_params,
            'is_published' => $object->published_version_id === $version->id,
            'item_count' => match ($object->type) {
                'quiz' => count($payload['questions'] ?? []),
                'flashcard' => count($payload['cards'] ?? []),
                'mindmap' => $this->countMindmapNodes($payload['root'] ?? null),
                'slide' => count($payload['slides'] ?? []),
            },
            'creator' => $version->creator,
            'created_at' => $version->created_at,
        ];
    }

    /**
     * Định dạng thông tin tóm tắt của lần chạy sinh nội dung AI gần nhất.
     */
    private function generationSummary(?LearningObjectGenerationRun $run): ?array
    {
        if (!$run) {
            return null;
        }

        return [
            'id' => $run->id,
            'status' => $run->status,
            'attempt_number' => $run->attempt_number,
            'error_code' => $run->error_code,
            'error_message' => $run->error_message,
            'started_at' => $run->started_at,
            'finished_at' => $run->finished_at,
        ];
    }

    /**
     * Kiểm tra tính hợp lệ của chủ đề trên server trước khi đưa tác vụ sinh nội dung vào hàng đợi.
     */
    private function topicRejection(Course $course, string $type, array $parameters): ?JsonResponse
    {
        return app(TopicGuard::class)->rejection($course, $type, $parameters);
    }

    /**
     * Kiểm tra học liệu thuộc đúng khóa học được yêu cầu.
     */
    private function ensureObjectCourse(Course $course, LearningObject $object): void
    {
        abort_unless($object->course_id === $course->id, 404);
    }

    /**
     * Kiểm tra người dùng hiện tại là giảng viên sở hữu khóa học.
     */
    private function ensureOwner(Request $request, Course $course): void
    {
        abort_unless($request->user()->role === 'lecturer' && $course->lecturer_id === $request->user()->id, 403);
    }

    /**
     * Kiểm tra người dùng có quyền truy cập khóa học (giảng viên sở hữu hoặc sinh viên đã ghi danh).
     */
    private function ensureCourseAccess(Request $request, Course $course): void
    {
        $user = $request->user();
        if ($user->role === 'lecturer') {
            $this->ensureOwner($request, $course);
            return;
        }
        abort_unless($user->role === 'student' && $course->students()->where('users.id', $user->id)->exists(), 403);
    }
}
