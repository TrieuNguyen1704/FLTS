<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Course extends Model
{
    protected $fillable = [
        'name', 'code', 'description', 'lecturer_id',
        'enrollment_code', 'is_enrollment_open',
    ];

    /** Khai báo ép kiểu boolean cho trạng thái mở ghi danh của khóa học. */
    protected function casts(): array
    {
        return [
            'is_enrollment_open' => 'boolean',
        ];
    }

    /** Khởi tạo mã ghi danh mặc định và tự tạo lớp học phần đầu tiên khi tạo khóa học mới. */
    protected static function booted(): void
    {
        static::creating(function (Course $course) {
            if (empty($course->enrollment_code)) {
                $course->enrollment_code = 'FLTS-' . strtoupper(Str::random(6));
            }
            if (!isset($course->is_enrollment_open)) {
                $course->is_enrollment_open = true;
            }
        });
        // Every course starts with one section that owns the course enrollment code, so the
        // existing enrollment flow keeps working before lecturers create more sections.
        static::created(function (Course $course) {
            $course->classSections()->create([
                'name' => ClassSection::DEFAULT_NAME,
                'code' => ClassSection::DEFAULT_CODE,
                'enrollment_code' => $course->enrollment_code,
                'is_enrollment_open' => $course->is_enrollment_open,
            ]);
        });
    }

    /** Quan hệ tới danh sách lớp học phần của khóa học theo thứ tự ID. */
    public function classSections(): HasMany
    {
        return $this->hasMany(ClassSection::class)->orderBy('id');
    }

    /** Lấy lớp học phần đầu tiên (lớp chính) dùng cho các thao tác ghi danh cấp khóa học. */
    public function primarySection(): ClassSection
    {
        return $this->classSections()->firstOrFail();
    }

    /** Đồng bộ mã ghi danh và trạng thái mở ghi danh từ lớp chính về bảng khóa học. */
    public function syncLegacyEnrollmentFields(): void
    {
        $primary = $this->primarySection();
        $this->forceFill([
            'enrollment_code' => $primary->enrollment_code,
            'is_enrollment_open' => $primary->is_enrollment_open,
        ])->save();
    }

    /** Trả về lớp học phần mà sinh viên đang theo học trong khóa học, hoặc null nếu chưa ghi danh. */
    public function sectionOf(User $student): ?ClassSection
    {
        $sectionId = CourseEnrollment::where('course_id', $this->id)->where('student_id', $student->id)->value('class_section_id');

        return $sectionId ? ClassSection::find($sectionId) : null;
    }

    /** Quan hệ tới giảng viên phụ trách khóa học. */
    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lecturer_id');
    }

    /** Quan hệ nhiều-nhiều tới danh sách sinh viên đã ghi danh vào khóa học. */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_enrollments', 'course_id', 'student_id')
            ->using(CourseEnrollment::class)
            ->withPivot('class_section_id')
            ->withTimestamps();
    }

    /** Quan hệ tới các tài liệu giảng dạy thuộc khóa học. */
    public function documents(): HasMany
    {
        return $this->hasMany(TeachingDocument::class);
    }

    /** Quan hệ tới các học liệu thuộc khóa học. */
    public function learningObjects(): HasMany
    {
        return $this->hasMany(LearningObject::class);
    }
}
