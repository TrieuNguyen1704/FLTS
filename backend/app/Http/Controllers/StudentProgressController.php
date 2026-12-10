<?php

namespace App\Http\Controllers;

use App\Models\ClassSection;
use App\Models\Course;
use App\Models\FlashcardProgress;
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

class StudentProgressController
{
    private const COMPLETION_EVENTS = [
        'quiz_completed',
        'flashcard_session_completed',
        'flashcard_test_completed',
        'mindmap_completed',
        'slide_completed',
    ];

    /**
     * Trả về bảng tổng quan tiến độ học tập của sinh viên trên tất cả khóa học đã ghi danh.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $student = $request->user();
        $courses = $this->coursesFor($student);
        $data = $this->loadProgressData($student, $courses);
        $courseRows = $courses->map(fn (Course $course) => $this->courseProgress($course, $data))->values();
        $objectRows = $courseRows->flatMap(fn (array $course) => $course['learning_objects']);
        $attempts = $data['attempts'];

        return response()->json([
            'summary' => [
                'enrolled_courses' => $courses->count(),
                'published_learning_objects' => $objectRows->count(),
                'completed_learning_objects' => $objectRows->where('engagement_status', 'completed')->count(),
                'in_progress_learning_objects' => $objectRows->where('engagement_status', 'started')->count(),
                'due_flashcards' => $objectRows->sum('due_cards'),
                'quiz_attempts' => $attempts->count(),
                'latest_quiz_score' => $attempts->sortByDesc('submitted_at')->first()?->score !== null
                    ? (float) $attempts->sortByDesc('submitted_at')->first()->score : null,
                'best_quiz_score' => $attempts->isEmpty() ? null : (float) $attempts->max('score'),
            ],
            'continue_learning' => $objectRows->whereNotNull('last_activity_at')
                ->sortByDesc('last_activity_at')->first(),
            'courses' => $courseRows->map(fn (array $course) => collect($course)->except('learning_objects')->all())->values(),
            'learning_objects' => $objectRows->values(),
            'recent_activity' => $this->recentActivity($data['events'], $courses),
        ]);
    }

    /**
     * Lấy chi tiết tiến độ học tập của sinh viên trong một khóa học cụ thể.
     */
    public function course(Request $request, Course $course): JsonResponse
    {
        $student = $request->user();
        abort_unless($course->students()->where('users.id', $student->id)->exists(), 403);

        $courses = $this->coursesFor($student)->where('id', $course->id)->values();
        $data = $this->loadProgressData($student, $courses);
        $progress = $this->courseProgress($courses->firstOrFail(), $data);

        return response()->json(['course' => $progress]);
    }

    /**
     * Lấy danh sách khóa học sinh viên đã ghi danh kèm các học liệu đã xuất bản thuộc lớp học phần của sinh viên.
     */
    private function coursesFor(User $student): Collection
    {
        return $student->enrolledCourses()
            ->with([
                'lecturer:id,name,email',
                'learningObjects' => fn ($query) => $query
                    ->where('status', 'published')
                    ->with(['publishedVersion.quiz', 'quiz']),
            ])
            ->latest('course_enrollments.created_at')
            ->get()
            ->each(function (Course $course) {
                // Progress counts only the published objects of the student's own section.
                $sectionId = (int) $course->pivot->class_section_id;
                $course->setRelation('learningObjects', $course->learningObjects
                    ->filter(fn (LearningObject $object) => (int) $object->class_section_id === $sectionId)->values());
            });
    }

