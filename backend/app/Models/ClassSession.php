<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** One meeting of a class section; its learning objects are prepared before starts_at (flipped classroom). */
class ClassSession extends Model
{
    protected $fillable = [
        'class_section_id', 'series_id', 'title', 'starts_at', 'ends_at', 'location', 'meeting_url', 'notes', 'chapters', 'status',
    ];

    /** Khai báo ép kiểu thời gian bắt đầu/kết thúc và danh sách chương của buổi học. */
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'chapters' => 'array'];
    }

    /** Quan hệ tới lớp học phần chứa buổi học này. */
    public function classSection(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class);
    }

    /** Quan hệ nhiều-nhiều tới các học liệu được gắn cho buổi học. */
    public function learningObjects(): BelongsToMany
    {
        return $this->belongsToMany(LearningObject::class, 'class_session_learning_objects')->withTimestamps();
    }
}
