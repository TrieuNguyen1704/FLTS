<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Epic "Lớp học phần" C1: a course is split into class sections.
 *
 * Documents, chunks and vectors stay course-level. Enrollments and learning objects move to a
 * section; learning events record the section when they have one. Every existing course gets a
 * default section ("Lớp 1", code L01) that inherits the course enrollment code, so codes already
 * handed to students keep working. The legacy courses.enrollment_code / is_enrollment_open
 * columns are kept until the epic is finished.
 */
return new class extends Migration
{
    private const DEFAULT_NAME = 'Lớp 1';
    private const DEFAULT_CODE = 'L01';

    public function up(): void
    {
        Schema::create('class_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('code', 30);
            $table->string('enrollment_code', 16)->unique();
            $table->boolean('is_enrollment_open')->default(true);
            $table->timestamps();
            $table->unique(['course_id', 'code']);
            $table->unique(['course_id', 'name']);
        });

        Schema::table('course_enrollments', function (Blueprint $table) {
            // Restrict: a section can only be deleted once it has no students.
            $table->foreignId('class_section_id')->nullable()->after('course_id')->constrained()->restrictOnDelete();
        });
        Schema::table('learning_objects', function (Blueprint $table) {
            $table->foreignId('class_section_id')->nullable()->after('course_id')->constrained()->restrictOnDelete();
        });
        Schema::table('learning_events', function (Blueprint $table) {
            $table->foreignId('class_section_id')->nullable()->after('course_id')->constrained()->nullOnDelete();
        });

        $this->backfill();

        // After the backfill every enrollment and learning object belongs to a section.
        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->foreignId('class_section_id')->nullable(false)->change();
        });
        Schema::table('learning_objects', function (Blueprint $table) {
            $table->foreignId('class_section_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('learning_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('class_section_id');
        });
        Schema::table('learning_objects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('class_section_id');
        });
        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('class_section_id');
        });
        Schema::dropIfExists('class_sections');
    }

    private function backfill(): void
    {
        $now = now();
        DB::table('courses')->orderBy('id')->each(function (object $course) use ($now) {
            $sectionId = DB::table('class_sections')->insertGetId([
                'course_id' => $course->id,
                'name' => self::DEFAULT_NAME,
                'code' => self::DEFAULT_CODE,
                'enrollment_code' => $course->enrollment_code ?: $this->freshEnrollmentCode(),
                'is_enrollment_open' => (bool) ($course->is_enrollment_open ?? true),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach (['course_enrollments', 'learning_objects', 'learning_events'] as $table) {
                DB::table($table)->where('course_id', $course->id)->update(['class_section_id' => $sectionId]);
            }
        });
    }

    private function freshEnrollmentCode(): string
    {
        do {
            $code = 'FLTS-'.strtoupper(Str::random(6));
        } while (DB::table('class_sections')->where('enrollment_code', $code)->exists()
            || DB::table('courses')->where('enrollment_code', $code)->exists());

        return $code;
    }
};
