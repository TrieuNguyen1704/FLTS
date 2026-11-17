<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentSection extends Model
{
    protected $fillable = [
        'document_processing_run_id', 'parent_id', 'section_key', 'level', 'order_index',
        'title', 'normalized_title', 'source_locator', 'page_start', 'page_end',
        'detection_source', 'confidence', 'content_word_count', 'summary', 'summary_hash',
        'summary_source', 'summary_key_points', 'summary_vector_id',
    ];

    protected $casts = [
        'level' => 'integer',
        'order_index' => 'integer',
        'page_start' => 'integer',
        'page_end' => 'integer',
        'confidence' => 'float',
        'content_word_count' => 'integer',
        'summary_key_points' => 'array',
    ];

    /**
     * Chapter scope of whole-document generation: the chosen sections of the documents' latest
     * processing runs plus every section below them, as "<document_id>:<section_key>" (the AI
     * service filters chunks by these). Null when a chosen section is not in those documents.
     *
     * @param  array<int>  $documentIds
     * @param  array<int>  $sectionIds
     * @return array<string>|null
     */
    public static function scopeKeys(Course $course, array $documentIds, array $sectionIds): ?array
    {
        $sectionIds = array_values(array_unique(array_map('intval', $sectionIds)));
        if ($sectionIds === []) {
            return [];
        }
        $sections = self::query()
            ->join('teaching_documents', 'teaching_documents.latest_processing_run_id', '=', 'document_sections.document_processing_run_id')
            ->where('teaching_documents.course_id', $course->id)
            ->whereIn('teaching_documents.id', $documentIds)
            ->get(['document_sections.id', 'document_sections.parent_id', 'document_sections.section_key', 'teaching_documents.id as document_id']);
        $queue = $sections->whereIn('id', $sectionIds)->values()->all();
        if (count($queue) !== count($sectionIds)) {
            return null;
        }
        $children = $sections->groupBy('parent_id');
        $keys = [];
        while ($section = array_shift($queue)) {
            $keys[] = $section->document_id.':'.$section->section_key;
            array_push($queue, ...($children[$section->id] ?? collect())->all());
        }

        return array_values(array_unique($keys));
    }

    public function processingRun(): BelongsTo
    {
        return $this->belongsTo(DocumentProcessingRun::class, 'document_processing_run_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('order_index');
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class);
    }
}
