<?php

namespace Tests\Feature;

use App\Jobs\GenerateFlashcardLearningObject;
use App\Models\Course;
use App\Models\LearningEvent;
use App\Models\LearningObject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\FakesTopicGuard;
use Tests\TestCase;

class LearningObjectVersionAnalyticsApiTest extends TestCase
{
    use RefreshDatabase;
    use FakesTopicGuard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSupportedTopic();
    }

    public function test_regeneration_is_queued_without_replacing_published_version(): void
    {
        [$lecturer, , $course, $object, $lecturerToken] = $this->fixture();
        Queue::fake();

        $this->withToken($lecturerToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/regenerate", [
            'request_id' => (string) Str::uuid(),
            'topic' => 'Updated vector spaces',
            'difficulty' => 'hard',
        ])->assertAccepted()->assertJsonPath('learning_object.published_version', 1);

        $this->assertSame(1, $object->fresh()->publishedVersion->version_number);
        $this->assertDatabaseHas('learning_object_generation_runs', [
            'learning_object_id' => $object->id,
            'attempt_number' => 1,
            'status' => 'queued',
        ]);
        Queue::assertPushed(GenerateFlashcardLearningObject::class);
        $this->assertSame($lecturer->id, $course->lecturer_id);
    }

    public function test_restore_creates_new_draft_and_publish_switches_students_atomically(): void
    {
        [, , $course, $object, $lecturerToken, $studentToken] = $this->fixture();
        $first = $object->publishedVersion;

        $this->withToken($lecturerToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/versions/{$first->id}/restore")
            ->assertCreated()->assertJsonPath('learning_object.current_version', 2)
            ->assertJsonPath('learning_object.has_unpublished_changes', true);

        $this->assertSame($first->id, $object->fresh()->published_version_id);
        $this->withToken($studentToken)->getJson("/api/courses/{$course->id}/learning-objects/{$object->id}")
            ->assertOk()->assertJsonPath('learning_object.current_version', 1);

        $this->withToken($lecturerToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/publish")
            ->assertOk()->assertJsonPath('learning_object.published_version', 2)
            ->assertJsonPath('learning_object.has_unpublished_changes', false);
        $this->withToken($studentToken)->getJson("/api/courses/{$course->id}/learning-objects/{$object->id}")
            ->assertOk()->assertJsonPath('learning_object.current_version', 2);
    }

    public function test_student_events_are_idempotent_and_visible_only_to_course_owner_analytics(): void
    {
        [$lecturer, $student, $course, $object, $lecturerToken, $studentToken] = $this->fixture();
        $requestId = (string) Str::uuid();
        $payload = ['event_type' => 'learning_object_opened', 'request_id' => $requestId, 'metadata' => ['surface' => 'student']];

        $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/events", $payload)->assertCreated();
        $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/events", $payload)->assertOk();
        $this->assertDatabaseCount('learning_events', 1);
        $this->withToken($lecturerToken)->getJson("/api/courses/{$course->id}/learning-analytics")
            ->assertOk()->assertJsonPath('summary.active_students', 1)
            ->assertJsonPath('summary.content_opens', 1)
            ->assertJsonPath('summary.completions', 0)
            ->assertJsonPath('learning_objects.0.unique_students', 1);

        $other = User::create(['name' => 'Other', 'email' => 'other-analytics@flts.test', 'password' => bcrypt('Password123!'), 'role' => 'lecturer']);
        $this->withToken($this->token($other, 'other-analytics-token'))->getJson("/api/courses/{$course->id}/learning-analytics")->assertForbidden();
        $this->assertSame($student->id, $course->students()->first()->id);
        $this->assertSame($lecturer->id, $course->lecturer_id);
    }

    public function test_lecturer_can_drill_down_analytics_by_student_object_and_activity(): void
    {
        [, $student, $course, $object, $lecturerToken] = $this->fixture();
        $inactive = User::create(['name' => 'Inactive Student', 'email' => 'inactive-analytics@flts.test', 'password' => bcrypt('Password123!'), 'role' => 'student']);
        $course->students()->attach($inactive->id);
        LearningEvent::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'learning_object_id' => $object->id,
            'event_type' => 'learning_object_opened',
            'request_id' => (string) Str::uuid(),
            'metadata' => ['surface' => 'student'],
            'occurred_at' => now()->subMinutes(5),
        ]);
        LearningEvent::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'learning_object_id' => $object->id,
            'event_type' => 'flashcard_session_completed',
            'request_id' => (string) Str::uuid(),
            'metadata' => ['mode' => 'review'],
            'occurred_at' => now(),
        ]);

        $this->withToken($lecturerToken)->getJson("/api/courses/{$course->id}/learning-analytics/students")
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $student->id)
            ->assertJsonPath('data.0.completed_learning_objects', 1)
            ->assertJsonPath('data.1.id', $inactive->id)
            ->assertJsonPath('data.1.last_activity_at', null);

        $this->withToken($lecturerToken)->getJson("/api/courses/{$course->id}/learning-analytics/students/{$student->id}")
            ->assertOk()
            ->assertJsonPath('student.email', $student->email)
            ->assertJsonPath('learning_objects.0.engagement_status', 'completed');

        $this->withToken($lecturerToken)->getJson("/api/courses/{$course->id}/learning-analytics/learning-objects/{$object->id}")
            ->assertOk()
            ->assertJsonPath('summary.opened_students', 1)
            ->assertJsonPath('summary.completed_students', 1)
            ->assertJsonPath('students.0.engagement_status', 'completed')
            ->assertJsonPath('students.1.engagement_status', 'not_started');

        $this->withToken($lecturerToken)->getJson("/api/courses/{$course->id}/learning-analytics/activity")
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.event_type', 'flashcard_session_completed')
            ->assertJsonPath('data.0.student.name', $student->name)
            ->assertJsonPath('data.0.learning_object.title', $object->title);
    }

    private function fixture(): array
    {
        $lecturer = User::create(['name' => 'Lecturer', 'email' => 'version-owner@flts.test', 'password' => bcrypt('Password123!'), 'role' => 'lecturer']);
        $student = User::create(['name' => 'Student', 'email' => 'version-student@flts.test', 'password' => bcrypt('Password123!'), 'role' => 'student']);
        $course = Course::create(['name' => 'Version Course', 'code' => 'VERSION', 'lecturer_id' => $lecturer->id]);
        $course->students()->attach($student->id);
        $object = LearningObject::create(['course_id' => $course->id, 'type' => 'flashcard', 'title' => 'Published cards', 'description' => 'Original', 'status' => 'published', 'created_by' => $lecturer->id, 'published_at' => now()]);
        $cards = collect(range(1, 3))->map(fn ($index) => [
            'id' => $index, 'card_uuid' => "version-card-{$index}", 'front' => "Front {$index}", 'back' => "Back {$index}",
            'hint' => '', 'citations' => [['vector_id' => "vector-{$index}", 'source_locator' => "Page {$index}"]],
        ])->all();
        $version = $object->versions()->create([
            'version_number' => 1, 'title' => $object->title, 'description' => $object->description,
            'content_payload' => ['cards' => $cards],
            'generation_params' => ['topic' => 'Vector spaces', 'difficulty' => 'medium', 'card_count' => 5, 'document_ids' => [], 'top_k' => 10, 'max_pages' => 5],
            'change_type' => 'generated', 'created_by' => $lecturer->id,
        ]);
        $object->update(['published_version_id' => $version->id]);
        return [$lecturer, $student, $course, $object->fresh(), $this->token($lecturer, 'version-owner-token'), $this->token($student, 'version-student-token')];
    }

    private function token(User $user, string $token): string
    {
        $user->update(['api_token_hash' => hash('sha256', $token)]);
        return $token;
    }
}