    /**
     * Tải toàn bộ sự kiện, lượt làm quiz, phiên học và kiểm tra flashcard của sinh viên theo các khóa học.
     */
    private function loadProgressData(User $student, Collection $courses): array
    {
        $courseIds = $courses->pluck('id');
        $objectIds = $courses->flatMap(fn (Course $course) => $course->learningObjects)->pluck('id');

        return [
            'events' => LearningEvent::query()
                ->with(['course:id,name,code', 'learningObject:id,title,type'])
                ->where('user_id', $student->id)
                ->whereIn('course_id', $courseIds)
                ->whereIn('learning_object_id', $objectIds)
                ->latest('occurred_at')
                ->get(),
            'attempts' => QuizAttempt::query()
                ->with('quiz.learningObject')
                ->where('student_id', $student->id)
                ->where('status', 'completed')
                ->whereHas('quiz.learningObject', fn ($query) => $query->whereIn('id', $objectIds))
                ->get(),
            'sessions' => FlashcardStudySession::query()
                ->where('student_id', $student->id)
                ->whereIn('learning_object_id', $objectIds)
                ->get(),
            'tests' => FlashcardTestAttempt::query()
                ->where('student_id', $student->id)
                ->whereIn('learning_object_id', $objectIds)
                ->get(),
            'flashcard_progress' => FlashcardProgress::query()
                ->where('student_id', $student->id)
                ->whereIn('learning_object_id', $objectIds)
                ->get(),
        ];
    }

    /**
     * Tính toán tóm tắt tiến độ của sinh viên trong một khóa học.
     */
    private function courseProgress(Course $course, array $data): array
    {
        $objects = $course->learningObjects->map(fn (LearningObject $object) => $this->objectProgress($course, $object, $data))->values();
        $lastActivity = $objects->pluck('last_activity_at')->filter()->max();
        $continue = $objects->whereNotNull('last_activity_at')->sortByDesc('last_activity_at')->first();

        return [
            'id' => $course->id,
            'name' => $course->name,
            'code' => $course->code,
            'description' => $course->description,
            'lecturer' => $course->lecturer,
            'class_section' => ClassSectionScope::present(ClassSection::find($course->pivot?->class_section_id)),
            'summary' => [
                'total_learning_objects' => $objects->count(),
                'completed_learning_objects' => $objects->where('engagement_status', 'completed')->count(),
                'in_progress_learning_objects' => $objects->where('engagement_status', 'started')->count(),
                'not_started_learning_objects' => $objects->where('engagement_status', 'not_started')->count(),
                'completion_rate' => $objects->isEmpty()
                    ? 0
                    : round(($objects->where('engagement_status', 'completed')->count() / $objects->count()) * 100, 1),
                'due_flashcards' => $objects->sum('due_cards'),
                'last_activity_at' => $lastActivity,
            ],
            'continue_learning' => $continue,
            'learning_objects' => $objects,
        ];
    }

