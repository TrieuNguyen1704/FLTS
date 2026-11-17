<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\Course;
use App\Models\FlashcardProgress;
use App\Models\LearningEvent;
use App\Models\LearningObject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Teaching calendar (L1–L3). */
class ClassCalendarApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_lecturer_plans_a_weekly_series_and_sees_which_sessions_lack_material(): void
    {
        [$lecturer, $course, $student] = $this->fixture();
        $section = $course->primarySection();
        $draft = $this->object($course, $lecturer, 'quiz', 'draft');
        $start = CarbonImmutable::today()->addDays(2);

        $this->withToken($this->token($lecturer))->postJson("/api/courses/{$course->id}/sessions", [
            'class_section_id' => $section->id, 'title' => 'Chương 2: Lý thuyết tổ hợp', 'date' => $start->toDateString(),
            'start_time' => '07:00', 'end_time' => '09:00', 'repeat_weekly_until' => $start->addWeeks(2)->toDateString(),
            'location' => 'Phòng 304', 'chapters' => [['document_id' => 17, 'section_id' => 1577, 'title' => 'CHƯƠNG 2']],
            'learning_object_ids' => [$draft->id],
        ])->assertCreated()->assertJsonPath('created', 3);

        $sessions = $this->calendar($lecturer, $start->subDay(), $start->addWeeks(3))->assertOk()->json('sessions');
        $this->assertCount(3, $sessions);
        $this->assertSame(['draft', 'missing', 'missing'], array_column($sessions, 'readiness'));
        $this->assertSame('CHƯƠNG 2', $sessions[0]['chapters'][0]['title']);
        $this->withToken($this->token($lecturer))->getJson('/api/calendar/upcoming')->assertOk()->assertJsonPath('attention_count', 1);

        // Students never see unpublished material, nor sessions of other classes.
        $this->assertSame([], $this->calendar($student, $start->subDay(), $start->addDay())->json('sessions.0.learning_objects'));

        // Moving "this and following" keeps each date and changes the time; ends must stay after starts.
        $second = ClassSession::orderBy('starts_at')->skip(1)->first();
        $this->withToken($this->token($lecturer))->patchJson("/api/courses/{$course->id}/sessions/{$second->id}", ['start_time' => '13:00', 'end_time' => '15:00', 'scope' => 'following'])
            ->assertOk();
        $this->assertSame(['07:00', '13:00', '13:00'], ClassSession::orderBy('starts_at')->get()->map(fn ($session) => $session->starts_at->format('H:i'))->all());
        $this->withToken($this->token($lecturer))->patchJson("/api/courses/{$course->id}/sessions/{$second->id}", ['status' => 'cancelled'])
            ->assertOk();
        $this->assertSame('cancelled', $second->fresh()->status);

        // Material from another class section cannot be attached.
        $otherSection = $course->classSections()->create(['name' => 'Lớp 2', 'code' => 'L02', 'enrollment_code' => 'FLTS-OTHER1']);
        $foreign = LearningObject::create(['course_id' => $course->id, 'class_section_id' => $otherSection->id, 'type' => 'quiz', 'title' => 'Khác', 'status' => 'published', 'created_by' => $lecturer->id]);
        $this->withToken($this->token($lecturer))->postJson("/api/courses/{$course->id}/sessions/{$second->id}/learning-objects/{$foreign->id}")->assertUnprocessable();

        $this->withToken($this->token($lecturer))->deleteJson("/api/courses/{$course->id}/sessions/{$second->id}", ['scope' => 'following'])->assertOk();
        $this->assertSame(1, ClassSession::count());

        $stranger = $this->user('lecturer', 'GV khác');
        $this->withToken($this->token($stranger))->postJson("/api/courses/{$course->id}/sessions", [
            'class_section_id' => $section->id, 'title' => 'X', 'date' => $start->toDateString(), 'start_time' => '07:00', 'end_time' => '09:00',
        ])->assertForbidden();
    }

    public function test_students_see_what_to_prepare_with_done_late_and_due_card_counts(): void
    {
        [$lecturer, $course, $student, $classmate] = $this->fixture();
        $quiz = $this->object($course, $lecturer, 'quiz', 'published');
        $mindmap = $this->object($course, $lecturer, 'mindmap', 'published');
        $startsAt = CarbonImmutable::today()->subDay()->setTime(7, 0);
        $session = ClassSession::create(['class_section_id' => $course->primarySection()->id, 'title' => 'Buổi 1', 'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(2)]);
        $session->learningObjects()->sync([$quiz->id, $mindmap->id]);
        $this->event($student, $quiz, 'quiz_completed', $startsAt->subHour());
        $this->event($student, $mindmap, 'mindmap_completed', $startsAt->addHours(3));  // after the session: late
        $this->event($classmate, $quiz, 'quiz_completed', $startsAt->subHours(2));
        FlashcardProgress::create(['student_id' => $student->id, 'learning_object_id' => $this->object($course, $lecturer, 'flashcard', 'published')->id,
            'card_uuid' => 'c1', 'content_hash' => hash('sha256', 'c1'), 'state' => 'review', 'due_at' => now()->subDays(3)]);

        $calendar = $this->calendar($student, $startsAt->subDay(), CarbonImmutable::today()->addDay())->assertOk();
        $objects = collect($calendar->json('sessions.0.learning_objects'))->keyBy('type');
        $this->assertTrue($objects['quiz']['done']);
        $this->assertFalse($objects['quiz']['late']);
        $this->assertTrue($objects['mindmap']['late']);
        $calendar->assertJsonPath('sessions.0.prepared', true)
            ->assertJsonPath('due_cards.0.date', CarbonImmutable::today()->toDateString())->assertJsonPath('due_cards.0.count', 1);

        // Lecturer: prepared means every published item done before the start (late work does not count).
        $this->calendar($lecturer, $startsAt->subDay(), CarbonImmutable::today()->addDay())
            ->assertJsonPath('sessions.0.readiness', 'ready')->assertJsonPath('sessions.0.student_count', 2)->assertJsonPath('sessions.0.prepared_count', 0);

        $ics = $this->withToken($this->token($student))->get('/api/calendar/export.ics')->assertOk();
        $this->assertStringContainsString('text/calendar', $ics->headers->get('Content-Type'));
        $this->assertStringContainsString('SUMMARY:Buổi 1 · Toán rời rạc', $ics->getContent());
    }

    public function test_the_subscription_feed_updates_without_a_token_and_can_be_replaced_or_revoked(): void
    {
        [$lecturer, $course, $student] = $this->fixture();
        $startsAt = CarbonImmutable::today()->addDays(3)->setTime(7, 0);
        ClassSession::create(['class_section_id' => $course->primarySection()->id, 'title' => 'Buổi 1', 'starts_at' => $startsAt, 'ends_at' => $startsAt->addHours(2)]);

        $path = $this->withToken($this->token($student))->postJson('/api/calendar/feed')->assertOk()->json('path');
        $this->assertMatchesRegularExpression('#^/api/calendar/feed/[a-f0-9]{48}\.ics$#', $path);
        $this->app['auth']->forgetGuards();
        $this->assertStringContainsString('SUMMARY:Buổi 1', $this->withHeaders(['Authorization' => ''])->get($path)->assertOk()->getContent());

        // A change made later by the lecturer shows up in the same feed.
        ClassSession::create(['class_section_id' => $course->primarySection()->id, 'title' => 'Buổi 2', 'starts_at' => $startsAt->addWeek(), 'ends_at' => $startsAt->addWeek()->addHours(2)]);
        $this->assertStringContainsString('SUMMARY:Buổi 2', $this->get($path)->getContent());

        $newPath = $this->withToken($this->token($student))->postJson('/api/calendar/feed')->assertOk()->json('path');
        $this->get($path)->assertNotFound();
        $this->get($newPath)->assertOk();
        $this->withToken($this->token($student))->deleteJson('/api/calendar/feed')->assertOk();
        $this->get($newPath)->assertNotFound();
        $this->get('/api/calendar/feed/not-a-token.ics')->assertNotFound();
    }

    private function calendar(User $user, CarbonImmutable $from, CarbonImmutable $to)
    {
        return $this->withToken($this->token($user))->getJson('/api/calendar?from='.$from->toDateString().'&to='.$to->toDateString());
    }

    private function fixture(): array
    {
        $lecturer = $this->user('lecturer', 'Giảng Viên');
        $course = Course::create(['name' => 'Toán rời rạc', 'code' => 'MTH-254', 'lecturer_id' => $lecturer->id]);
        $student = $this->user('student', 'Khánh Linh');
        $classmate = $this->user('student', 'Yến Nhi');
        $course->students()->attach([$student->id, $classmate->id]);

        return [$lecturer, $course, $student, $classmate];
    }

    private function object(Course $course, User $lecturer, string $type, string $status): LearningObject
    {
        return LearningObject::create(['course_id' => $course->id, 'type' => $type, 'title' => ucfirst($type), 'status' => $status, 'created_by' => $lecturer->id]);
    }

    private function event(User $user, LearningObject $object, string $type, CarbonImmutable $at): void
    {
        LearningEvent::create(['user_id' => $user->id, 'course_id' => $object->course_id, 'learning_object_id' => $object->id,
            'event_type' => $type, 'request_id' => (string) Str::uuid(), 'metadata' => [], 'occurred_at' => $at]);
    }

    private function user(string $role, string $name): User
    {
        return User::create(['name' => $name, 'email' => Str::slug($name).'-'.Str::random(5).'@flts.test', 'password' => bcrypt('Password123!'), 'role' => $role]);
    }

    private function token(User $user): string
    {
        $token = 'token-'.$user->id;
        $user->update(['api_token_hash' => hash('sha256', $token)]);

        return $token;
    }
}
