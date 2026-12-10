<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentProcessingRun extends Model
{
    protected $fillable = [
        'teaching_document_id', 'requested_by', 'attempt_number', 'status', 'stage',
        'pipeline_config', 'error_detail', 'started_at', 'finished_at',
    ];

    protected $casts = [
        'pipeline_config' => 'array', 'error_detail' => 'array',
        'started_at' => 'datetime', 'finished_at' => 'datetime',
    ];

    /** Quan hệ tới tài liệu giảng dạy đang được xử lý. */
    public function document(): BelongsTo
    {
        return $this->belongsTo(TeachingDocument::class, 'teaching_document_id');
    }

    /** Quan hệ tới người dùng đã yêu cầu chạy lượt xử lý tài liệu. */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** Quan hệ tới kết quả trích xuất văn bản của lượt xử lý. */
    public function extraction(): HasOne
    {
        return $this->hasOne(DocumentExtraction::class);
    }

    /** Quan hệ tới danh sách các đoạn văn bản (chunks) được tách trong lượt xử lý. */
    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class);
    }

    /** Quan hệ tới danh sách các mục/chương của tài liệu theo thứ tự xuất hiện. */
    public function sections(): HasMany
    {
        return $this->hasMany(DocumentSection::class)->orderBy('order_index');
    }
}
