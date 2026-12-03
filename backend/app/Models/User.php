<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Model
{
    use HasFactory;

    public const ROLES = ['admin', 'lecturer', 'student'];

    protected $fillable = ['name', 'email', 'password', 'role', 'account_status', 'api_token_hash', 'avatar_path', 'profile', 'email_verified_at'];

    protected $hidden = ['password', 'api_token_hash', 'avatar_path'];

    protected $appends = ['avatar_url', 'cover_url'];

    protected function casts(): array
    {
        return ['profile' => 'array', 'email_verified_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Only self-registration (which passes null) must prove the mailbox; seeded, admin and test accounts start verified.
        static::creating(function (User $user) {
            if (! array_key_exists('email_verified_at', $user->getAttributes())) {
                $user->email_verified_at = now();
            }
        });
    }

    /** Relative URL of the avatar (served by GET /api/avatars/{file}), or null. */
    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar_path ? '/api/avatars/'.$this->avatar_path : null;
    }

    /** Relative URL of the profile cover image, or null. */
    public function getCoverUrlAttribute(): ?string
    {
        $file = $this->profile['cover_path'] ?? null;

        return $file ? '/api/avatars/'.$file : null;
    }

    /**
     * Contact details for someone allowed to see this profile. Lecturers show their e-mail unless they
     * turn it off; students only when they turn it on. Phone and office hours appear only if filled in.
     */
    public function contactDetails(): array
    {
        $profile = $this->profile ?? [];
        $showEmail = $profile['show_email'] ?? ($this->role === 'lecturer');

        return [
            'email' => $showEmail ? $this->email : null,
            'phone' => $profile['phone'] ?? null,
            'office_hours' => $profile['office_hours'] ?? null,
        ];
    }

    /** True when the student chose to appear as "Ẩn danh" on class leaderboards. */
    public function rankingAnonymous(): bool
    {
        return (bool) ($this->profile['ranking_anonymous'] ?? false);
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'lecturer_id');
    }

    public function enrolledCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_enrollments', 'student_id', 'course_id')
            ->using(CourseEnrollment::class)
            ->withPivot('class_section_id')
            ->withTimestamps();
    }

    public function learningObjects(): HasMany
    {
        return $this->hasMany(LearningObject::class, 'created_by');
    }

    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class, 'student_id');
    }

    public function uploadedDocuments(): HasMany
    {
        return $this->hasMany(TeachingDocument::class, 'uploaded_by');
    }

    public function learningEvents(): HasMany
    {
        return $this->hasMany(LearningEvent::class);
    }

    public function adminAuditLogs(): HasMany
    {
        return $this->hasMany(AdminAuditLog::class, 'admin_id');
    }

    public function accountAuditLogs(): HasMany
    {
        return $this->hasMany(AdminAuditLog::class, 'target_user_id');
    }
}
