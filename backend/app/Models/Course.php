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

    protected function casts(): array
    {
        return [
            'is_enrollment_open' => 'boolean',
        ];
    }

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

    public function classSections(): HasMany
    {
        return $this->hasMany(ClassSection::class)->orderBy('id');
    }

    /**
     * The oldest section. Legacy course-level endpoints (enroll, regenerate code, toggle) act on it,
     * and courses.enrollment_code / is_enrollment_open mirror it until those columns are retired.
     */
    public function primarySection(): ClassSection
    {
        return $this->classSections()->firstOrFail();
    }

    public function syncLegacyEnrollmentFields(): void
    {
        $primary = $this->primarySection();
        $this->forceFill([
            'enrollment_code' => $primary->enrollment_code,
            'is_enrollment_open' => $primary->is_enrollment_open,
        ])->save();
    }

    /** The section a student belongs to in this course, or null when the student is not enrolled. */
    public function sectionOf(User $student): ?ClassSection
    {
        $sectionId = CourseEnrollment::where('course_id', $this->id)->where('student_id', $student->id)->value('class_section_id');

        return $sectionId ? ClassSection::find($sectionId) : null;
    }

    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lecturer_id');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_enrollments', 'course_id', 'student_id')
            ->using(CourseEnrollment::class)
            ->withPivot('class_section_id')
            ->withTimestamps();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TeachingDocument::class);
    }

    public function learningObjects(): HasMany
    {
        return $this->hasMany(LearningObject::class);
    }
}
