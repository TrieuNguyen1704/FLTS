<?php

namespace App\Http\Controllers;

use App\Models\ClassSection;
use App\Models\Course;
use App\Models\FlashcardStudySession;
use App\Models\FlashcardTestAttempt;
use App\Models\LearningEvent;
use App\Models\LearningObject;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\ClassSectionScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class LearningAnalyticsController
{
    private const COMPLETION_EVENTS = [
        'quiz_completed',
        'flashcard_session_completed',
        'flashcard_test_completed',
        'mindmap_completed',
        'slide_completed',
    ];

    /**
     * Trả về báo cáo phân tích học tập tổng hợp của một khóa học cho giảng viên.
     */
    public function show(Request $request, Course $course): JsonResponse
    {
        $this->authorizeOwner($request, $course);
        $filters = $this->validatedFilters($request);
        $this->validateObjectFilter($course, $filters);

        $eventRows = $this->eventQuery($course, $filters)->get();
        $quizAttempts = $this->quizAttemptQuery($course, $filters)->get();
        $objects = $this->objectsQuery($course, $filters)->orderBy('title')->get();
        $enrolledStudents = $this->studentsQuery($course, $filters)->count();
        $activeStudentIds = $eventRows->pluck('user_id')
            ->merge($quizAttempts->pluck('student_id'))
            ->unique();
        $publishedObjectCount = $objects->where('status', 'published')->count();
        $completedPairs = $eventRows->whereIn('event_type', self::COMPLETION_EVENTS)
            ->filter(fn ($event) => $event->learning_object_id)
            ->unique(fn ($event) => $event->user_id.'-'.$event->learning_object_id)
            ->count();
        $possibleCompletions = $enrolledStudents * $publishedObjectCount;
        $lastActivity = collect([$eventRows->max('occurred_at'), $quizAttempts->max('submitted_at')])->filter()->max();

        return response()->json([
            'course' => ['id' => $course->id, 'name' => $course->name, 'code' => $course->code],
            'class_section' => ClassSectionScope::present($filters['class_section'] ?? null),
            'summary' => [
                'enrolled_students' => $enrolledStudents,
                'active_students' => $activeStudentIds->count(),
                'inactive_students' => max(0, $enrolledStudents - $activeStudentIds->count()),
                'published_learning_objects' => $publishedObjectCount,
                'content_opens' => $eventRows->where('event_type', 'learning_object_opened')->count(),
                'completions' => $eventRows->whereIn('event_type', self::COMPLETION_EVENTS)->count(),
                'completion_rate' => $possibleCompletions > 0 ? round(($completedPairs / $possibleCompletions) * 100, 1) : 0,
                'quiz_attempts' => $quizAttempts->count(),
                'average_quiz_score' => $quizAttempts->isEmpty() ? null : round((float) $quizAttempts->avg('score'), 2),
                'last_activity_at' => $lastActivity?->toISOString(),
            ],
            'events_by_type' => $eventRows->groupBy('event_type')->map->count(),
            'learning_objects' => $objects->map(fn (LearningObject $object) => $this->objectSummary(
                $object,
                $eventRows->where('learning_object_id', $object->id),
                $quizAttempts->filter(fn (QuizAttempt $attempt) => $attempt->quiz?->learning_object_id === $object->id),
                $enrolledStudents,
            ))->values(),
        ]);
    }

    /**
     * Liệt kê tiến độ học tập của từng sinh viên trong khóa học kèm tìm kiếm, lọc và phân trang.
     */
    public function students(Request $request, Course $course): JsonResponse
    {
        $this->authorizeOwner($request, $course);
        $filters = $this->validatedFilters($request, true);
        $this->validateObjectFilter($course, $filters);

        $students = $this->studentsQuery($course, $filters)
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($nested) use ($search) {
                    $nested->where('users.name', 'like', "%{$search}%")
                        ->orWhere('users.email', 'like', "%{$search}%");
                });
            })
            ->orderBy('users.name')
            ->get();
        $studentIds = $students->pluck('id');
        $events = $this->eventQuery($course, $filters)->whereIn('user_id', $studentIds)->get();
        $attempts = $this->quizAttemptQuery($course, $filters)->whereIn('student_id', $studentIds)->get();
        // Each student is measured against the published objects of their own section.
        $publishedBySection = $this->objectsQuery($course, $filters)->where('status', 'published')
            ->when($filters['learning_object_id'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->get(['id', 'class_section_id'])->countBy('class_section_id');

        $rows = $students->map(fn (User $student) => $this->studentSummary(
            $student,
            $events->where('user_id', $student->id),
            $attempts->where('student_id', $student->id),
            (int) ($publishedBySection[$student->pivot->class_section_id] ?? 0),
        ) + ['class_section_id' => (int) $student->pivot->class_section_id]);

        $activity = $filters['activity'] ?? 'all';
        $rows = $rows->filter(fn (array $row) => match ($activity) {
            'active' => $row['last_activity_at'] !== null,
            'inactive' => $row['last_activity_at'] === null,
            'completed' => $row['completed_learning_objects'] > 0,
            'not_completed' => $row['completed_learning_objects'] < $row['total_learning_objects'],
            default => true,
        })->sortBy([
            fn (array $a, array $b) => ($b['last_activity_at'] ?? '') <=> ($a['last_activity_at'] ?? ''),
            fn (array $a, array $b) => $a['name'] <=> $b['name'],
        ])->values();

        return response()->json($this->paginateCollection($rows, (int) ($filters['page'] ?? 1), (int) ($filters['per_page'] ?? 15)));
    }

    /**
     * Xem chi tiết tiến độ học tập, điểm quiz và nhật ký hoạt động của một sinh viên.
     */
    public function student(Request $request, Course $course, User $student): JsonResponse
    {
        $this->authorizeOwner($request, $course);
        abort_unless($student->role === 'student' && $course->students()->where('users.id', $student->id)->exists(), 404);
        $filters = $this->validatedFilters($request);

        $events = $this->eventQuery($course, $filters)
            ->with(['user:id,name,email', 'learningObject:id,title,type'])
            ->where('user_id', $student->id)
            ->get();
        $attempts = $this->quizAttemptQuery($course, $filters)->where('student_id', $student->id)->get();
        $sessions = $this->flashcardSessionQuery($course, $filters)->where('student_id', $student->id)->get();
        $tests = $this->flashcardTestQuery($course, $filters)->where('student_id', $student->id)->get();
        $section = $course->sectionOf($student);
        $objects = $course->learningObjects()->where('class_section_id', $section?->id)->orderBy('title')->get();

        return response()->json([
            'student' => ['id' => $student->id, 'name' => $student->name, 'email' => $student->email],
            'class_section' => ClassSectionScope::present($section),
            'summary' => $this->studentSummary($student, $events, $attempts, $objects->where('status', 'published')->count()),
            'learning_objects' => $objects->map(function (LearningObject $object) use ($events, $attempts, $sessions, $tests) {
                $objectEvents = $events->where('learning_object_id', $object->id);
                $objectAttempts = $attempts->filter(fn (QuizAttempt $attempt) => $attempt->quiz?->learning_object_id === $object->id);
                $objectSessions = $sessions->where('learning_object_id', $object->id);
                $objectTests = $tests->where('learning_object_id', $object->id);
                $completedEvents = $objectEvents->whereIn('event_type', self::COMPLETION_EVENTS);
                $hasStarted = $objectEvents->isNotEmpty() || $objectAttempts->isNotEmpty() || $objectSessions->isNotEmpty() || $objectTests->isNotEmpty();
                $lastActivity = collect([
                    $objectEvents->max('occurred_at'),
                    $objectAttempts->max('submitted_at'),
                    $objectSessions->max('completed_at'),
                    $objectTests->max('submitted_at'),
                ])->filter()->max();

                return [
                    'id' => $object->id,
                    'title' => $object->title,
                    'type' => $object->type,
                    'status' => $object->status,
                    'engagement_status' => $completedEvents->isNotEmpty() ? 'completed' : ($hasStarted ? 'started' : 'not_started'),
                    'first_opened_at' => $objectEvents->where('event_type', 'learning_object_opened')->min('occurred_at')?->toISOString(),
                    'completed_at' => $completedEvents->max('occurred_at')?->toISOString(),
                    'last_activity_at' => $lastActivity?->toISOString(),
                    'quiz_attempts' => $objectAttempts->count(),
                    'latest_quiz_score' => $objectAttempts->sortByDesc('submitted_at')->first()?->score !== null
                        ? (float) $objectAttempts->sortByDesc('submitted_at')->first()->score : null,
                    'best_quiz_score' => $objectAttempts->isEmpty() ? null : (float) $objectAttempts->max('score'),
                    'flashcard_sessions' => $objectSessions->count(),
                    'flashcard_tests' => $objectTests->where('status', 'completed')->count(),
                    'latest_flashcard_test_score' => $objectTests->where('status', 'completed')->sortByDesc('submitted_at')->first()?->score,
                ];
            })->values(),
            'quiz_attempts' => $attempts->sortByDesc('submitted_at')->map(fn (QuizAttempt $attempt) => [
                'id' => $attempt->id,
                'learning_object_id' => $attempt->quiz?->learning_object_id,
                'learning_object_title' => $attempt->quiz?->learningObject?->title,
                'attempt_number' => $attempt->attempt_number,
                'score' => (float) $attempt->score,
                'total_correct' => $attempt->total_correct,
                'total_questions' => $attempt->quiz?->total_questions,
                'submitted_at' => $attempt->submitted_at?->toISOString(),
                'auto_submitted' => (bool) $attempt->auto_submitted,
            ])->values(),
            'activity' => $this->activityRows($events->sortByDesc('occurred_at')->take(50)),
        ]);
    }

    /**
     * Xem thống kê mức độ tham gia và hoàn thành của sinh viên đối với một học liệu cụ thể.
     */
    public function learningObject(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->authorizeOwner($request, $course);
        abort_unless($learningObject->course_id === $course->id, 404);
        $filters = $this->validatedFilters($request);
        $filters['learning_object_id'] = $learningObject->id;

        // Only students of the object's section can open it, so they are the denominator.
        $students = $course->students()->wherePivot('class_section_id', $learningObject->class_section_id)->orderBy('users.name')->get();
        $events = $this->eventQuery($course, $filters)->get();
        $attempts = $this->quizAttemptQuery($course, $filters)->get();
        $sessions = $this->flashcardSessionQuery($course, $filters)->get();
        $tests = $this->flashcardTestQuery($course, $filters)->get();
        $completedStudentIds = $events->whereIn('event_type', self::COMPLETION_EVENTS)->pluck('user_id')->unique();
        $openedStudentIds = $events->where('event_type', 'learning_object_opened')->pluck('user_id')->unique();

        return response()->json([
            'learning_object' => [
                'id' => $learningObject->id,
                'title' => $learningObject->title,
                'type' => $learningObject->type,
                'status' => $learningObject->status,
                'class_section' => ClassSectionScope::present($learningObject->classSection),
            ],
            'summary' => [
                'enrolled_students' => $students->count(),
                'opened_students' => $openedStudentIds->count(),
                'completed_students' => $completedStudentIds->count(),
                'completion_rate' => $students->isEmpty() ? 0 : round(($completedStudentIds->count() / $students->count()) * 100, 1),
                'quiz_attempts' => $attempts->count(),
                'average_quiz_score' => $attempts->isEmpty() ? null : round((float) $attempts->avg('score'), 2),
            ],
            'students' => $students->map(function (User $student) use ($events, $attempts, $sessions, $tests) {
                $studentEvents = $events->where('user_id', $student->id);
                $studentAttempts = $attempts->where('student_id', $student->id);
                $studentSessions = $sessions->where('student_id', $student->id);
                $studentTests = $tests->where('student_id', $student->id);
                $completed = $studentEvents->whereIn('event_type', self::COMPLETION_EVENTS);
                $hasStarted = $studentEvents->isNotEmpty() || $studentAttempts->isNotEmpty() || $studentSessions->isNotEmpty() || $studentTests->isNotEmpty();
                $lastActivity = collect([
                    $studentEvents->max('occurred_at'),
                    $studentAttempts->max('submitted_at'),
                    $studentSessions->max('completed_at'),
                    $studentTests->max('submitted_at'),
                ])->filter()->max();

                return [
                    'id' => $student->id,
                    'name' => $student->name,
                    'email' => $student->email,
                    'engagement_status' => $completed->isNotEmpty() ? 'completed' : ($hasStarted ? 'started' : 'not_started'),
                    'first_opened_at' => $studentEvents->where('event_type', 'learning_object_opened')->min('occurred_at')?->toISOString(),
                    'completed_at' => $completed->max('occurred_at')?->toISOString(),
                    'last_activity_at' => $lastActivity?->toISOString(),
                    'quiz_attempts' => $studentAttempts->count(),
                    'latest_quiz_score' => $studentAttempts->sortByDesc('submitted_at')->first()?->score !== null
                        ? (float) $studentAttempts->sortByDesc('submitted_at')->first()->score : null,
                    'best_quiz_score' => $studentAttempts->isEmpty() ? null : (float) $studentAttempts->max('score'),
                    'flashcard_sessions' => $studentSessions->count(),
                    'flashcard_tests' => $studentTests->where('status', 'completed')->count(),
                ];
            })->sortBy(function (array $row) {
                $priority = ['completed' => 0, 'started' => 1, 'not_started' => 2];
                return sprintf('%d-%s', $priority[$row['engagement_status']], mb_strtolower($row['name']));
            })->values(),
        ]);
    }

    /**
     * So sánh số liệu phân tích học tập giữa từng lớp học phần trong khóa học.
     */
    public function classSections(Request $request, Course $course): JsonResponse
    {
        $this->authorizeOwner($request, $course);
        $filters = $this->validatedFilters($request);

        $rows = $course->classSections()->get()->map(function (ClassSection $section) use ($course, $filters) {
            $scoped = ['class_section' => $section] + $filters;
            $events = $this->eventQuery($course, $scoped)->get();
            $attempts = $this->quizAttemptQuery($course, $scoped)->get();
            $students = $this->studentsQuery($course, $scoped)->count();
            $published = $this->objectsQuery($course, $scoped)->where('status', 'published')->count();
            $completedPairs = $events->whereIn('event_type', self::COMPLETION_EVENTS)
                ->filter(fn ($event) => $event->learning_object_id)
                ->unique(fn ($event) => $event->user_id.'-'.$event->learning_object_id)
                ->count();
            $active = $events->pluck('user_id')->merge($attempts->pluck('student_id'))->unique()->count();
            $possible = $students * $published;

            return ClassSectionScope::present($section) + [
                'enrolled_students' => $students,
                'active_students' => $active,
                'published_learning_objects' => $published,
                'completions' => $events->whereIn('event_type', self::COMPLETION_EVENTS)->count(),
                'completion_rate' => $possible > 0 ? round(($completedPairs / $possible) * 100, 1) : 0,
                'quiz_attempts' => $attempts->count(),
                'average_quiz_score' => $attempts->isEmpty() ? null : round((float) $attempts->avg('score'), 2),
            ];
        })->values();

        return response()->json([
            'course' => ['id' => $course->id, 'name' => $course->name, 'code' => $course->code],
            'class_sections' => $rows,
        ]);
    }

    /**
     * Lấy nhật ký sự kiện học tập của khóa học có lọc theo loại sự kiện, tìm kiếm và phân trang.
     */
    public function activity(Request $request, Course $course): JsonResponse
    {
        $this->authorizeOwner($request, $course);
        $filters = $this->validatedFilters($request, true, true);
        $this->validateObjectFilter($course, $filters);

        $query = $this->eventQuery($course, $filters)->with(['user:id,name,email', 'learningObject:id,title,type']);
        if (!empty($filters['event_type'])) $query->where('event_type', $filters['event_type']);
        if (!empty($filters['search'])) {
            $query->whereHas('user', function ($userQuery) use ($filters) {
                $userQuery->where('name', 'like', '%'.$filters['search'].'%')
                    ->orWhere('email', 'like', '%'.$filters['search'].'%');
            });
        }

        $paginator = $query->latest('occurred_at')->paginate((int) ($filters['per_page'] ?? 20));
        return response()->json([
            'data' => $this->activityRows(collect($paginator->items())),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Tổng hợp số liệu lượt mở, hoàn thành và điểm kiểm tra trung bình của một học liệu.
     */
    private function objectSummary(LearningObject $object, Collection $events, Collection $attempts, int $enrolledStudents): array
    {
        $opened = $events->where('event_type', 'learning_object_opened')->pluck('user_id')->unique();
        $completed = $events->whereIn('event_type', self::COMPLETION_EVENTS)->pluck('user_id')->unique();
        $lastActivity = collect([$events->max('occurred_at'), $attempts->max('submitted_at')])->filter()->max();

        return [
            'id' => $object->id,
            'title' => $object->title,
            'type' => $object->type,
            'status' => $object->status,
            'opens' => $events->where('event_type', 'learning_object_opened')->count(),
            'unique_students' => $opened->count(),
            'opened_students' => $opened->count(),
            'completed_students' => $completed->count(),
            'completion_rate' => $enrolledStudents > 0 ? round(($completed->count() / $enrolledStudents) * 100, 1) : 0,
            'quiz_attempts' => $attempts->count(),
            'average_quiz_score' => $attempts->isEmpty() ? null : round((float) $attempts->avg('score'), 2),
            'last_activity_at' => $lastActivity?->toISOString(),
        ];
    }

    /**
     * Tổng hợp tiến độ hoàn thành học liệu và điểm kiểm tra của một sinh viên.
     */
    private function studentSummary(User $student, Collection $events, Collection $attempts, int $totalObjects): array
    {
        $opened = $events->where('event_type', 'learning_object_opened')->pluck('learning_object_id')->filter()->unique();
        $completed = $events->whereIn('event_type', self::COMPLETION_EVENTS)->pluck('learning_object_id')->filter()->unique();
        $latestAttempt = $attempts->sortByDesc('submitted_at')->first();
        $lastActivity = collect([$events->max('occurred_at'), $attempts->max('submitted_at')])->filter()->max();

        return [
            'id' => $student->id,
            'name' => $student->name,
            'email' => $student->email,
            'opened_learning_objects' => $opened->count(),
            'completed_learning_objects' => $completed->count(),
            'total_learning_objects' => $totalObjects,
            'completion_rate' => $totalObjects > 0 ? round(($completed->count() / $totalObjects) * 100, 1) : 0,
            'quiz_learning_objects' => $attempts->map(fn (QuizAttempt $attempt) => $attempt->quiz?->learning_object_id)->filter()->unique()->count(),
            'quiz_attempts' => $attempts->count(),
            'latest_quiz_score' => $latestAttempt?->score !== null ? (float) $latestAttempt->score : null,
            'best_quiz_score' => $attempts->isEmpty() ? null : (float) $attempts->max('score'),
            'last_activity_at' => $lastActivity?->toISOString(),
        ];
    }

    /**
     * Chuẩn hóa danh sách sự kiện học tập kèm thông tin sinh viên và học liệu.
     */
    private function activityRows(Collection $events): Collection
    {
        return $events->map(fn (LearningEvent $event) => [
            'id' => $event->id,
            'event_type' => $event->event_type,
            'metadata' => $event->metadata ?? [],
            'occurred_at' => $event->occurred_at?->toISOString(),
            'student' => $event->relationLoaded('user') && $event->user
                ? ['id' => $event->user->id, 'name' => $event->user->name, 'email' => $event->user->email]
                : ['id' => $event->user_id],
            'learning_object' => $event->relationLoaded('learningObject') && $event->learningObject
                ? ['id' => $event->learningObject->id, 'title' => $event->learningObject->title, 'type' => $event->learningObject->type]
                : ['id' => $event->learning_object_id],
        ])->values();
    }

    /**
     * Khởi tạo truy vấn sự kiện học tập theo khóa học và bộ lọc thời gian, lớp học phần.
     */
    private function eventQuery(Course $course, array $filters)
    {
        return LearningEvent::query()->where('course_id', $course->id)
            ->when($filters['class_section'] ?? null, fn ($query, ClassSection $section) => $query->where('class_section_id', $section->id))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where('occurred_at', '>=', $date))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where('occurred_at', '<=', $date.' 23:59:59'))
            ->when($filters['learning_object_id'] ?? null, fn ($query, $id) => $query->where('learning_object_id', $id));
    }

    /**
     * Khởi tạo truy vấn các lượt làm bài kiểm tra đã hoàn thành theo khóa học và bộ lọc.
     */
    private function quizAttemptQuery(Course $course, array $filters)
    {
        return QuizAttempt::query()->with(['quiz.learningObject'])->where('status', 'completed')
            ->whereHas('quiz.learningObject', function ($query) use ($course, $filters) {
                $query->where('course_id', $course->id)
                    ->when($filters['class_section'] ?? null, fn ($nested, ClassSection $section) => $nested->where('class_section_id', $section->id))
                    ->when($filters['learning_object_id'] ?? null, fn ($nested, $id) => $nested->whereKey($id));
            })
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where('submitted_at', '>=', $date))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where('submitted_at', '<=', $date.' 23:59:59'));
    }

    /**
     * Khởi tạo truy vấn các phiên học thẻ ghi nhớ theo khóa học và bộ lọc.
     */
    private function flashcardSessionQuery(Course $course, array $filters)
    {
        return FlashcardStudySession::query()->with('learningObject')
            ->whereHas('learningObject', fn ($query) => $query->where('course_id', $course->id)
                ->when($filters['class_section'] ?? null, fn ($nested, ClassSection $section) => $nested->where('class_section_id', $section->id)))
            ->when($filters['learning_object_id'] ?? null, fn ($query, $id) => $query->where('learning_object_id', $id))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where('started_at', '>=', $date))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where('started_at', '<=', $date.' 23:59:59'));
    }

    /**
     * Khởi tạo truy vấn các lượt kiểm tra thẻ ghi nhớ theo khóa học và bộ lọc.
     */
    private function flashcardTestQuery(Course $course, array $filters)
    {
        return FlashcardTestAttempt::query()
            ->whereHas('learningObject', fn ($query) => $query->where('course_id', $course->id)
                ->when($filters['class_section'] ?? null, fn ($nested, ClassSection $section) => $nested->where('class_section_id', $section->id)))
            ->when($filters['learning_object_id'] ?? null, fn ($query, $id) => $query->where('learning_object_id', $id))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where('started_at', '>=', $date))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where('started_at', '<=', $date.' 23:59:59'));
    }

    /**
     * Xác thực tham số lọc thời gian, lớp học phần, học liệu và phân trang từ request.
     */
    private function validatedFilters(Request $request, bool $withListing = false, bool $withEventType = false): array
    {
        $rules = [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'learning_object_id' => ['nullable', 'integer'],
            'class_section_id' => ['nullable', 'integer'],
        ];
        if ($withListing) {
            $rules += [
                'search' => ['nullable', 'string', 'max:150'],
                'activity' => ['nullable', 'in:all,active,inactive,completed,not_completed'],
                'page' => ['nullable', 'integer', 'min:1'],
                'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
            ];
        }
        if ($withEventType) $rules['event_type'] = ['nullable', 'string', 'max:64'];
        $filters = $request->validate($rules);
        // Resolved against the route course: a section of another course is a 404.
        $filters['class_section'] = app(ClassSectionScope::class)->optionalFilter($request, $request->route('course'));
        return $filters;
    }

    /**
     * Khởi tạo truy vấn học liệu của khóa học theo bộ lọc lớp học phần.
     */
    private function objectsQuery(Course $course, array $filters)
    {
        return $course->learningObjects()
            ->when($filters['class_section'] ?? null, fn ($query, ClassSection $section) => $query->where('class_section_id', $section->id));
    }

    /**
     * Khởi tạo truy vấn danh sách sinh viên của khóa học, lọc theo lớp học phần nếu có.
     */
    private function studentsQuery(Course $course, array $filters)
    {
        // Not ->when(): it is forwarded to the plain query builder, where wherePivot becomes a dynamic where on a "pivot" column.
        $query = $course->students();
        if (($section = $filters['class_section'] ?? null) instanceof ClassSection) {
            $query->wherePivot('class_section_id', $section->id);
        }
        return $query;
    }

    /**
     * Kiểm tra học liệu được lọc có thuộc khóa học hiện tại hay không.
     */
    private function validateObjectFilter(Course $course, array $filters): void
    {
        if (!empty($filters['learning_object_id'])) {
            abort_unless($course->learningObjects()->whereKey($filters['learning_object_id'])->exists(), 422);
        }
    }

    /**
     * Kiểm tra người dùng hiện tại là giảng viên sở hữu khóa học.
     */
    private function authorizeOwner(Request $request, Course $course): void
    {
        abort_unless($request->user()->role === 'lecturer' && $course->lecturer_id === $request->user()->id, 403);
    }

    /**
     * Phân trang thủ công một Collection và trả về dữ liệu kèm metadata phân trang.
     */
    private function paginateCollection(Collection $rows, int $page, int $perPage): array
    {
        $total = $rows->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);
        return [
            'data' => $rows->forPage($page, $perPage)->values(),
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }
}
