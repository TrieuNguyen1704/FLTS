<?php

namespace Tests\Feature;

use App\Models\ClassSection;
use App\Models\Course;
use App\Models\LearningEvent;
use App\Models\LearningObject;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Epic "Lớp học phần" C1, data layer: migration backfill, default section and model hooks.
 */
class ClassSectionFoundationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_11_11_000033_create_class_sections.php';

    public function test_backfill_moves_existing_courses_into_a_default_section_without_losing_data(): void
    {
        $migration = require base_path(self::MIGRATION);
        // Later migrations reference class_sections; MySQL refuses to drop a table another table still points to.
        $later = array_map(fn (string $file) => require base_path('database/migrations/'.$file), [
            '2026_11_17_000035_create_class_sessions.php',
            '2026_11_17_000034_add_profiles_and_class_ranking.php',
        ]);
        foreach ($later as $step) {
            $step->down();
        }
        $migration->down();
        $this->assertFalse(Schema::hasTable('class_sections'));

        // Legacy rows written exactly as before the epic: no section anywhere.
        $now = now();
        $lecturer = DB::table('users')->insertGetId(['name' => 'L', 'email' => 'legacy-l@flts.test', 'password' => Hash::make('Password123'), 'role' => 'lecturer', 'created_at' => $now, 'updated_at' => $now]);
        $student = DB::table('users')->insertGetId(['name' => 'S', 'email' => 'legacy-s@flts.test', 'password' => Hash::make('Password123'), 'role' => 'student', 'created_at' => $now, 'updated_at' => $now]);
        $open = DB::table('courses')->insertGetId(['name' => 'Toán rời rạc', 'code' => 'MTH', 'lecturer_id' => $lecturer, 'enrollment_code' => 'FLTS-LEGACY', 'is_enrollment_open' => true, 'created_at' => $now, 'updated_at' => $now]);
        $closed = DB::table('courses')->insertGetId(['name' => 'Triết học', 'code' => 'PHI', 'lecturer_id' => $lecturer, 'enrollment_code' => 'FLTS-CLOSED', 'is_enrollment_open' => false, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('course_enrollments')->insert(['course_id' => $open, 'student_id' => $student, 'created_at' => $now, 'updated_at' => $now]);
        $object = DB::table('learning_objects')->insertGetId(['course_id' => $open, 'type' => 'quiz', 'title' => 'Legacy quiz', 'status' => 'published', 'created_by' => $lecturer, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('learning_events')->insert(['user_id' => $student, 'course_id' => $open, 'learning_object_id' => $object, 'event_type' => 'learning_object_opened', 'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now]);

        $migration->up();
        // MySQL does not roll schema changes back with the test transaction, so the later tests need them restored.
        foreach (array_reverse($later) as $step) {
            $step->up();
        }

        $this->assertSame(2, DB::table('class_sections')->count());
        $openSection = DB::table('class_sections')->where('course_id', $open)->first();
        $this->assertSame('Lớp 1', $openSection->name);
        $this->assertSame('L01', $openSection->code);
        // The code students already hold keeps working, and the open/closed state carries over.
        $this->assertSame('FLTS-LEGACY', $openSection->enrollment_code);
        $this->assertTrue((bool) $openSection->is_enrollment_open);
        $this->assertFalse((bool) DB::table('class_sections')->where('course_id', $closed)->value('is_enrollment_open'));

        $this->assertSame($openSection->id, DB::table('course_enrollments')->where('student_id', $student)->value('class_section_id'));
        $this->assertSame($openSection->id, DB::table('learning_objects')->where('id', $object)->value('class_section_id'));
        // Looked up without learning_object_id: SQLite rebuilds learning_objects for change() inside the test
        // transaction and its ON DELETE SET NULL clears that column. MySQL alters in place (see the dump dry run).
        $this->assertSame($openSection->id, DB::table('learning_events')->value('class_section_id'));
        // Nothing is dropped: legacy course columns stay until the epic is done.
        $this->assertSame('FLTS-LEGACY', DB::table('courses')->where('id', $open)->value('enrollment_code'));
        $this->assertSame(1, DB::table('course_enrollments')->count());
        $this->assertSame(1, DB::table('learning_objects')->count());
        $this->assertSame(1, DB::table('learning_events')->count());
    }

    public function test_a_new_course_starts_with_a_default_section_that_owns_its_enrollment_code(): void
    {
        $lecturer = User::create(['name' => 'L', 'email' => 'new-course@flts.test', 'password' => Hash::make('Password123'), 'role' => 'lecturer']);
        $course = Course::create(['name' => 'Kinh tế vi mô', 'code' => 'ECO', 'lecturer_id' => $lecturer->id]);

        $sections = $course->classSections()->get();
        $this->assertCount(1, $sections);
        $this->assertSame(ClassSection::DEFAULT_NAME, $sections[0]->name);
        $this->assertSame(ClassSection::DEFAULT_CODE, $sections[0]->code);
        $this->assertSame($course->enrollment_code, $sections[0]->enrollment_code);
        $this->assertTrue($sections[0]->is_enrollment_open);
    }

    public function test_enrollments_learning_objects_and_events_without_a_section_land_in_the_primary_section(): void
    {
        $lecturer = User::create(['name' => 'L', 'email' => 'hooks-l@flts.test', 'password' => Hash::make('Password123'), 'role' => 'lecturer']);
        $student = User::create(['name' => 'S', 'email' => 'hooks-s@flts.test', 'password' => Hash::make('Password123'), 'role' => 'student']);
        $course = Course::create(['name' => 'Hooks', 'code' => 'HOOK', 'lecturer_id' => $lecturer->id]);
        $primary = $course->primarySection();
        $course->classSections()->create(['name' => 'Lớp 2', 'code' => 'L02']);

        $course->students()->attach($student->id);
        $object = LearningObject::create(['course_id' => $course->id, 'type' => 'quiz', 'title' => 'Quiz', 'status' => 'draft', 'created_by' => $lecturer->id]);
        $event = LearningEvent::create(['user_id' => $student->id, 'course_id' => $course->id, 'learning_object_id' => $object->id, 'event_type' => 'learning_object_opened', 'occurred_at' => now()]);

        $this->assertSame($primary->id, $course->sectionOf($student)?->id);
        $this->assertSame($primary->id, $object->class_section_id);
        $this->assertSame($primary->id, $event->class_section_id);
    }

    public function test_seeder_is_idempotent_and_gives_the_demo_course_one_section(): void
    {
        $this->app->call([new DatabaseSeeder(), 'run']);
        $this->app->call([new DatabaseSeeder(), 'run']);

        $course = Course::where('code', 'FLIP-101')->firstOrFail();
        $this->assertSame(1, Course::where('code', 'FLIP-101')->count());
        $this->assertSame(1, $course->classSections()->count());
        $this->assertSame(1, $course->primarySection()->students()->count());
    }
}
