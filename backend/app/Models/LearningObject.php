<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LearningObject extends Model
{
    protected $fillable = ['course_id', 'class_section_id', 'type', 'title', 'description', 'status', 'created_by', 'published_at', 'published_version_id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Until C2 lets lecturers pick a section, new learning objects belong to the primary section.
        static::creating(function (LearningObject $object) {
            if (empty($object->class_section_id) && $object->course_id) {
                $object->class_section_id = Course::findOrFail($object->course_id)->primarySection()->id;
            }
        });
    }

    public function course(): BelongsTo { return $this->belongsTo(Course::class); }
    public function classSection(): BelongsTo { return $this->belongsTo(ClassSection::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function versions(): HasMany { return $this->hasMany(LearningObjectVersion::class); }
    public function latestVersion(): HasOne { return $this->hasOne(LearningObjectVersion::class)->latestOfMany(); }
    public function publishedVersion(): BelongsTo { return $this->belongsTo(LearningObjectVersion::class, 'published_version_id'); }
    public function quiz(): HasOne { return $this->hasOne(Quiz::class); }
    public function quizzes(): HasMany { return $this->hasMany(Quiz::class); }
    public function generationRuns(): HasMany { return $this->hasMany(LearningObjectGenerationRun::class); }
    public function latestGenerationRun(): HasOne { return $this->hasOne(LearningObjectGenerationRun::class)->latestOfMany(); }
    public function flashcardProgress(): HasMany { return $this->hasMany(FlashcardProgress::class); }
    public function flashcardStudySessions(): HasMany { return $this->hasMany(FlashcardStudySession::class); }
    public function flashcardTestAttempts(): HasMany { return $this->hasMany(FlashcardTestAttempt::class); }
    public function learningEvents(): HasMany { return $this->hasMany(LearningEvent::class); }
}
