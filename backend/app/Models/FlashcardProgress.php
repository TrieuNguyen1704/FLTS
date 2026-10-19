<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FlashcardProgress extends Model
{
    protected $table = 'flashcard_progress';

    protected $fillable = [
        'student_id', 'learning_object_id', 'card_uuid', 'content_hash', 'fsrs_card', 'state',
        'due_at', 'last_review_at', 'stability', 'difficulty', 'retrievability', 'reps', 'lapses', 'is_starred',
    ];

    protected function casts(): array
    {
        return [
            'fsrs_card' => 'array', 'due_at' => 'datetime', 'last_review_at' => 'datetime',
            'stability' => 'float', 'difficulty' => 'float', 'retrievability' => 'float',
            'is_starred' => 'boolean',
        ];
    }

    public function student(): BelongsTo { return $this->belongsTo(User::class, 'student_id'); }
    public function learningObject(): BelongsTo { return $this->belongsTo(LearningObject::class); }
    public function reviewLogs(): HasMany { return $this->hasMany(FlashcardReviewLog::class); }
}
