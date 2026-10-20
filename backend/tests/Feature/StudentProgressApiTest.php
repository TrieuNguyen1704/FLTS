<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\FlashcardProgress;
use App\Models\LearningEvent;
use App\Models\LearningObject;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudentProgressApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_dashboard_uses_only_enrolled_published_learning_data(): void
    {
        [$lecturer, $student, $course, $studentToken] = $this->actors();
        $quizObject = $this->publishedQuiz($course, $lecturer);
        $flashcardObject = $this->publishedFlashcards($course, $lecturer);
        $this->publishedMindmap($course, $lecturer);
        LearningObject::create([
            'course_id' => $course->id,
            'type' => 'slide',
            'title' => 'Lecturer draft',
            'status' => 'draft',
            'created_by' => $lecturer->id,
        ]);

        QuizAttempt::create([
            'quiz_id' => $quizObject->publishedVersion->quiz->id,
            'student_id' => $student->id,
            'attempt_number' => 1,
            'score' => 75,
            'total_correct' => 3,
            'started_at' => now()->subMinutes(20),
            'submitted_at' => now()->subMinutes(15),
            'status' => 'completed',
        ]);
        LearningEvent::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'learning_object_id' => $quizObject->id,
            'event_type' => 'quiz_completed',
            'request_id' => (string) Str::uuid(),
            'metadata' => ['score' => 75],
            'occurred_at' => now()->subMinutes(15),
        ]);
        LearningEvent::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'learning_object_id' => $flashcardObject->id,
            'event_type' => 'learning_object_opened',
            'request_id' => (string) Str::uuid(),
            'metadata' => [],
            'occurred_at' => now()->subMinutes(2),
        ]);
        FlashcardProgress::create([
            'student_id' => $student->id,
            'learning_object_id' => $flashcardObject->id,
            'card_uuid' => 'due-card',
            'content_hash' => hash('sha256', 'due-card'),
            'state' => 'review',
            'due_at' => now()->subMinute(),
            'last_review_at' => now()->subDay(),
        ]);

        $response = $this->withToken($studentToken)->getJson('/api/student/progress')
            ->assertOk()
            ->assertJsonPath('summary.enrolled_courses', 1)
            ->assertJsonPath('summary.published_learning_objects', 3)
            ->assertJsonPath('summary.completed_learning_objects', 1)
            ->assertJsonPath('summary.in_progress_learning_objects', 1)
            ->assertJsonPath('summary.due_flashcards', 1)
            ->assertJsonPath('summary.quiz_attempts', 1)
            ->assertJsonPath('summary.latest_quiz_score', 75)
            ->assertJsonPath('continue_learning.id', $flashcardObject->id)
            ->assertJsonPath('courses.0.summary.completion_rate', 33.3)
            ->assertJsonCount(2, 'recent_activity');

        $courseResponse = $this->withToken($studentToken)
            ->getJson("/api/student/courses/{$course->id}/progress")
            ->assertOk();
        $this->assertCount(3, $courseResponse->json('course.learning_objects'));
    }

    public function test_course_progress_reports_status_scores_and_due_cards(): void
    {
        [$lecturer, $student, $course, $studentToken] = $this->actors();
        $quizObject = $this->publishedQuiz($course, $lecturer);
        $flashcardObject = $this->publishedFlashcards($course, $lecturer);
        $mindmapObject = $this->publishedMindmap($course, $lecturer);
        QuizAttempt::create([
            'quiz_id' => $quizObject->publishedVersion->quiz->id,
            'student_id' => $student->id,
            'attempt_number' => 1,
            'score' => 50,
            'total_correct' => 2,
            'started_at' => now()->subHour(),
            'submitted_at' => now()->subMinutes(50),
            'status' => 'completed',
        ]);
        FlashcardProgress::create([
            'student_id' => $student->id,
            'learning_object_id' => $flashcardObject->id,
            'card_uuid' => 'future-card',
            'content_hash' => hash('sha256', 'future-card'),
            'state' => 'review',
            'due_at' => now()->addDay(),
            'last_review_at' => now(),
        ]);

        $response = $this->withToken($studentToken)
            ->getJson("/api/student/courses/{$course->id}/progress")
            ->assertOk()
            ->assertJsonPath('course.summary.total_learning_objects', 3)
            ->assertJsonPath('course.summary.completed_learning_objects', 1)
            ->assertJsonPath('course.summary.in_progress_learning_objects', 1)
            ->assertJsonPath('course.summary.not_started_learning_objects', 1);

        $objects = collect($response->json('course.learning_objects'))->keyBy('id');
        $this->assertSame('completed', $objects[$quizObject->id]['engagement_status']);
        $this->assertSame(50, $objects[$quizObject->id]['latest_quiz_score']);
        $this->assertFalse($objects[$quizObject->id]['passed_quiz']);
        $this->assertSame('started', $objects[$flashcardObject->id]['engagement_status']);
        $this->assertSame(0, $objects[$flashcardObject->id]['due_cards']);
        $this->assertSame('not_started', $objects[$mindmapObject->id]['engagement_status']);
    }

    public function test_student_progress_rejects_non_enrolled_students_and_non_student_roles(): void
    {
        [$lecturer, , $course] = $this->actors();
        $outsider = User::create([
            'name' => 'Outside Student',
            'email' => 'outside-progress@flts.test',
            'password' => bcrypt('Password123!'),
            'role' => 'student',
        ]);

        $this->withToken($this->token($outsider, 'outside-progress-token'))
            ->getJson("/api/student/courses/{$course->id}/progress")
            ->assertForbidden();
        $this->withToken($this->token($lecturer, 'lecturer-progress-token'))
            ->getJson('/api/student/progress')
            ->assertForbidden();
    }

    private function actors(): array
    {
        $lecturer = User::create([
            'name' => 'Progress Lecturer',
            'email' => 'progress-lecturer@flts.test',
            'password' => bcrypt('Password123!'),
            'role' => 'lecturer',
        ]);
        $student = User::create([
            'name' => 'Progress Student',
            'email' => 'progress-student@flts.test',
            'password' => bcrypt('Password123!'),
            'role' => 'student',
        ]);
        $course = Course::create([
            'name' => 'Student Progress',
            'code' => 'PROGRESS',
            'description' => 'Course progress fixture',
            'lecturer_id' => $lecturer->id,
        ]);
        $course->students()->attach($student->id);

        return [$lecturer, $student, $course, $this->token($student, 'student-progress-token')];
    }

    private function publishedQuiz(Course $course, User $lecturer): LearningObject
    {
        $object = $this->learningObject($course, $lecturer, 'quiz', 'Progress Quiz');
        $version = $object->versions()->create([
            'version_number' => 1,
            'title' => $object->title,
            'content_payload' => ['passing_score' => 60, 'questions' => array_fill(0, 4, ['question_text' => 'Question'])],
            'generation_params' => [],
            'created_by' => $lecturer->id,
        ]);
        Quiz::create([
            'learning_object_id' => $object->id,
            'learning_object_version_id' => $version->id,
            'passing_score' => 60,
            'total_questions' => 4,
        ]);
        $object->update(['published_version_id' => $version->id]);
        return $object->fresh(['publishedVersion.quiz']);
    }

    private function publishedFlashcards(Course $course, User $lecturer): LearningObject
    {
        $object = $this->learningObject($course, $lecturer, 'flashcard', 'Progress Flashcards');
        $version = $object->versions()->create([
            'version_number' => 1,
            'title' => $object->title,
            'content_payload' => ['cards' => array_fill(0, 5, ['front' => 'Front', 'back' => 'Back'])],
            'generation_params' => [],
            'created_by' => $lecturer->id,
        ]);
        $object->update(['published_version_id' => $version->id]);
        return $object->fresh(['publishedVersion']);
    }

    private function publishedMindmap(Course $course, User $lecturer): LearningObject
    {
        $object = $this->learningObject($course, $lecturer, 'mindmap', 'Progress Mindmap');
        $version = $object->versions()->create([
            'version_number' => 1,
            'title' => $object->title,
            'content_payload' => ['root' => ['label' => 'Root', 'children' => [['label' => 'Child', 'children' => []]]]],
            'generation_params' => [],
            'created_by' => $lecturer->id,
        ]);
        $object->update(['published_version_id' => $version->id]);
        return $object->fresh(['publishedVersion']);
    }

    private function learningObject(Course $course, User $lecturer, string $type, string $title): LearningObject
    {
        return LearningObject::create([
            'course_id' => $course->id,
            'type' => $type,
            'title' => $title,
            'description' => "Description for {$title}",
            'status' => 'published',
            'created_by' => $lecturer->id,
            'published_at' => now(),
        ]);
    }

    private function token(User $user, string $token): string
    {
        $user->update(['api_token_hash' => hash('sha256', $token)]);
        return $token;
    }
}
