<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LearningEvent;
use App\Models\LearningObject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** R1 profile and avatar, R2 activity page, R3 class leaderboard. */
class ProfileActivityRankingApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_keeps_https_links_and_avatar_is_resized_and_served(): void
    {
        Storage::fake('local');
        $student = $this->user('student', 'Sinh Viên A');
        $token = $this->token($student);

        $this->withToken($token)->patchJson('/api/auth/me', ['name' => 'Sinh Viên A', 'links' => [['label' => 'Web', 'url' => 'http://example.com']]])
            ->assertUnprocessable()->assertJsonValidationErrors('links.0.url');
        $this->withToken($token)->patchJson('/api/auth/me', [
            'name' => 'Sinh Viên A', 'bio' => '  Thích toán rời rạc.  ',
            'links' => [['label' => 'GitHub', 'url' => 'https://github.com/example']],
        ])->assertOk()->assertJsonPath('user.profile.bio', 'Thích toán rời rạc.')->assertJsonPath('user.profile.links.0.label', 'GitHub');
        // Toggling anonymity alone keeps the rest of the profile.
        $this->withToken($token)->patchJson('/api/auth/me', ['name' => 'Sinh Viên A', 'ranking_anonymous' => true])
            ->assertOk()->assertJsonPath('user.profile.bio', 'Thích toán rời rạc.')->assertJsonPath('user.profile.ranking_anonymous', true);

        $image = imagecreatetruecolor(400, 300);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        $this->withToken($token)->post('/api/auth/avatar', ['avatar' => UploadedFile::fake()->createWithContent('a.png', 'not an image')], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $url = $this->withToken($token)->post('/api/auth/avatar', ['avatar' => UploadedFile::fake()->createWithContent('a.png', $png)], ['Accept' => 'application/json'])
            ->assertOk()->json('user.avatar_url');
        $this->assertMatchesRegularExpression('#^/api/avatars/[a-f0-9]{32}\.webp$#', $url);
        $stored = imagecreatefromstring(Storage::disk('local')->get('avatars/'.basename($url)));
        $this->assertSame([256, 256], [imagesx($stored), imagesy($stored)]);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get('/api/avatars/..%2F..%2F.env')->assertNotFound();

        $this->withToken($token)->deleteJson('/api/auth/avatar')->assertOk()->assertJsonPath('user.avatar_url', null);
        Storage::disk('local')->assertMissing('avatars/'.basename($url));
    }

    public function test_points_follow_the_daily_rules_and_the_streak_multiplier(): void
    {
        [$lecturer, $course, $students, $quiz, $mindmap] = $this->classFixture();
        [$alice, $bob] = $students;
        // Alice: active yesterday and today (streak 2, multiplier 1.1).
        $this->event($alice, $mindmap, 'learning_object_opened', [], now()->subDay());
        foreach ([80, 60, 100] as $score) {
            $this->event($alice, $quiz, 'quiz_completed', ['score' => $score]);  // the third attempt does not count
        }
        $this->event($alice, $mindmap, 'mindmap_completed');
        $this->event($alice, $mindmap, 'mindmap_completed');  // once per object per day
        // Bob: one quiz today, no streak.
        $this->event($bob, $quiz, 'quiz_completed', ['score' => 50]);

        $activity = $this->withToken($this->token($alice))->getJson('/api/me/activity')->assertOk();
        $activity->assertJsonPath('streak', 2)->assertJsonPath('today.raw_points', 16)
            ->assertJsonPath('today.multiplier', 1.1)->assertJsonPath('today.points', 17.6);
        $this->assertCount(2, $activity->json('heatmap'));

        $ranking = $this->withToken($this->token($bob))->getJson("/api/courses/{$course->id}/ranking?period=week")->assertOk();
        $ranking->assertJsonPath('rows.0.name', 'Alice')->assertJsonPath('rows.0.points', 17.6)
            ->assertJsonPath('rows.1.name', 'Bob')->assertJsonPath('rows.1.points', 5)
            ->assertJsonPath('me.rank', 2)->assertJsonPath('student_count', 3);
    }

    public function test_anonymous_classmates_are_hidden_from_students_but_not_from_the_lecturer(): void
    {
        [$lecturer, $course, $students, $quiz] = $this->classFixture();
        [$alice, $bob] = $students;
        $alice->update(['profile' => ['ranking_anonymous' => true]]);
        $this->event($alice, $quiz, 'quiz_completed', ['score' => 90]);

        $this->withToken($this->token($bob))->getJson("/api/courses/{$course->id}/ranking")->assertOk()
            ->assertJsonPath('rows.0.name', 'Ẩn danh')->assertJsonPath('rows.0.user_id', null)->assertJsonPath('rows.0.points', 9);
        $this->withToken($this->token($alice))->getJson("/api/courses/{$course->id}/ranking")->assertOk()
            ->assertJsonPath('rows.0.name', 'Alice')->assertJsonPath('rows.0.is_me', true);
        $this->withToken($this->token($lecturer))->getJson("/api/courses/{$course->id}/ranking")->assertOk()
            ->assertJsonPath('rows.0.name', 'Alice')->assertJsonPath('viewer_is_lecturer', true);

        // The lecturer turns the leaderboard off: students get no rows, the lecturer still sees it.
        $section = $course->primarySection();
        $this->withToken($this->token($lecturer))->patchJson("/api/courses/{$course->id}/class-sections/{$section->id}", ['ranking_enabled' => false])
            ->assertOk()->assertJsonPath('class_section.ranking_enabled', false);
        $this->withToken($this->token($bob))->getJson("/api/courses/{$course->id}/ranking")->assertOk()
            ->assertJsonPath('enabled', false)->assertJsonPath('rows', []);
        $this->withToken($this->token($lecturer))->getJson("/api/courses/{$course->id}/ranking")->assertOk()
            ->assertJsonCount(3, 'rows');

        $outsider = $this->user('student', 'Outsider');
        $this->withToken($this->token($outsider))->getJson("/api/courses/{$course->id}/ranking")->assertForbidden();
        $this->withToken($this->token($bob))->getJson('/api/ranking/courses')->assertOk()->assertJsonPath('courses.0.id', $course->id);
    }

    public function test_profiles_are_visible_to_classmates_and_teachers_only(): void
    {
        Storage::fake('local');
        [$lecturer, $course, $students, $quiz] = $this->classFixture();
        [$alice, $bob] = $students;
        $alice->update(['profile' => ['bio' => 'Lớp trưởng', 'links' => [['label' => 'GitHub', 'url' => 'https://github.com/alice']]]]);
        $this->event($alice, $quiz, 'quiz_completed', ['score' => 70]);

        $this->withToken($this->token($bob))->getJson("/api/users/{$alice->id}/profile")->assertOk()
            ->assertJsonPath('profile.bio', 'Lớp trưởng')->assertJsonPath('profile.class.rank', 1)
            ->assertJsonPath('profile.class.month_points', 7)->assertJsonPath('profile.activity.streak', 1)
            ->assertJsonMissingPath('profile.email');
        $this->withToken($this->token($bob))->getJson("/api/users/{$lecturer->id}/profile")->assertOk()
            ->assertJsonPath('profile.courses.0.name', 'Toán rời rạc');

        // Another course: not a classmate.
        $stranger = $this->user('student', 'Người Lạ');
        $otherLecturer = $this->user('lecturer', 'GV Khác');
        Course::create(['name' => 'Kinh tế', 'code' => 'KT', 'lecturer_id' => $otherLecturer->id])->students()->attach($stranger->id);
        $this->withToken($this->token($stranger))->getJson("/api/users/{$alice->id}/profile")->assertForbidden();
        $this->withToken($this->token($otherLecturer))->getJson("/api/users/{$alice->id}/profile")->assertForbidden();

        // Hidden profile: classmates are refused, the lecturer still sees it.
        $this->withToken($this->token($alice))->patchJson('/api/auth/me', ['name' => 'Alice', 'profile_visible' => false])->assertOk();
        $this->withToken($this->token($bob))->getJson("/api/users/{$alice->id}/profile")->assertForbidden();
        $this->withToken($this->token($lecturer))->getJson("/api/users/{$alice->id}/profile")->assertOk()->assertJsonPath('profile.name', 'Alice');

        $image = imagecreatetruecolor(1600, 900);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        $cover = $this->withToken($this->token($alice))->post('/api/auth/cover', ['cover' => UploadedFile::fake()->createWithContent('c.jpg', $jpeg)], ['Accept' => 'application/json'])
            ->assertOk()->json('user.cover_url');
        $stored = imagecreatefromstring(Storage::disk('local')->get('avatars/'.basename($cover)));
        $this->assertSame([1200, 300], [imagesx($stored), imagesy($stored)]);
    }

    public function test_contact_details_and_class_members_follow_each_owner_choice(): void
    {
        [$lecturer, $course, $students] = $this->classFixture();
        [$alice, $bob, $chi] = $students;
        $lecturer->update(['profile' => ['phone' => '0905 123 456', 'office_hours' => 'Thứ 4, 14:00–16:00, phòng 302']]);
        $this->withToken($this->token($alice))->patchJson('/api/auth/me', ['name' => 'Alice', 'phone' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->withToken($this->token($alice))->patchJson('/api/auth/me', ['name' => 'Alice', 'phone' => '+84 912 345 678', 'show_email' => true])->assertOk();
        $chi->update(['profile' => ['profile_visible' => false]]);

        $members = $this->withToken($this->token($bob))->getJson("/api/courses/{$course->id}/members")->assertOk();
        // Lecturers show their e-mail by default; office hours and phone appear when filled in.
        $members->assertJsonPath('lecturer.contact.email', $lecturer->email)->assertJsonPath('lecturer.contact.office_hours', 'Thứ 4, 14:00–16:00, phòng 302');
        $rows = collect($members->json('members'))->keyBy('name');
        $this->assertSame(['email' => $alice->email, 'phone' => '+84 912 345 678', 'office_hours' => null], $rows['Alice']['contact']);
        // Students hide their e-mail unless they turn it on.
        $this->assertNull($rows['Bob']['contact']['email']);
        $this->assertFalse($rows['Chi']['profile_visible']);
        $this->assertNull($rows['Chi']['contact']);

        $this->withToken($this->token($bob))->getJson("/api/users/{$lecturer->id}/profile")->assertOk()->assertJsonPath('profile.contact.phone', '0905 123 456');
        $this->withToken($this->token($lecturer))->getJson("/api/courses/{$course->id}/members")->assertForbidden();
    }

    private function classFixture(): array
    {
        $lecturer = $this->user('lecturer', 'Giảng Viên');
        $course = Course::create(['name' => 'Toán rời rạc', 'code' => 'TRR', 'lecturer_id' => $lecturer->id]);
        $students = collect(['Alice', 'Bob', 'Chi'])->map(fn ($name) => $this->user('student', $name))->all();
        foreach ($students as $student) {
            $course->students()->attach($student->id);
        }
        $object = fn (string $type) => LearningObject::create(['course_id' => $course->id, 'type' => $type, 'title' => $type, 'status' => 'published', 'created_by' => $lecturer->id]);

        return [$lecturer, $course, $students, $object('quiz'), $object('mindmap')];
    }

    private function event(User $user, LearningObject $object, string $type, array $metadata = [], $at = null): void
    {
        static $offset = 0;
        LearningEvent::create([
            'user_id' => $user->id, 'course_id' => $object->course_id, 'learning_object_id' => $object->id,
            'event_type' => $type, 'request_id' => (string) Str::uuid(), 'metadata' => $metadata,
            // Distinct minutes keep the attempt order; all fall on the same day.
            'occurred_at' => ($at ?? now()->startOfDay()->addHours(9))->copy()->addMinutes(++$offset),
        ]);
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
