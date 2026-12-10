<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearningEvent extends Model
{
    protected $fillable = ['user_id', 'course_id', 'class_section_id', 'learning_object_id', 'event_type', 'request_id', 'metadata', 'occurred_at'];

    /** Khai báo ép kiểu dữ liệu bổ sung (metadata) và thời điểm phát sinh sự kiện. */
    protected function casts(): array
    {
        return ['metadata' => 'array', 'occurred_at' => 'datetime'];
    }

    /** Tự động gán lớp học phần từ học liệu liên quan khi tạo sự kiện học tập mới. */
    protected static function booted(): void
    {
        // An event about a learning object belongs to the section of that object.
        static::creating(function (LearningEvent $event) {
            if (empty($event->class_section_id) && $event->learning_object_id) {
                $event->class_section_id = LearningObject::whereKey($event->learning_object_id)->value('class_section_id');
            }
        });
    }

    /** Quan hệ tới người dùng thực hiện sự kiện học tập. */
    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    /** Quan hệ tới lớp học phần phát sinh sự kiện. */
    public function classSection(): BelongsTo { return $this->belongsTo(ClassSection::class); }

    /** Quan hệ tới khóa học liên quan đến sự kiện. */
    public function course(): BelongsTo { return $this->belongsTo(Course::class); }

    /** Quan hệ tới học liệu liên quan đến sự kiện. */
    public function learningObject(): BelongsTo { return $this->belongsTo(LearningObject::class); }
}
