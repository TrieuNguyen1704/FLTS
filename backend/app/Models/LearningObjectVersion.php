<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LearningObjectVersion extends Model
{
    protected $fillable = ['learning_object_id', 'version_number', 'title', 'description', 'content_payload', 'generation_params', 'change_type', 'created_by'];

    /** Khai báo ép kiểu mảng cho nội dung và tham số sinh của phiên bản học liệu. */
    protected function casts(): array
    {
        return ['content_payload' => 'array', 'generation_params' => 'array'];
    }

    /** Quan hệ tới học liệu gốc của phiên bản này. */
    public function learningObject(): BelongsTo { return $this->belongsTo(LearningObject::class); }

    /** Quan hệ tới người dùng đã tạo phiên bản học liệu. */
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    /** Quan hệ tới bài kiểm tra (quiz) gắn với phiên bản học liệu này. */
    public function quiz(): HasOne { return $this->hasOne(Quiz::class); }
}