    /**
     * Tổng hợp trạng thái tham gia, điểm số và thống kê chi tiết cho từng học liệu.
     */
    private function objectProgress(Course $course, LearningObject $object, array $data): array
    {
        $events = $data['events']->where('learning_object_id', $object->id);
        $attempts = $data['attempts']->filter(fn (QuizAttempt $attempt) => $attempt->quiz?->learning_object_id === $object->id);
        $sessions = $data['sessions']->where('learning_object_id', $object->id);
        $tests = $data['tests']->where('learning_object_id', $object->id);
        $progress = $data['flashcard_progress']->where('learning_object_id', $object->id);
        $completedEvents = $events->whereIn('event_type', self::COMPLETION_EVENTS);
        $hasCompleted = $completedEvents->isNotEmpty()
            || ($object->type === 'quiz' && $attempts->isNotEmpty())
            || ($object->type === 'flashcard' && ($sessions->whereNotNull('completed_at')->isNotEmpty() || $tests->where('status', 'completed')->isNotEmpty()));
        $hasStarted = $events->isNotEmpty() || $attempts->isNotEmpty() || $sessions->isNotEmpty() || $tests->isNotEmpty() || $progress->isNotEmpty();
        $lastActivity = collect([
            $events->max('occurred_at'),
            $attempts->max('submitted_at'),
            $sessions->max(fn ($session) => $session->completed_at ?: $session->started_at),
            $tests->max(fn ($test) => $test->submitted_at ?: $test->started_at),
            $progress->max('last_review_at'),
        ])->filter()->max();
        $completedAt = collect([
            $completedEvents->max('occurred_at'),
            $attempts->max('submitted_at'),
            $sessions->max('completed_at'),
            $tests->where('status', 'completed')->max('submitted_at'),
        ])->filter()->max();
        $latestAttempt = $attempts->sortByDesc('submitted_at')->first();
        $completedTests = $tests->where('status', 'completed');
        $latestTest = $completedTests->sortByDesc('submitted_at')->first();
        $version = $object->publishedVersion;
        $payload = $version?->content_payload ?? [];
        $quiz = $version?->quiz ?: $object->quiz;
        $dueCards = $progress->filter(fn (FlashcardProgress $item) => $item->state !== 'new' && $item->due_at && $item->due_at->lte(now()))->count();

        return [
            'id' => $object->id,
            'course_id' => $course->id,
            'course_name' => $course->name,
            'type' => $object->type,
            'title' => $version?->title ?: $object->title,
            'description' => $version?->description ?? $object->description,
            'published_version' => $version?->version_number,
            'engagement_status' => $hasCompleted ? 'completed' : ($hasStarted ? 'started' : 'not_started'),
            'first_opened_at' => $events->where('event_type', 'learning_object_opened')->min('occurred_at')?->toISOString(),
            'completed_at' => $completedAt?->toISOString(),
            'last_activity_at' => $lastActivity?->toISOString(),
            'total_questions' => $object->type === 'quiz' ? ($quiz?->total_questions ?? count($payload['questions'] ?? [])) : null,
            'passing_score' => $object->type === 'quiz' ? ($quiz?->passing_score ?? ($payload['passing_score'] ?? 60)) : null,
            'quiz_attempts' => $attempts->count(),
            'latest_quiz_score' => $latestAttempt?->score !== null ? (float) $latestAttempt->score : null,
            'best_quiz_score' => $attempts->isEmpty() ? null : (float) $attempts->max('score'),
            'passed_quiz' => $object->type === 'quiz' && $attempts->isNotEmpty()
                ? (float) $attempts->max('score') >= (float) ($quiz?->passing_score ?? ($payload['passing_score'] ?? 60))
                : null,
            'total_cards' => $object->type === 'flashcard' ? count($payload['cards'] ?? []) : null,
            'due_cards' => $object->type === 'flashcard' ? $dueCards : 0,
            'flashcard_sessions' => $sessions->count(),
            'flashcard_tests' => $completedTests->count(),
            'latest_flashcard_test_score' => $latestTest?->score !== null ? (float) $latestTest->score : null,
            'total_nodes' => $object->type === 'mindmap' ? $this->countNodes($payload['root'] ?? null) : null,
            'total_slides' => $object->type === 'slide' ? count($payload['slides'] ?? []) : null,
            'target_url' => $this->targetUrl($course->id, $object),
        ];
    }

    /**
     * Định dạng 8 hoạt động học tập gần nhất của sinh viên kèm liên kết điều hướng.
     */
    private function recentActivity(Collection $events, Collection $courses): Collection
    {
        $courseMap = $courses->keyBy('id');

        return $events->take(8)->map(function (LearningEvent $event) use ($courseMap) {
            $object = $event->learningObject;
            return [
                'id' => $event->id,
                'event_type' => $event->event_type,
                'occurred_at' => $event->occurred_at?->toISOString(),
                'metadata' => $event->metadata ?? [],
                'course' => $event->course ?: $courseMap->get($event->course_id),
                'learning_object' => $object ? [
                    'id' => $object->id,
                    'title' => $object->title,
                    'type' => $object->type,
                    'target_url' => $this->targetUrl($event->course_id, $object),
                ] : null,
            ];
        })->values();
    }

    /**
     * Tạo đường dẫn frontend tới trang học tập tương ứng với loại học liệu.
     */
    private function targetUrl(int $courseId, LearningObject $object): string
    {
        return match ($object->type) {
            'quiz' => "/student/courses/{$courseId}/quizzes/{$object->id}",
            'flashcard' => "/student/courses/{$courseId}/flashcards/{$object->id}",
            'mindmap' => "/student/courses/{$courseId}/mindmaps/{$object->id}",
            'slide' => "/student/courses/{$courseId}/slides/{$object->id}",
            default => "/student/courses/{$courseId}",
        };
    }

    /**
     * Đếm đệ quy tổng số nút trong cây sơ đồ tư duy.
     */
    private function countNodes(?array $node): int
    {
        if (!$node) {
            return 0;
        }

        return 1 + array_sum(array_map(fn ($child) => $this->countNodes($child), $node['children'] ?? []));
    }
}
