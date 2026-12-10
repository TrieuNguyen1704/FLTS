<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizOption extends Model
{
    protected $fillable = ['quiz_question_id', 'option_index', 'option_text', 'is_correct'];

    /** Khai báo ép kiểu boolean cho cờ đánh dấu đáp án đúng. */
    protected function casts(): array { return ['is_correct' => 'boolean']; }

    /** Quan hệ tới câu hỏi chứa phương án lựa chọn này. */
    public function question(): BelongsTo { return $this->belongsTo(QuizQuestion::class, 'quiz_question_id'); }
}
