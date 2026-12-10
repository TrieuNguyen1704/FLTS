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
     * Tính danh sách khóa phạm vi `<document_id>:<section_key>` cho các chương được chọn và các mục con;
     * trả về null nếu có mục không thuộc các tài liệu của khóa học.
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
            ->orderBy('document_sections.order_index')
            ->get(['document_sections.id', 'document_sections.level', 'document_sections.section_key', 'teaching_documents.id as document_id']);
        $chosen = $sections->whereIn('id', $sectionIds);
        if ($chosen->count() !== count($sectionIds)) {
            return null;
        }
        $keys = [];
        foreach ($sections->groupBy('document_id') as $documentSections) {
            $documentSections = $documentSections->values();
            $chapters = $documentSections->where('level', 1);
            $picked = $chosen->where('document_id', $documentSections->first()->document_id);
            if ($picked->isEmpty() || $chapters->pluck('id')->diff($picked->pluck('id'))->isEmpty()) {
                // No chapter ticked for this document, or every chapter: the whole document.
                $keys = [...$keys, ...$documentSections->map(fn ($section) => $section->document_id.':'.$section->section_key)];
                continue;
            }
            // A chapter is everything printed from its heading up to the next heading of the same or a
            // higher level, in reading order; parent links are not trusted (bookmarks can be mis-nested).
            foreach ($documentSections as $index => $section) {
                if (!$picked->contains('id', $section->id)) {
                    continue;
                }
                for ($next = $index; $next < $documentSections->count(); $next++) {
                    $member = $documentSections[$next];
                    if ($next > $index && $member->level <= $section->level) {
                        break;
                    }
                    $keys[] = $member->document_id.':'.$member->section_key;
                }
            }
        }

        return array_values(array_unique($keys));
    }

    /** Quan hệ tới lượt xử lý tài liệu chứa mục này. */
    public function processingRun(): BelongsTo
    {
        return $this->belongsTo(DocumentProcessingRun::class, 'document_processing_run_id');
    }

    /** Quan hệ tới mục cha trực tiếp trong cây mục lục tài liệu. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** Quan hệ tới các mục con trực tiếp sắp xếp theo thứ tự xuất hiện. */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('order_index');
    }

    /** Quan hệ tới các đoạn văn bản (chunks) thuộc mục tài liệu này. */
    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class);
    }
}
