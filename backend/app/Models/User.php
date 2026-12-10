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

    /** Khai báo ép kiểu mảng cho hồ sơ cá nhân và thời điểm xác thực email. */
    protected function casts(): array
    {
        return ['profile' => 'array', 'email_verified_at' => 'datetime'];
    }

    /** Tự động đánh dấu email đã xác thực khi tạo tài khoản không truyền `email_verified_at`. */
    protected static function booted(): void
    {
        // Only self-registration (which passes null) must prove the mailbox; seeded, admin and test accounts start verified.
        static::creating(function (User $user) {
            if (! array_key_exists('email_verified_at', $user->getAttributes())) {
                $user->email_verified_at = now();
            }
        });
    }

    /** Trả về URL tương đối của ảnh đại diện (qua `GET /api/avatars/{file}`) hoặc null. */
    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar_path ? '/api/avatars/'.$this->avatar_path : null;
    }

    /** Trả về URL tương đối của ảnh bìa hồ sơ hoặc null nếu chưa thiết lập. */
    public function getCoverUrlAttribute(): ?string
    {
        $file = $this->profile['cover_path'] ?? null;

        return $file ? '/api/avatars/'.$file : null;
    }

    /**
     * Trả về thông tin liên hệ hiển thị theo quyền riêng tư của người dùng (email, số điện thoại, giờ tiếp sinh viên).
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

    /** Kiểm tra xem sinh viên có bật chế độ hiển thị "Ẩn danh" trên bảng xếp hạng lớp hay không. */
    public function rankingAnonymous(): bool
    {
        return (bool) ($this->profile['ranking_anonymous'] ?? false);
    }

    /** Quan hệ tới các khóa học mà người dùng giảng dạy. */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'lecturer_id');
    }

    /** Quan hệ nhiều-nhiều tới các khóa học mà sinh viên đã ghi danh. */
    public function enrolledCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_enrollments', 'student_id', 'course_id')
            ->using(CourseEnrollment::class)
            ->withPivot('class_section_id')
            ->withTimestamps();
    }

    /** Quan hệ tới các học liệu do người dùng tạo. */
    public function learningObjects(): HasMany
    {
        return $this->hasMany(LearningObject::class, 'created_by');
    }

    /** Quan hệ tới các lượt làm bài kiểm tra (quiz) của sinh viên. */
    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class, 'student_id');
    }

    /** Quan hệ tới các tài liệu giảng dạy do người dùng tải lên. */
    public function uploadedDocuments(): HasMany
    {
        return $this->hasMany(TeachingDocument::class, 'uploaded_by');
    }

    /** Quan hệ tới các sự kiện học tập của người dùng. */
    public function learningEvents(): HasMany
    {
        return $this->hasMany(LearningEvent::class);
    }

    /** Quan hệ tới các bản ghi kiểm toán do quản trị viên này thực hiện. */
    public function adminAuditLogs(): HasMany
    {
        return $this->hasMany(AdminAuditLog::class, 'admin_id');
    }

    /** Quan hệ tới các bản ghi kiểm toán tác động lên tài khoản này. */
    public function accountAuditLogs(): HasMany
    {
        return $this->hasMany(AdminAuditLog::class, 'target_user_id');
    }
}
