<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearningEvent extends Model
{
    protected $fillable = ['user_id', 'course_id', 'class_section_id', 'learning_object_id', 'event_type', 'request_id', 'metadata', 'occurred_at'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // An event about a learning object belongs to the section of that object.
        static::creating(function (LearningEvent $event) {
            if (empty($event->class_section_id) && $event->learning_object_id) {
                $event->class_section_id = LearningObject::whereKey($event->learning_object_id)->value('class_section_id');
            }
        });
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function classSection(): BelongsTo { return $this->belongsTo(ClassSection::class); }
    public function course(): BelongsTo { return $this->belongsTo(Course::class); }
    public function learningObject(): BelongsTo { return $this->belongsTo(LearningObject::class); }
}
