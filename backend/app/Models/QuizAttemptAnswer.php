<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizAttemptAnswer extends Model
{
    protected $fillable = ['quiz_attempt_id', 'quiz_question_id', 'selected_option_id', 'is_correct'];

    /** Khai báo ép kiểu boolean cho kết quả đúng/sai của câu trả lời. */
    protected function casts(): array { return ['is_correct' => 'boolean']; }

    /** Quan hệ tới lượt làm bài kiểm tra chứa câu trả lời này. */
    public function attempt(): BelongsTo { return $this->belongsTo(QuizAttempt::class, 'quiz_attempt_id'); }

    /** Quan hệ tới câu hỏi được trả lời. */
    public function question(): BelongsTo { return $this->belongsTo(QuizQuestion::class, 'quiz_question_id'); }

    /** Quan hệ tới phương án mà sinh viên đã chọn. */
    public function selectedOption(): BelongsTo { return $this->belongsTo(QuizOption::class, 'selected_option_id'); }
}
