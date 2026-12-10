<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quiz extends Model
{
    protected $fillable = ['learning_object_id', 'learning_object_version_id', 'time_limit_minutes', 'passing_score', 'total_questions'];

    /** Quan hệ tới học liệu chứa bài kiểm tra này. */
    public function learningObject(): BelongsTo { return $this->belongsTo(LearningObject::class); }

    /** Quan hệ tới phiên bản học liệu gắn với bài kiểm tra này. */
    public function learningObjectVersion(): BelongsTo { return $this->belongsTo(LearningObjectVersion::class); }

    /** Quan hệ tới danh sách câu hỏi của bài kiểm tra theo thứ tự. */
    public function questions(): HasMany { return $this->hasMany(QuizQuestion::class)->orderBy('question_index'); }

    /** Quan hệ tới các lượt làm bài kiểm tra của sinh viên. */
    public function attempts(): HasMany { return $this->hasMany(QuizAttempt::class); }
}
