<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuizQuestion extends Model
{
    protected $fillable = ['quiz_id', 'question_index', 'question_text', 'question_type', 'explanation', 'citations'];

    /** Khai báo ép kiểu mảng cho danh sách trích dẫn nguồn của câu hỏi. */
    protected function casts(): array { return ['citations' => 'array']; }

    /** Quan hệ tới bài kiểm tra chứa câu hỏi này. */
    public function quiz(): BelongsTo { return $this->belongsTo(Quiz::class); }

    /** Quan hệ tới các phương án lựa chọn của câu hỏi theo thứ tự. */
    public function options(): HasMany { return $this->hasMany(QuizOption::class)->orderBy('option_index'); }
}
