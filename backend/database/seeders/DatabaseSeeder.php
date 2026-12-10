<?php

namespace Database\Seeders;

use App\Models\ClassSection;
use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeder khởi tạo dữ liệu mẫu ban đầu cho môi trường phát triển và demo.
 */
class DatabaseSeeder extends Seeder
{
    /**
     * Tạo tài khoản mẫu (giảng viên, sinh viên, quản trị viên), khóa học và lớp học phần mặc định.
     */
    public function run(): void
    {
        // firstOrCreate keeps container restarts from creating duplicate demo identities.
        // The demo story: lecturer Lan teaches Discrete Mathematics, student Khánh Linh attends it.
        $lecturer = User::firstOrCreate(['email' => 'lan.nguyen@flts.test'], [
            'name' => 'ThS. Nguyễn Thị Lan', 'password' => Hash::make('DemoPass123!'), 'role' => 'lecturer',
        ]);
        $student = User::firstOrCreate(['email' => 'khanhlinh.mth@flts.test'], [
            'name' => 'Nguyễn Khánh Linh', 'password' => Hash::make('DemoPass123!'), 'role' => 'student',
        ]);
        User::firstOrCreate(['email' => 'admin@flts.test'], [
            'name' => 'Demo Administrator', 'password' => Hash::make('DemoPass123!'), 'role' => 'admin',
        ]);
        $course = Course::firstOrCreate(['lecturer_id' => $lecturer->id, 'code' => 'MTH 254'], [
            'name' => 'Toán Rời Rạc',
            'description' => 'Học phần nền tảng cho sinh viên năm 2 khối ngành Công nghệ Thông tin: logic mệnh đề, quy nạp, lý thuyết tổ hợp, quan hệ và đồ thị.',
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
