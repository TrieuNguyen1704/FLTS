<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\FlashcardProgress;
use App\Models\FlashcardReviewLog;
use App\Models\FlashcardStudySession;
use App\Models\FlashcardTestAttempt;
use App\Models\LearningObject;
use App\Services\ClassSectionScope;
use App\Services\FsrsService;
use App\Services\LearningEventRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class FlashcardStudyController
{
    /**
     * Trả về tổng quan tiến độ học thẻ ghi nhớ, thống kê FSRS và các bài kiểm tra gần đây.
     */
    public function dashboard(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $cards = $this->cardsForStudent($request, $course, $learningObject);
        $progress = FlashcardProgress::where('student_id', $request->user()->id)
            ->where('learning_object_id', $learningObject->id)->get()->keyBy('card_uuid');
        $now = now();
        $items = $cards->map(function ($card) use ($progress, $now) {
            $state = $progress->get($card['card_uuid']);
            return array_merge($card, ['progress' => $state ? $this->progressPayload($state) : [
                'state' => 'new', 'due_at' => null, 'retrievability' => null, 'reps' => 0, 'lapses' => 0, 'is_starred' => false,
            ]]);
        });

        return response()->json([
            'learning_object' => ['id' => $learningObject->id, 'title' => $learningObject->title, 'description' => $learningObject->description],
            'summary' => [
                'total' => $cards->count(),
                'new' => $items->where('progress.state', 'new')->count(),
                'due' => $items->filter(fn ($card) => $card['progress']['due_at'] && $now->greaterThanOrEqualTo($card['progress']['due_at']))->count(),
                'learning' => $items->whereIn('progress.state', ['learning', 'relearning'])->count(),
                'mastered' => $items->filter(fn ($card) => $card['progress']['state'] === 'review' && ($card['progress']['retrievability'] ?? 0) >= 0.9)->count(),
                'starred' => $items->where('progress.is_starred', true)->count(),
            ],
            'cards' => $items->values(),
            'recent_tests' => FlashcardTestAttempt::where('student_id', $request->user()->id)
                ->where('learning_object_id', $learningObject->id)->where('status', 'completed')
                ->latest('submitted_at')->limit(5)->get()->map(fn ($attempt) => $this->testSummary($attempt)),
        ]);
    }

    /**
     * Khởi tạo phiên học thẻ ghi nhớ mới theo chế độ và bộ lọc thẻ đã chọn.
     */
    public function startSession(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $cards = $this->cardsForStudent($request, $course, $learningObject);
        $data = $request->validate([
            'mode' => ['required', 'in:browse,review,learn'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            'filter' => ['nullable', 'in:all,due,new,starred,difficult'],
            'shuffle' => ['nullable', 'boolean'],
        ]);
        $progress = FlashcardProgress::where('student_id', $request->user()->id)
            ->where('learning_object_id', $learningObject->id)->get()->keyBy('card_uuid');
        $filter = $data['filter'] ?? ($data['mode'] === 'review' ? 'due' : 'all');
        $now = now();
        $selected = $cards->filter(function ($card) use ($progress, $filter, $now) {
            $state = $progress->get($card['card_uuid']);
            return match ($filter) {
                'due' => !$state || !$state->due_at || $now->greaterThanOrEqualTo($state->due_at),
                'new' => !$state || $state->state === 'new',
                'starred' => (bool) $state?->is_starred,
                'difficult' => ($state?->lapses ?? 0) > 0 || ($state?->difficulty ?? 0) >= 7,
                default => true,
            };
        });
        if ($data['shuffle'] ?? false) $selected = $selected->shuffle();
        $selected = $selected->take($data['limit'] ?? 20)->values();
        $session = FlashcardStudySession::create([
            'student_id' => $request->user()->id,
            'learning_object_id' => $learningObject->id,
            'mode' => $data['mode'],
            'total_items' => $selected->count(),
            'started_at' => now(),
        ]);

        return response()->json(['session' => $session, 'cards' => $selected], 201);
    }

    /**
     * Ghi nhận kết quả ôn tập một thẻ, cập nhật lịch FSRS và tiến độ phiên học (hỗ trợ idempotency).
     */
    public function review(Request $request, Course $course, LearningObject $learningObject, FsrsService $fsrs): JsonResponse
    {
        $cards = $this->cardsForStudent($request, $course, $learningObject)->keyBy('card_uuid');
        $data = $request->validate([
            'card_uuid' => ['required', 'string', 'max:100'],
            'rating' => ['required', 'integer', 'min:1', 'max:4'],
            'request_id' => ['required', 'uuid'],
            'study_session_id' => ['nullable', 'integer', 'exists:flashcard_study_sessions,id'],
            'review_duration_ms' => ['nullable', 'integer', 'min:0', 'max:3600000'],
        ]);
        abort_unless($cards->has($data['card_uuid']), 422, 'Thẻ không thuộc bộ Flashcard này.');
        // Scope idempotency to the current student and set. A UUID reused across accounts
        // must never expose another student's scheduling state.
        $existing = FlashcardReviewLog::with('progress')->where('request_id', $data['request_id'])->first();
        if ($existing) {
            $progress = $existing->progress;
            abort_unless(
                $progress->student_id === $request->user()->id
                    && $progress->learning_object_id === $learningObject->id,
                409,
                'This review request identifier has already been used.',
            );
            return response()->json(['progress' => $this->progressPayload($progress), 'idempotent' => true]);
        }
        if (!empty($data['study_session_id'])) {
            abort_unless(FlashcardStudySession::whereKey($data['study_session_id'])
                ->where('student_id', $request->user()->id)->where('learning_object_id', $learningObject->id)->exists(), 422);
        }

        $card = $cards->get($data['card_uuid']);
        $progress = FlashcardProgress::firstOrCreate([
            'student_id' => $request->user()->id,
            'learning_object_id' => $learningObject->id,
            'card_uuid' => $data['card_uuid'],
        ], ['content_hash' => $card['content_hash'], 'state' => 'new']);
        $previous = $progress->content_hash === $card['content_hash'] ? $progress->fsrs_card : null;
        try {
            $scheduled = $fsrs->review($previous, (int) $data['rating'], now());
        } catch (\Throwable) {
            // FSRS is an internal dependency; expose a stable message instead of transport details.
            return response()->json(['message' => 'Dịch vụ lên lịch ôn tập tạm thời không khả dụng.'], 503);
        }

        DB::transaction(function () use ($progress, $scheduled, $card, $data, $previous) {
            $progress->update([
                'content_hash' => $card['content_hash'],
                'fsrs_card' => $scheduled['card'],
                'state' => $scheduled['state'],
                // FastAPI serializes FSRS timestamps in UTC. Convert before persisting because
                // this Laravel application stores database timestamps in its configured timezone.
                'due_at' => Carbon::parse($scheduled['due_at'])->setTimezone(config('app.timezone')),
                'last_review_at' => now(),
                'stability' => $scheduled['stability'],
                'difficulty' => $scheduled['difficulty'],
                'retrievability' => $scheduled['retrievability'],
                'reps' => (int) ($scheduled['card']['reps'] ?? ($progress->reps + 1)),
                'lapses' => (int) ($scheduled['card']['lapses'] ?? $progress->lapses),
            ]);
            $progress->reviewLogs()->create([
                'study_session_id' => $data['study_session_id'] ?? null,
                'request_id' => $data['request_id'],
                'rating' => $data['rating'],
                'previous_state' => $previous,
                'next_state' => $scheduled['card'],
                'review_duration_ms' => $data['review_duration_ms'] ?? null,
                'reviewed_at' => now(),
            ]);
            if (!empty($data['study_session_id'])) {
                $session = FlashcardStudySession::lockForUpdate()->find($data['study_session_id']);
                if ($session) {
                    $completed = min($session->total_items, $session->completed_items + 1);
                    $justCompleted = $completed >= $session->total_items && !$session->completed_at;
                    $session->update(['completed_items' => $completed, 'completed_at' => $completed >= $session->total_items ? now() : null]);
                    if ($justCompleted) {
                        $object = $session->learningObject;
                        if ($object) app(LearningEventRecorder::class)->record($session->student, $object, 'flashcard_session_completed', ['session_id' => $session->id, 'mode' => $session->mode]);
                    }
                }
            }
        });

        return response()->json([
            'progress' => $this->progressPayload($progress->fresh()),
            'next_interval_seconds' => $scheduled['interval_seconds'],
        ]);
    }

    /**
     * Bật hoặc tắt trạng thái đánh dấu sao cho một thẻ ghi nhớ.
     */
    public function toggleStar(Request $request, Course $course, LearningObject $learningObject, string $cardUuid): JsonResponse
    {
        $cards = $this->cardsForStudent($request, $course, $learningObject)->keyBy('card_uuid');
        abort_unless($cards->has($cardUuid), 404);
        $card = $cards->get($cardUuid);
        $progress = FlashcardProgress::firstOrCreate([
            'student_id' => $request->user()->id,
            'learning_object_id' => $learningObject->id,
            'card_uuid' => $cardUuid,
        ], ['content_hash' => $card['content_hash'], 'state' => 'new']);
        $progress->update(['is_starred' => !$progress->is_starred]);
        return response()->json(['progress' => $this->progressPayload($progress->fresh())]);
    }

    /**
     * Bắt đầu hoặc khôi phục bài kiểm tra thẻ ghi nhớ với câu hỏi trắc nghiệm và đúng/sai.
     */
    public function startTest(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $cards = $this->cardsForStudent($request, $course, $learningObject);
        abort_if($cards->count() < 3, 422, 'Bài kiểm tra Flashcard cần ít nhất ba thẻ.');
        $data = $request->validate([
            'question_count' => ['required', 'integer', 'min:3', 'max:50'],
            'question_types' => ['required', 'array', 'min:1'],
            'question_types.*' => ['required', 'in:multiple_choice,true_false'],
            'time_limit_minutes' => ['nullable', 'integer', 'min:1', 'max:180'],
            'reverse' => ['nullable', 'boolean'],
        ]);
        $active = FlashcardTestAttempt::where('student_id', $request->user()->id)
            ->where('learning_object_id', $learningObject->id)->where('status', 'in_progress')->latest()->first();
        if ($active && (!$active->expires_at || now()->lessThan($active->expires_at))) {
            return response()->json([
                'attempt' => $this->testSummary($active, true),
                'questions' => $this->publicTestQuestions($active->question_snapshot),
                'server_time' => now(),
                'resumed' => true,
            ]);
        }
        if ($active) {
            $this->completeTest($active, collect($active->draft_answers ?? []), true);
        }
        $count = min((int) $data['question_count'], $cards->count());
        $selected = $cards->shuffle()->take($count)->values();
        $types = collect($data['question_types']);
        $questions = $selected->map(function ($card, $index) use ($cards, $types, $data) {
            $type = $types[$index % $types->count()];
            $reverse = (bool) ($data['reverse'] ?? false);
            $prompt = $reverse ? $card['back'] : $card['front'];
            $answer = $reverse ? $card['front'] : $card['back'];
            if ($type === 'true_false') {
                $useCorrect = $index % 2 === 0;
                $candidate = $useCorrect ? $answer : ($cards->first(fn ($item) => $item['card_uuid'] !== $card['card_uuid'])[$reverse ? 'front' : 'back'] ?? $answer);
                return [
                    'question_index' => $index, 'card_uuid' => $card['card_uuid'], 'type' => $type,
                    'prompt' => $prompt, 'statement' => $candidate, 'options' => ['Đúng', 'Sai'],
                    'correct_index' => $useCorrect ? 0 : 1, 'citations' => $card['citations'] ?? [],
                ];
            }
            $distractors = $cards->where('card_uuid', '!=', $card['card_uuid'])->shuffle()
                ->take(3)->pluck($reverse ? 'front' : 'back')->values()->all();
            $options = collect([$answer, ...$distractors])->unique()->shuffle()->values();
            return [
                'question_index' => $index, 'card_uuid' => $card['card_uuid'], 'type' => $type,
                'prompt' => $prompt, 'statement' => null, 'options' => $options->all(),
                'correct_index' => $options->search($answer), 'citations' => $card['citations'] ?? [],
            ];
        });
        $startedAt = now();
        $attempt = FlashcardTestAttempt::create([
            'student_id' => $request->user()->id,
            'learning_object_id' => $learningObject->id,
            'settings' => $data,
            'question_snapshot' => $questions->all(),
            'draft_answers' => [],
            'started_at' => $startedAt,
            'expires_at' => !empty($data['time_limit_minutes']) ? $startedAt->copy()->addMinutes($data['time_limit_minutes']) : null,
        ]);

        return response()->json([
            'attempt' => $this->testSummary($attempt),
            'questions' => $this->publicTestQuestions($questions),
            'server_time' => now(),
        ], 201);
    }

    /**
     * Lưu nháp câu trả lời bài kiểm tra thẻ ghi nhớ hoặc tự động nộp nếu hết giờ.
     */
    public function saveTestDraft(Request $request, Course $course, LearningObject $learningObject, FlashcardTestAttempt $attempt): JsonResponse
    {
        $this->cardsForStudent($request, $course, $learningObject);
        $this->ensureTestOwner($request, $learningObject, $attempt);
        abort_unless($attempt->status === 'in_progress', 422, 'Bài kiểm tra Flashcard này đã được nộp.');

        if ($attempt->expires_at && now()->greaterThanOrEqualTo($attempt->expires_at)) {
            $results = $this->completeTest($attempt, collect($attempt->draft_answers ?? []), true);
            return response()->json([
                'attempt' => $this->testSummary($attempt->fresh()),
                'results' => $results,
                'timed_out' => true,
                'questions' => collect($attempt->question_snapshot)->values(),
            ]);
        }

        $answers = $this->validatedTestAnswers($request, collect($attempt->question_snapshot));
        $attempt->update(['draft_answers' => $answers->values()->all()]);
        return response()->json(['attempt' => $this->testSummary($attempt->fresh(), true), 'server_time' => now()]);
    }

    /**
     * Nộp bài kiểm tra thẻ ghi nhớ, chấm điểm và ghi nhận sự kiện hoàn thành.
     */
    public function submitTest(Request $request, Course $course, LearningObject $learningObject, FlashcardTestAttempt $attempt): JsonResponse
    {
        $this->cardsForStudent($request, $course, $learningObject);
        $this->ensureTestOwner($request, $learningObject, $attempt);
        abort_unless($attempt->status === 'in_progress', 422, 'Bài kiểm tra Flashcard này đã được nộp.');
        $questions = collect($attempt->question_snapshot);
        $expired = $attempt->expires_at && now()->greaterThanOrEqualTo($attempt->expires_at);
        $answers = $expired
            ? collect($attempt->draft_answers ?? [])
            : $this->validatedTestAnswers($request, $questions);
        if (!$expired) $attempt->update(['draft_answers' => $answers->values()->all()]);
        $results = $this->completeTest($attempt, $answers, (bool) $expired);
        app(LearningEventRecorder::class)->record($request->user(), $learningObject, 'flashcard_test_completed', [
            'attempt_id' => $attempt->id, 'score' => (float) $attempt->fresh()->score,
        ], '10000000-0000-4000-8000-'.str_pad((string) $attempt->id, 12, '0', STR_PAD_LEFT));
        return response()->json([
            'attempt' => $this->testSummary($attempt->fresh()), 'results' => $results, 'timed_out' => (bool) $expired,
            'questions' => $questions->values(),
        ]);
    }

    /**
     * Lấy lịch sử các bài kiểm tra thẻ ghi nhớ đã hoàn thành của sinh viên.
     */
    public function testHistory(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->cardsForStudent($request, $course, $learningObject);
        $attempts = FlashcardTestAttempt::where('student_id', $request->user()->id)
            ->where('learning_object_id', $learningObject->id)->where('status', 'completed')->latest('submitted_at')->get();
        return response()->json(['attempts' => $attempts->map(fn ($attempt) => $this->testSummary($attempt))]);
    }

    /**
     * Kiểm tra quyền truy cập và lấy danh sách thẻ ghi nhớ kèm UUID và mã băm nội dung.
     */
    private function cardsForStudent(Request $request, Course $course, LearningObject $object): Collection
    {
        abort_unless($object->course_id === $course->id && $object->status === 'published' && $object->type === 'flashcard', 404);
        // Enrolled in the course (403) and the object belongs to the student's own section (404).
        app(ClassSectionScope::class)->ensureStudentCanReach($course, $request->user(), $object);
        $version = $object->publishedVersion()->first() ?: $object->latestVersion()->firstOrFail();
        $cards = collect($version->content_payload['cards'] ?? []);
        return $cards->values()->map(function ($card, $index) use ($object) {
            $uuid = (string) ($card['card_uuid'] ?? $card['uuid'] ?? "legacy-{$object->id}-".($card['id'] ?? $index + 1));
            return array_merge($card, [
                'card_uuid' => $uuid,
                'content_hash' => hash('sha256', ($card['front'] ?? '')."\n".($card['back'] ?? '')),
            ]);
        });
    }

    /**
     * Chuẩn hóa dữ liệu tiến độ FSRS của một thẻ để trả về API.
     */
    private function progressPayload(FlashcardProgress $progress): array
    {
        return [
            'card_uuid' => $progress->card_uuid, 'state' => $progress->state, 'due_at' => $progress->due_at,
            'last_review_at' => $progress->last_review_at, 'stability' => $progress->stability,
            'difficulty' => $progress->difficulty, 'retrievability' => $progress->retrievability,
            'reps' => $progress->reps, 'lapses' => $progress->lapses, 'is_starred' => $progress->is_starred,
        ];
    }

    /**
     * Định dạng thông tin tóm tắt của một lượt kiểm tra thẻ ghi nhớ.
     */
    private function testSummary(FlashcardTestAttempt $attempt, bool $withDraft = false): array
    {
        $summary = [
            'id' => $attempt->id, 'score' => (float) $attempt->score, 'correct_count' => $attempt->correct_count,
            'total_questions' => count($attempt->question_snapshot ?? []), 'status' => $attempt->status,
            'started_at' => $attempt->started_at, 'expires_at' => $attempt->expires_at, 'submitted_at' => $attempt->submitted_at,
            'settings' => $attempt->settings, 'auto_submitted' => $attempt->auto_submitted,
        ];
        if ($withDraft) $summary['draft_answers'] = $attempt->draft_answers ?? [];
        return $summary;
    }

    /**
     * Xác thực danh sách câu trả lời gửi lên khớp với bộ câu hỏi kiểm tra thẻ ghi nhớ.
     */
    private function validatedTestAnswers(Request $request, Collection $questions): Collection
    {
        $data = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*.question_index' => ['required', 'integer', 'distinct'],
            'answers.*.selected_index' => ['nullable', 'integer', 'min:0'],
        ]);
        $answers = collect($data['answers']);
        $validIndexes = $questions->pluck('question_index');
        abort_unless($answers->pluck('question_index')->diff($validIndexes)->isEmpty(), 422, 'Có câu trả lời không thuộc bài kiểm tra Flashcard này.');
        foreach ($answers as $answer) {
            $question = $questions->firstWhere('question_index', $answer['question_index']);
            if ($answer['selected_index'] !== null) {
                abort_unless(array_key_exists($answer['selected_index'], $question['options']), 422, 'Có lựa chọn không thuộc câu hỏi tương ứng.');
            }
        }
        return $answers;
    }

    /**
     * Chấm điểm và lưu kết quả hoàn thành bài kiểm tra thẻ ghi nhớ.
     */
    private function completeTest(FlashcardTestAttempt $attempt, Collection $answers, bool $autoSubmitted): Collection
    {
        $questions = collect($attempt->question_snapshot);
        $submitted = $answers->keyBy('question_index');
        $results = $questions->map(function ($question) use ($submitted) {
            $selected = $submitted->get($question['question_index'])['selected_index'] ?? null;
            return [
                'question_index' => $question['question_index'], 'selected_index' => $selected,
                'correct_index' => $question['correct_index'], 'is_correct' => $selected === $question['correct_index'],
                'citations' => $question['citations'] ?? [],
            ];
        });
        $correct = $results->where('is_correct', true)->count();
        $attempt->update([
            'answers' => $results->all(), 'correct_count' => $correct,
            'score' => round(($correct / max(1, $questions->count())) * 100, 2),
            'status' => 'completed', 'submitted_at' => now(), 'auto_submitted' => $autoSubmitted,
        ]);
        return $results;
    }

    /**
     * Loại bỏ chỉ số đáp án đúng khỏi danh sách câu hỏi gửi cho sinh viên.
     */
    private function publicTestQuestions(array|Collection $questions): Collection
    {
        return collect($questions)->map(fn ($question) => collect($question)->except('correct_index')->all())->values();
    }

    /**
     * Kiểm tra lượt kiểm tra thẻ ghi nhớ thuộc về đúng sinh viên và học liệu hiện tại.
     */
    private function ensureTestOwner(Request $request, LearningObject $object, FlashcardTestAttempt $attempt): void
    {
        abort_unless($attempt->student_id === $request->user()->id && $attempt->learning_object_id === $object->id, 404);
    }
}
