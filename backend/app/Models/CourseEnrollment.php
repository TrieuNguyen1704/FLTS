<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Pivot for course_enrollments. Using a pivot model lets attach() fill class_section_id:
 * code that enrolls through Course::students() without naming a section lands in the
 * primary section of the course.
 */
class CourseEnrollment extends Pivot
{
    protected $table = 'course_enrollments';

    public $incrementing = true;

    /** Tự động gán lớp học phần chính của khóa học nếu bản ghi ghi danh chưa chỉ định lớp. */
    protected static function booted(): void
    {
        static::creating(function (CourseEnrollment $enrollment) {
            if (empty($enrollment->class_section_id) && $enrollment->course_id) {
                $enrollment->class_section_id = Course::findOrFail($enrollment->course_id)->primarySection()->id;
            }
        });
    }
}
