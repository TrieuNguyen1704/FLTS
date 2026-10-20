<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LearningObjectVersion extends Model
{
    protected $fillable = ['learning_object_id', 'version_number', 'title', 'description', 'content_payload', 'generation_params', 'change_type', 'created_by'];

    protected function casts(): array
    {
        return ['content_payload' => 'array', 'generation_params' => 'array'];
    }

    public function learningObject(): BelongsTo { return $this->belongsTo(LearningObject::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function quiz(): HasOne { return $this->hasOne(Quiz::class); }
}
