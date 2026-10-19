<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
}
