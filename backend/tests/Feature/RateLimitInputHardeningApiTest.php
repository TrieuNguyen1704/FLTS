<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LearningObject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Session S2: rate limits on auth and AI routes, bounded event metadata, validated search input
 * and a stronger password policy for new passwords.
 */
class RateLimitInputHardeningApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_throttled_per_email_after_five_attempts(): void
    {
        User::create(['name' => 'Lecturer', 'email' => 'throttle@flts.test', 'password' => Hash::make('Password123'), 'role' => 'lecturer']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/auth/login', ['email' => 'throttle@flts.test', 'password' => 'wrong-pass1'])->assertUnprocessable();
        }

        $this->postJson('/api/auth/login', ['email' => 'throttle@flts.test', 'password' => 'Password123'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'RATE_LIMITED')
            ->assertHeader('Retry-After');

        // A different account from the same address still has its own budget.
        User::create(['name' => 'Other', 'email' => 'other@flts.test', 'password' => Hash::make('Password123'), 'role' => 'student']);
        $this->postJson('/api/auth/login', ['email' => 'other@flts.test', 'password' => 'Password123'])->assertOk();
    }

    public function test_password_reset_request_is_throttled_per_email(): void
    {
        Mail::fake();

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->postJson('/api/auth/password-reset/request', ['email' => 'nobody@flts.test'])->assertOk();
        }

        $this->postJson('/api/auth/password-reset/request', ['email' => 'nobody@flts.test'])->assertStatus(429);
    }

    public function test_register_is_throttled_per_address(): void
    {
        Mail::fake();

        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->postJson('/api/auth/register', [])->assertUnprocessable();
        }

        $this->postJson('/api/auth/register', [])->assertStatus(429);
    }

    public function test_generation_routes_share_a_per_lecturer_budget(): void
    {
        [$lecturer, , $course, $object, $lecturerToken] = $this->fixture();
        $routes = [
            "/api/courses/{$course->id}/learning-objects/quizzes",
            "/api/courses/{$course->id}/learning-objects/flashcards",
            "/api/courses/{$course->id}/learning-objects/mindmaps",
            "/api/courses/{$course->id}/learning-objects/slides",
            "/api/courses/{$course->id}/learning-objects/{$object->id}/regenerate",
            "/api/courses/{$course->id}/learning-objects/{$object->id}/generation-runs/retry",
        ];

        // Invalid payloads never reach Gemini, but every call still counts against the budget.
        foreach ($routes as $route) {
            $this->assertNotSame(429, $this->withToken($lecturerToken)->postJson($route, [])->status());
        }

        $this->withToken($lecturerToken)->postJson($routes[0], [])
            ->assertStatus(429)
            ->assertJsonPath('code', 'RATE_LIMITED');

        // The budget is keyed by user, so another lecturer is not blocked.
        $other = User::create(['name' => 'Other lecturer', 'email' => 'other-lecturer@flts.test', 'password' => Hash::make('Password123'), 'role' => 'lecturer']);
        $otherCourse = Course::create(['name' => 'Other', 'code' => 'OTHER', 'lecturer_id' => $other->id]);
        $this->withToken($this->token($other, 'other-lecturer-token'))
            ->postJson("/api/courses/{$otherCourse->id}/learning-objects/quizzes", [])
            ->assertUnprocessable();
    }

    public function test_source_preview_is_throttled_after_twenty_calls(): void
    {
        [, , $course, , $lecturerToken] = $this->fixture();
        $route = "/api/courses/{$course->id}/learning-objects/source-preview";

        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->withToken($lecturerToken)->postJson($route, [])->assertUnprocessable();
        }

        $this->withToken($lecturerToken)->postJson($route, [])->assertStatus(429);
    }

    public function test_event_metadata_is_bounded_by_keys_depth_and_size(): void
    {
        [, , $course, $object, , $studentToken] = $this->fixture();
        $route = "/api/courses/{$course->id}/learning-objects/{$object->id}/events";
        $send = fn (array $metadata) => $this->withToken($studentToken)->postJson($route, [
            'event_type' => 'learning_object_opened', 'request_id' => (string) Str::uuid(), 'metadata' => $metadata,
        ]);

        $send(['surface' => 'student', 'progress' => ['slide' => 3]])->assertCreated();

        $tooManyKeys = [];
        for ($index = 1; $index <= 21; $index++) $tooManyKeys["key{$index}"] = $index;
        $send($tooManyKeys)->assertUnprocessable()->assertJsonValidationErrors(['metadata']);

        $send(['a' => ['b' => ['c' => ['d' => 1]]]])->assertUnprocessable()->assertJsonValidationErrors(['metadata']);

        $send(['note' => str_repeat('x', 2100)])->assertUnprocessable()->assertJsonValidationErrors(['metadata']);

        $this->assertDatabaseCount('learning_events', 1);
    }

    public function test_available_students_search_rejects_oversized_or_non_string_q(): void
    {
        [, , $course, , $lecturerToken] = $this->fixture();
        $route = "/api/courses/{$course->id}/students/available";

        $this->withToken($lecturerToken)->getJson($route.'?q=student')->assertOk();
        $this->withToken($lecturerToken)->getJson($route.'?q='.str_repeat('a', 101))
            ->assertUnprocessable()->assertJsonValidationErrors(['q']);
        $this->withToken($lecturerToken)->getJson($route.'?q[]=a')
            ->assertUnprocessable()->assertJsonValidationErrors(['q']);
    }

    public function test_new_passwords_need_letters_and_numbers(): void
    {
        Mail::fake();
        $base = ['name' => 'New', 'role' => 'student'];

        $this->postJson('/api/auth/register', $base + ['email' => 'digits@flts.test', 'password' => '12345678', 'password_confirmation' => '12345678'])
            ->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->postJson('/api/auth/register', $base + ['email' => 'letters@flts.test', 'password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh'])
            ->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->postJson('/api/auth/register', $base + ['email' => 'strong@flts.test', 'password' => 'Abcdef12', 'password_confirmation' => 'Abcdef12'])
            ->assertCreated();
    }

    public function test_reset_password_rejects_weak_new_password(): void
    {
        $user = User::create(['name' => 'Reset', 'email' => 'weak-reset@flts.test', 'password' => Hash::make('OldPass123'), 'role' => 'student']);

        $this->postJson('/api/auth/password-reset', [
            'email' => $user->email, 'token' => str_repeat('a', 64), 'password' => 'onlyletters', 'password_confirmation' => 'onlyletters',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);
    }

    public function test_existing_accounts_with_old_passwords_still_log_in(): void
    {
        // Demo accounts and older users keep their passwords: the new policy applies only to new passwords.
        User::create(['name' => 'Legacy', 'email' => 'legacy@flts.test', 'password' => Hash::make('password'), 'role' => 'student']);

        $this->postJson('/api/auth/login', ['email' => 'legacy@flts.test', 'password' => 'password'])->assertOk();
    }

    private function fixture(): array
    {
        $lecturer = User::create(['name' => 'Lecturer', 'email' => 'hardening-owner@flts.test', 'password' => Hash::make('Password123'), 'role' => 'lecturer']);
        $student = User::create(['name' => 'Student', 'email' => 'hardening-student@flts.test', 'password' => Hash::make('Password123'), 'role' => 'student']);
        $course = Course::create(['name' => 'Hardening Course', 'code' => 'HARDEN', 'lecturer_id' => $lecturer->id]);
        $course->students()->attach($student->id);
        $object = LearningObject::create([
            'course_id' => $course->id, 'type' => 'mindmap', 'title' => 'Published map', 'description' => '',
            'status' => 'published', 'created_by' => $lecturer->id, 'published_at' => now(),
        ]);

        return [$lecturer, $student, $course, $object, $this->token($lecturer, 'hardening-owner-token'), $this->token($student, 'hardening-student-token')];
    }

    private function token(User $user, string $token): string
    {
        $user->update(['api_token_hash' => hash('sha256', $token)]);
        return $token;
    }
}
