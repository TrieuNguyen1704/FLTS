<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LearningObject extends Model
{
    protected $fillable = ['course_id', 'class_section_id', 'copied_from_id', 'type', 'title', 'description', 'status', 'created_by', 'published_at', 'published_version_id'];

    /** Khai báo ép kiểu thời điểm xuất bản học liệu. */
    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    /** Tự động gán lớp học phần chính của khóa học nếu học liệu mới chưa chỉ định lớp. */
    protected static function booted(): void
    {
        // Until C2 lets lecturers pick a section, new learning objects belong to the primary section.
        static::creating(function (LearningObject $object) {
            if (empty($object->class_section_id) && $object->course_id) {
                $object->class_section_id = Course::findOrFail($object->course_id)->primarySection()->id;
            }
        });
    }

    /** Quan hệ tới khóa học chứa học liệu này. */
    public function course(): BelongsTo { return $this->belongsTo(Course::class); }

    /** Quan hệ tới lớp học phần sở hữu học liệu. */
    public function classSection(): BelongsTo { return $this->belongsTo(ClassSection::class); }

    /** Quan hệ tới người dùng đã tạo học liệu. */
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    /** Quan hệ tới tất cả các phiên bản nội dung của học liệu. */
    public function versions(): HasMany { return $this->hasMany(LearningObjectVersion::class); }

    /** Quan hệ tới phiên bản nội dung mới nhất của học liệu. */
    public function latestVersion(): HasOne { return $this->hasOne(LearningObjectVersion::class)->latestOfMany(); }

    /** Quan hệ tới phiên bản đang được xuất bản của học liệu. */
    public function publishedVersion(): BelongsTo { return $this->belongsTo(LearningObjectVersion::class, 'published_version_id'); }

    /** Quan hệ tới bài kiểm tra (quiz) chính của học liệu. */
    public function quiz(): HasOne { return $this->hasOne(Quiz::class); }

    /** Quan hệ tới danh sách các bài kiểm tra (quiz) thuộc học liệu. */
    public function quizzes(): HasMany { return $this->hasMany(Quiz::class); }

    /** Quan hệ tới lịch sử các lượt sinh nội dung AI cho học liệu. */
    public function generationRuns(): HasMany { return $this->hasMany(LearningObjectGenerationRun::class); }

    /** Quan hệ tới lượt sinh nội dung AI gần nhất của học liệu. */
    public function latestGenerationRun(): HasOne { return $this->hasOne(LearningObjectGenerationRun::class)->latestOfMany(); }

    /** Quan hệ tới tiến độ học flashcard của sinh viên trên học liệu này. */
    public function flashcardProgress(): HasMany { return $this->hasMany(FlashcardProgress::class); }

    /** Quan hệ tới các phiên học flashcard thuộc học liệu này. */
    public function flashcardStudySessions(): HasMany { return $this->hasMany(FlashcardStudySession::class); }

    /** Quan hệ tới các lượt làm bài kiểm tra flashcard thuộc học liệu này. */
    public function flashcardTestAttempts(): HasMany { return $this->hasMany(FlashcardTestAttempt::class); }

    /** Quan hệ tới các sự kiện học tập liên quan đến học liệu này. */
    public function learningEvents(): HasMany { return $this->hasMany(LearningEvent::class); }
}
