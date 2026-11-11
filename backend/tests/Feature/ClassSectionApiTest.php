<?php

namespace Tests\Feature;

use App\Models\ClassSection;
use App\Models\Course;
use App\Models\LearningObject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Epic "Lớp học phần" C1, API: section management, section enrollment codes and the
 * one-section-per-course rule.
 */
class ClassSectionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_creates_lists_renames_and_deletes_sections(): void
    {
        [, $course, $token] = $this->ownerCourse();
        $base = "/api/courses/{$course->id}/class-sections";

        $created = $this->withToken($token)->postJson($base, ['name' => 'SE-K27 Sáng thứ 2', 'code' => 'SE01'])
            ->assertCreated()
            ->assertJsonPath('class_section.name', 'SE-K27 Sáng thứ 2')
            ->assertJsonPath('class_section.is_enrollment_open', true)
            ->json('class_section');
        $this->assertMatchesRegularExpression('/^FLTS-[A-Z0-9]{6}$/', $created['enrollment_code']);

        $this->withToken($token)->getJson($base)->assertOk()
            ->assertJsonCount(2, 'class_sections')
            ->assertJsonPath('class_sections.0.name', 'Lớp 1')
            ->assertJsonPath('class_sections.1.students_count', 0);

        // Lecturers name sections freely, but names and codes stay unique inside one course.
        $this->withToken($token)->postJson($base, ['name' => 'SE-K27 Sáng thứ 2', 'code' => 'SE02'])
            ->assertUnprocessable()->assertJsonPath('errors.name.0', 'Khóa học đã có lớp mang tên này.');
        $this->withToken($token)->postJson($base, ['name' => 'Khác', 'code' => 'se 01!'])
            ->assertUnprocessable()->assertJsonValidationErrors(['code']);

        $this->withToken($token)->patchJson("{$base}/{$created['id']}", ['name' => 'Nhóm 3'])
            ->assertOk()->assertJsonPath('class_section.name', 'Nhóm 3')->assertJsonPath('class_section.code', 'SE01');
        // Renaming a section to its own current name is not a duplicate.
        $this->withToken($token)->patchJson("{$base}/{$created['id']}", ['name' => 'Nhóm 3', 'code' => 'SE01'])->assertOk();

        $this->withToken($token)->deleteJson("{$base}/{$created['id']}")->assertOk();
        $this->assertDatabaseMissing('class_sections', ['id' => $created['id']]);
    }

    public function test_sections_with_students_or_learning_objects_and_the_last_section_cannot_be_deleted(): void
    {
        [$lecturer, $course, $token] = $this->ownerCourse();
        $base = "/api/courses/{$course->id}/class-sections";
        $primary = $course->primarySection();
        $second = $course->classSections()->create(['name' => 'Lớp 2', 'code' => 'L02']);

        $student = $this->student('busy@flts.test');
        $this->withToken($token)->postJson("{$base}/{$second->id}/students", ['student_id' => $student->id])->assertCreated();
        $this->withToken($token)->deleteJson("{$base}/{$second->id}")
            ->assertUnprocessable()->assertJsonPath('message', 'Không thể xóa lớp còn sinh viên. Hãy bớt sinh viên khỏi lớp trước.');

        $this->withToken($token)->deleteJson("{$base}/{$second->id}/students/{$student->id}")->assertOk();
        LearningObject::create(['course_id' => $course->id, 'class_section_id' => $second->id, 'type' => 'quiz', 'title' => 'Q', 'status' => 'draft', 'created_by' => $lecturer->id]);
        $this->withToken($token)->deleteJson("{$base}/{$second->id}")
            ->assertUnprocessable()->assertJsonPath('message', 'Không thể xóa lớp còn học liệu.');

        LearningObject::query()->delete();
        $this->withToken($token)->deleteJson("{$base}/{$primary->id}")->assertOk();
        // The legacy course code now mirrors the section that became primary.
        $this->assertSame($second->enrollment_code, $course->fresh()->enrollment_code);
        $this->withToken($token)->deleteJson("{$base}/{$second->id}")
            ->assertUnprocessable()->assertJsonPath('message', 'Khóa học phải có ít nhất một lớp học phần.');
    }

    public function test_join_code_places_the_student_in_that_section_and_old_course_code_still_works(): void
    {
        [, $course, $token] = $this->ownerCourse();
        $second = $course->classSections()->create(['name' => 'Lớp 2', 'code' => 'L02']);
        $first = $this->student('first@flts.test');
        $other = $this->student('other@flts.test');

        // The code handed out before the epic is the default section code.
        $this->withToken($this->tokenFor($first, 'first-token'))->postJson('/api/courses/join', ['code' => $course->enrollment_code])
            ->assertOk()->assertJsonPath('class_section.name', 'Lớp 1')
            ->assertJsonMissingPath('course.enrollment_code')
            ->assertJsonMissingPath('class_section.enrollment_code');
        $this->withToken($this->tokenFor($other, 'other-token'))->postJson('/api/courses/join', ['code' => $second->enrollment_code])
            ->assertOk()->assertJsonPath('class_section.id', $second->id);

        $this->assertSame($second->id, $course->sectionOf($other)?->id);
        $this->withToken($token)->getJson("/api/courses/{$course->id}/class-sections/{$second->id}/students")
            ->assertOk()->assertJsonCount(1, 'students')->assertJsonPath('students.0.email', 'other@flts.test');

        // Students see their own section and never another section's code.
        $this->withToken('other-token')->getJson("/api/courses/{$course->id}")
            ->assertOk()->assertJsonPath('course.class_section.name', 'Lớp 2')
            ->assertJsonMissingPath('course.enrollment_code')
            ->assertJsonMissingPath('course.class_sections');
        $this->withToken('other-token')->getJson('/api/courses')
            ->assertOk()->assertJsonPath('courses.0.class_section.id', $second->id);
    }

    public function test_a_student_cannot_belong_to_two_sections_of_the_same_course(): void
    {
        [, $course, $token] = $this->ownerCourse();
        $second = $course->classSections()->create(['name' => 'Lớp 2', 'code' => 'L02']);
        $student = $this->student('one-section@flts.test');
        $studentToken = $this->tokenFor($student, 'one-section-token');

        $this->withToken($studentToken)->postJson('/api/courses/join', ['code' => $course->enrollment_code])->assertOk();
        $this->withToken($studentToken)->postJson('/api/courses/join', ['code' => $second->enrollment_code])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Bạn đã thuộc lớp Lớp 1 của khóa học này nên không thể tham gia thêm lớp khác.');

        $this->withToken($token)->postJson("/api/courses/{$course->id}/class-sections/{$second->id}/students", ['student_id' => $student->id])
            ->assertUnprocessable()->assertJsonPath('message', 'Sinh viên đã thuộc lớp Lớp 1 của khóa học này.');
        // Adding again to the same section is idempotent.
        $this->withToken($token)->postJson("/api/courses/{$course->id}/class-sections/{$course->primarySection()->id}/students", ['student_id' => $student->id])
            ->assertOk();
        $this->assertSame(1, $course->students()->count());
    }

    public function test_section_codes_can_be_regenerated_and_closed(): void
    {
        [, $course, $token] = $this->ownerCourse();
        $second = $course->classSections()->create(['name' => 'Lớp 2', 'code' => 'L02']);
        $oldCode = $second->enrollment_code;
        $base = "/api/courses/{$course->id}/class-sections/{$second->id}";

        $newCode = $this->withToken($token)->postJson("{$base}/enrollment-code/regenerate")->assertOk()->json('enrollment_code');
        $this->assertNotSame($oldCode, $newCode);
        // Regenerating a non-primary section leaves the legacy course code alone.
        $this->assertSame($course->primarySection()->enrollment_code, $course->fresh()->enrollment_code);

        $this->withToken($token)->patchJson("{$base}/enrollment-code/toggle")->assertOk()->assertJsonPath('is_enrollment_open', false);

        $student = $this->student('late@flts.test');
        $studentToken = $this->tokenFor($student, 'late-token');
        $this->withToken($studentToken)->postJson('/api/courses/join', ['code' => $oldCode])->assertNotFound();
        $this->withToken($studentToken)->postJson('/api/courses/join', ['code' => $newCode])
            ->assertUnprocessable()->assertJsonPath('message', 'Lớp học phần này hiện đã đóng nhận sinh viên mới.');
    }

    public function test_legacy_course_endpoints_act_on_the_primary_section(): void
    {
        [, $course, $token] = $this->ownerCourse();
        $primary = $course->primarySection();

        $code = $this->withToken($token)->postJson("/api/courses/{$course->id}/enrollment-code/regenerate")
            ->assertOk()->assertJsonPath('class_section.id', $primary->id)->json('enrollment_code');
        $this->assertSame($code, $primary->fresh()->enrollment_code);
        $this->assertSame($code, $course->fresh()->enrollment_code);

        $this->withToken($token)->patchJson("/api/courses/{$course->id}/enrollment-code/toggle")->assertOk();
        $this->assertFalse($primary->fresh()->is_enrollment_open);
        $this->assertFalse($course->fresh()->is_enrollment_open);

        $student = $this->student('legacy-enroll@flts.test');
        $this->withToken($token)->postJson("/api/courses/{$course->id}/enrollments", ['student_id' => $student->id])
            ->assertOk()->assertJsonPath('class_section.id', $primary->id);
        $this->withToken($token)->getJson("/api/courses/{$course->id}/students")
            ->assertOk()->assertJsonPath('students.0.class_section.name', 'Lớp 1');
        $this->withToken($token)->getJson("/api/courses/{$course->id}")
            ->assertOk()->assertJsonCount(1, 'course.class_sections')->assertJsonPath('course.class_sections.0.students_count', 1);
    }

    public function test_only_the_course_owner_manages_sections(): void
    {
        [, $course] = $this->ownerCourse();
        $section = $course->primarySection();
        $other = User::create(['name' => 'Other', 'email' => 'other-owner@flts.test', 'password' => Hash::make('Password123'), 'role' => 'lecturer']);
        $otherToken = $this->tokenFor($other, 'other-owner-token');
        $student = $this->student('nosy@flts.test');
        $studentToken = $this->tokenFor($student, 'nosy-token');
        $base = "/api/courses/{$course->id}/class-sections";

        $this->withToken($otherToken)->getJson($base)->assertForbidden();
        $this->withToken($otherToken)->postJson($base, ['name' => 'X', 'code' => 'X1'])->assertForbidden();
        $this->withToken($otherToken)->patchJson("{$base}/{$section->id}", ['name' => 'X'])->assertForbidden();
        $this->withToken($otherToken)->deleteJson("{$base}/{$section->id}")->assertForbidden();
        $this->withToken($otherToken)->postJson("{$base}/{$section->id}/enrollment-code/regenerate")->assertForbidden();
        $this->withToken($otherToken)->postJson("{$base}/{$section->id}/students", ['student_id' => $student->id])->assertForbidden();
        $this->withToken($studentToken)->getJson($base)->assertForbidden();

        // A section id from another course is not reachable through this course.
        $foreign = Course::create(['name' => 'Foreign', 'code' => 'FOR', 'lecturer_id' => $other->id])->primarySection();
        $this->withToken($this->tokenFor($course->lecturer, 'owner-token-2'))->patchJson("{$base}/{$foreign->id}", ['name' => 'Hijack'])->assertNotFound();
        $this->assertSame(ClassSection::DEFAULT_NAME, $foreign->fresh()->name);
    }

    private function ownerCourse(): array
    {
        $lecturer = User::create(['name' => 'Owner', 'email' => 'owner@flts.test', 'password' => Hash::make('Password123'), 'role' => 'lecturer']);
        $course = Course::create(['name' => 'Toán rời rạc', 'code' => 'MTH', 'lecturer_id' => $lecturer->id]);

        return [$lecturer, $course, $this->tokenFor($lecturer, 'owner-token')];
    }

    private function student(string $email): User
    {
        return User::create(['name' => 'Student '.$email, 'email' => $email, 'password' => Hash::make('Password123'), 'role' => 'student']);
    }

    private function tokenFor(User $user, string $token): string
    {
        $user->update(['api_token_hash' => hash('sha256', $token)]);

        return $token;
    }
}
