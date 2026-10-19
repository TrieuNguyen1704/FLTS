<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuizAttempt extends Model
{
    protected $fillable = ['quiz_id', 'student_id', 'attempt_number', 'score', 'total_correct', 'started_at', 'expires_at', 'draft_answers', 'submitted_at', 'auto_submitted', 'status'];

    protected function casts(): array
    {
        return [
            'score' => 'decimal:2', 'started_at' => 'datetime', 'expires_at' => 'datetime',
            'draft_answers' => 'array', 'submitted_at' => 'datetime', 'auto_submitted' => 'boolean',
        ];
    }

    public function quiz(): BelongsTo { return $this->belongsTo(Quiz::class); }
    public function student(): BelongsTo { return $this->belongsTo(User::class, 'student_id'); }
    public function answers(): HasMany { return $this->hasMany(QuizAttemptAnswer::class); }
}
