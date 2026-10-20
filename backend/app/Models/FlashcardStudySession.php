<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FlashcardStudySession extends Model
{
    protected $fillable = ['student_id', 'learning_object_id', 'mode', 'total_items', 'completed_items', 'started_at', 'completed_at'];
    protected function casts(): array { return ['started_at' => 'datetime', 'completed_at' => 'datetime']; }
    public function student(): BelongsTo { return $this->belongsTo(User::class, 'student_id'); }
    public function learningObject(): BelongsTo { return $this->belongsTo(LearningObject::class); }
}
