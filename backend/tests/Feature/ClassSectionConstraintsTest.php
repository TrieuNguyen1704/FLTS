<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LearningObject;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Epic "Lớp học phần" C4: the constraints hold in the database itself, not only in controllers.
 * API-level behaviour of the same rules is covered by ClassSectionApiTest (C1); the backfill of
 * legacy courses by ClassSectionFoundationTest.
 */
class ClassSectionConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_database_rejects_a_second_section_for_the_same_student_and_course(): void
    {
        [$course, $sectionB, $student] = $this->courseWithTwoSections();
        $course->students()->attach($student->id);

        $this->expectException(QueryException::class);
        DB::table('course_enrollments')->insert([
            'course_id' => $course->id, 'class_section_id' => $sectionB->id, 'student_id' => $student->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_database_refuses_to_delete_a_section_that_still_has_students(): void
    {
        [$course, $sectionB, $student] = $this->courseWithTwoSections();
        $course->students()->attach($student->id, ['class_section_id' => $sectionB->id]);

        $this->expectException(QueryException::class);
        DB::table('class_sections')->where('id', $sectionB->id)->delete();
    }

    public function test_the_database_refuses_to_delete_a_section_that_still_has_learning_objects(): void
    {
        [$course, $sectionB] = $this->courseWithTwoSections();
        LearningObject::create([
            'course_id' => $course->id, 'class_section_id' => $sectionB->id, 'type' => 'quiz',
            'title' => 'Q', 'status' => 'draft', 'created_by' => $course->lecturer_id,
        ]);

        $this->expectException(QueryException::class);
        DB::table('class_sections')->where('id', $sectionB->id)->delete();
    }

    public function test_learning_objects_and_enrollments_cannot_exist_without_a_section(): void
    {
        [$course, , $student] = $this->courseWithTwoSections();

        $failures = 0;
        foreach ([
            fn () => DB::table('course_enrollments')->insert(['course_id' => $course->id, 'class_section_id' => null, 'student_id' => $student->id]),
            fn () => DB::table('learning_objects')->insert(['course_id' => $course->id, 'class_section_id' => null, 'type' => 'quiz', 'title' => 'Q', 'status' => 'draft', 'created_by' => $course->lecturer_id]),
        ] as $insert) {
            try {
                $insert();
            } catch (QueryException) {
                $failures++;
            }
        }

        $this->assertSame(2, $failures);
    }

    public function test_a_closed_section_code_refuses_new_students_but_keeps_existing_ones(): void
    {
        [$course, $sectionB, $student] = $this->courseWithTwoSections();
        $course->students()->attach($student->id, ['class_section_id' => $sectionB->id]);
        $sectionB->update(['is_enrollment_open' => false]);
        $late = User::create(['name' => 'Late', 'email' => 'c4-late@flts.test', 'password' => bcrypt('Password123'), 'role' => 'student']);
        $late->update(['api_token_hash' => hash('sha256', 'c4-late-token')]);

        $this->withToken('c4-late-token')->postJson('/api/courses/join', ['code' => $sectionB->enrollment_code])
            ->assertUnprocessable()->assertJsonPath('message', 'Lớp học phần này hiện đã đóng nhận sinh viên mới.');
        $this->assertSame($sectionB->id, $course->sectionOf($student)?->id);
    }

    public function test_deleting_a_course_removes_its_sections(): void
    {
        [$course, $sectionB, $student] = $this->courseWithTwoSections();
        $course->students()->attach($student->id, ['class_section_id' => $sectionB->id]);

        DB::table('course_enrollments')->where('course_id', $course->id)->delete();
        $course->delete();

        $this->assertSame(0, DB::table('class_sections')->where('course_id', $course->id)->count());
    }

    /**
     * Regression for the C4 finding (SESSION_HANDOVER Phiên 17-18): deleting a course through the API while
     * it still has enrolled students and learning objects. On MySQL the restrict foreign keys from those rows
     * to class sections used to block the course cascade (ERROR 1451); run with phpunit.mysql.xml to cover it.
     */
    public function test_deleting_a_course_with_students_and_learning_objects_through_the_api(): void
    {
        [$course, $sectionB, $student] = $this->courseWithTwoSections();
        $course->students()->attach($student->id, ['class_section_id' => $sectionB->id]);
        LearningObject::create([
            'course_id' => $course->id, 'class_section_id' => $sectionB->id, 'type' => 'quiz',
            'title' => 'Q', 'status' => 'draft', 'created_by' => $course->lecturer_id,
        ]);
        $course->lecturer->update(['api_token_hash' => hash('sha256', 'c4-delete-token')]);

        $this->withToken('c4-delete-token')->deleteJson("/api/courses/{$course->id}", ['confirmation' => $course->code])->assertOk();
        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
        $this->assertSame(0, DB::table('class_sections')->where('course_id', $course->id)->count());
    }

    private function courseWithTwoSections(): array
    {
        $lecturer = User::create(['name' => 'L', 'email' => 'c4-constraints@flts.test', 'password' => bcrypt('Password123'), 'role' => 'lecturer']);
        $student = User::create(['name' => 'S', 'email' => 'c4-constraints-s@flts.test', 'password' => bcrypt('Password123'), 'role' => 'student']);
        $course = Course::create(['name' => 'Constraints', 'code' => 'CON', 'lecturer_id' => $lecturer->id]);
        $sectionB = $course->classSections()->create(['name' => 'Lớp B', 'code' => 'B']);

        return [$course, $sectionB, $student];
    }
}
