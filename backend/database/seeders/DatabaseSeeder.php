<?php

namespace Database\Seeders;

use App\Models\ClassSection;
use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // firstOrCreate keeps container restarts from creating duplicate demo identities.
        $lecturer = User::firstOrCreate(['email' => 'lecturer@flts.test'], [
            'name' => 'Demo Lecturer', 'password' => Hash::make('DemoPass123!'), 'role' => 'lecturer',
        ]);
        $student = User::firstOrCreate(['email' => 'student@flts.test'], [
            'name' => 'Demo Student', 'password' => Hash::make('DemoPass123!'), 'role' => 'student',
        ]);
        User::firstOrCreate(['email' => 'admin@flts.test'], [
            'name' => 'Demo Administrator', 'password' => Hash::make('DemoPass123!'), 'role' => 'admin',
        ]);
        $course = Course::firstOrCreate(['lecturer_id' => $lecturer->id, 'code' => 'FLIP-101'], [
            'name' => 'Flipped Learning Foundations',
            'description' => 'Demo course for the FLTS walkthrough: upload a PDF or DOCX, process it, then generate quizzes, flashcards, mindmaps and slides.',
        ]);
        // New courses get their default section from Course::created; this covers a demo course that
        // predates class sections in a database where the backfill migration did not run.
        if (!$course->classSections()->exists()) {
            $course->classSections()->create([
                'name' => ClassSection::DEFAULT_NAME,
                'code' => ClassSection::DEFAULT_CODE,
                'enrollment_code' => $course->enrollment_code,
                'is_enrollment_open' => $course->is_enrollment_open,
            ]);
        }
        // The seeded enrollment is the concrete Student-access example used by the demo.
        // It lands in the primary section through the CourseEnrollment pivot.
        $course->students()->syncWithoutDetaching([$student->id]);
    }
}
