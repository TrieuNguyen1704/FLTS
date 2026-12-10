<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuizAttempt extends Model
{
    protected $fillable = ['quiz_id', 'student_id', 'attempt_number', 'score', 'total_correct', 'started_at', 'expires_at', 'draft_answers', 'submitted_at', 'auto_submitted', 'status'];

    /** Khai báo ép kiểu điểm số, đáp án nháp, trạng thái tự động nộp và các mốc thời gian. */
    protected function casts(): array
    {
        return [
            'score' => 'decimal:2', 'started_at' => 'datetime', 'expires_at' => 'datetime',
            'draft_answers' => 'array', 'submitted_at' => 'datetime', 'auto_submitted' => 'boolean',
        ];
    }

    /** Quan hệ tới bài kiểm tra (quiz) của lượt làm bài này. */
    public function quiz(): BelongsTo { return $this->belongsTo(Quiz::class); }

    /** Quan hệ tới sinh viên thực hiện lượt làm bài kiểm tra. */
    public function student(): BelongsTo { return $this->belongsTo(User::class, 'student_id'); }

    /** Quan hệ tới danh sách câu trả lời chi tiết trong lượt làm bài. */
    public function answers(): HasMany { return $this->hasMany(QuizAttemptAnswer::class); }
}
