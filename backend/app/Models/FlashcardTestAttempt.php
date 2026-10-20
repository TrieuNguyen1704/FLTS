<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FlashcardTestAttempt extends Model
{
    protected $fillable = ['student_id', 'learning_object_id', 'settings', 'question_snapshot', 'draft_answers', 'answers', 'score', 'correct_count', 'status', 'started_at', 'expires_at', 'submitted_at', 'auto_submitted'];
    protected function casts(): array
    {
        return [
            'settings' => 'array', 'question_snapshot' => 'array', 'draft_answers' => 'array', 'answers' => 'array', 'score' => 'float',
            'started_at' => 'datetime', 'expires_at' => 'datetime', 'submitted_at' => 'datetime', 'auto_submitted' => 'boolean',
        ];
    }

    public function student(): BelongsTo { return $this->belongsTo(User::class, 'student_id'); }
    public function learningObject(): BelongsTo { return $this->belongsTo(LearningObject::class); }
}
