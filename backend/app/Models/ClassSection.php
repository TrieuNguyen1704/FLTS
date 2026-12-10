<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A class section ("lớp học phần") of a course. Students and learning objects belong to one
 * section; documents and vectors stay shared at course level.
 */
class ClassSection extends Model
{
    public const DEFAULT_NAME = 'Lớp 1';
    public const DEFAULT_CODE = 'L01';

    protected $fillable = ['course_id', 'name', 'code', 'enrollment_code', 'is_enrollment_open', 'ranking_enabled'];

    /** Khai báo ép kiểu boolean cho trạng thái mở ghi danh và bảng xếp hạng. */
    protected function casts(): array
    {
        return ['is_enrollment_open' => 'boolean', 'ranking_enabled' => 'boolean'];
    }

    /** Tự động tạo mã ghi danh và đặt trạng thái mở ghi danh mặc định khi khởi tạo lớp học phần. */
    protected static function booted(): void
    {
        static::creating(function (ClassSection $section) {
            if (empty($section->enrollment_code)) {
                $section->enrollment_code = self::generateEnrollmentCode();
            }
            if (!isset($section->is_enrollment_open)) {
                $section->is_enrollment_open = true;
            }
        });
    }

    /** Sinh mã ghi danh ngẫu nhiên duy nhất trên cả bảng lớp học phần và khóa học. */
    public static function generateEnrollmentCode(): string
    {
        do {
            $code = 'FLTS-'.strtoupper(Str::random(6));
        } while (self::where('enrollment_code', $code)->exists()
            || DB::table('courses')->where('enrollment_code', $code)->exists());

        return $code;
    }

    /** Quan hệ tới khóa học chứa lớp học phần này. */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Quan hệ nhiều-nhiều tới danh sách sinh viên đã ghi danh vào lớp học phần. */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_enrollments', 'class_section_id', 'student_id')
            ->withPivot('course_id')
            ->withTimestamps();
    }

    /** Quan hệ tới các học liệu thuộc lớp học phần này. */
    public function learningObjects(): HasMany
    {
        return $this->hasMany(LearningObject::class);
    }

    /** Quan hệ tới các sự kiện học tập phát sinh trong lớp học phần. */
    public function learningEvents(): HasMany
    {
        return $this->hasMany(LearningEvent::class);
    }
}
