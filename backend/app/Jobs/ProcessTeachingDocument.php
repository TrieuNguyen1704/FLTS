<?php

namespace App\Jobs;

use App\Models\DocumentChunk;
use App\Models\DocumentExtraction;
use App\Models\DocumentProcessingRun;
use App\Models\DocumentSection;
use App\Models\DocumentVectorReference;
use App\Services\RagService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessTeachingDocument implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    // A little above the 1200 s HTTP ceiling (RagService::processDocument) so the HTTP timeout is caught and the run
    // is marked failed before the worker kills the job. A first run of a ~250-page book with section summaries took > 600 s.
    public int $timeout = 1260;

    /**
     * Khởi tạo job xử lý tài liệu giảng dạy và đẩy vào hàng đợi documents.
     */
    public function __construct(public int $runId)
    {
        // Keep slow extraction/embedding work away from interactive generation jobs.
        $this->onQueue('documents');
    }

    /**
     * Điều phối trích xuất, phân đoạn, tạo vector và hoàn tất lưu trữ dữ liệu cho tài liệu giảng dạy.
     */
    public function handle(RagService $rag): void
    {
        $run = DocumentProcessingRun::with('document')->findOrFail($this->runId);
        $document = $run->document;

        if ($run->status === 'processed' || !$document) {
            return;
        }

        // A retried queue message must not overwrite the outcome of a newer manual retry.
        if ($document->latest_processing_run_id !== $run->id) {
            return;
        }

        $run->update(['status' => 'processing', 'stage' => 'extracting', 'started_at' => now(), 'error_detail' => null]);
        $document->update(['processing_status' => 'processing', 'processing_error' => null]);

        $maxPages = $run->pipeline_config['max_pages'] ?? null;
        $payload = $rag->processDocument($document, $run->id, $maxPages ? (int) $maxPages : null);
        try {
            $this->persistResult($run, $payload);
        } catch (Throwable $exception) {
            // Remove only this failed run. The previous active representation and staging checkpoint
            // remain available, so a manual retry can resume without consuming the same quota again.
            try {
                $rag->deleteProcessingRunVectors($document, $run->id);
            } catch (Throwable) {
                // The original persistence failure is more actionable; failed() records a retryable state for the Lecturer.
            }
            throw $exception;
        }
        $checkpointId = $payload['ingestion']['checkpoint_id'] ?? null;
        if (is_string($checkpointId) && $checkpointId !== '') {
            try {
                // Finalization retires the previous active vectors only after MySQL has committed this run.
                $rag->finalizeDocumentIngestion($document, $run->id, $checkpointId);
            } catch (Throwable $exception) {
                // The new run is already complete and searchable. Keep a cleanup marker instead of
                // turning a successful, quota-expensive ingestion into another embedding retry.
                $config = $run->fresh()->pipeline_config ?? [];
                $config['ingestion_cleanup_pending'] = true;
                $run->update(['pipeline_config' => $config]);
                Log::warning('Hệ thống đang dọn dữ liệu tạm của lần xử lý trước. Vui lòng thử lại sau ít phút.', [
                    'document_id' => $document->id,
                    'processing_run_id' => $run->id,
                    'checkpoint_id' => $checkpointId,
                ]);
            }
        }
    }

    /**
     * Lưu kết quả trích xuất, cấu trúc mục, các đoạn văn bản và tham chiếu vector vào cơ sở dữ liệu.
     */
    private function persistResult(DocumentProcessingRun $run, array $payload): void
    {
        $extraction = $payload['extraction'] ?? null;
        $chunks = $payload['chunks'] ?? null;
        if (!is_array($extraction) || !is_array($chunks) || $chunks === []) {
            throw new \RuntimeException('AI service returned an incomplete processing result.');
        }

        DB::transaction(function () use ($run, $extraction, $chunks, $payload) {
            $run->refresh();
            $document = $run->document()->lockForUpdate()->firstOrFail();
            if ($document->latest_processing_run_id !== $run->id) {
                return;
            }

            $pipelineConfig = $run->pipeline_config ?? [];
            $strategies = collect($chunks)->pluck('chunking_strategy')->filter(fn ($value) => is_string($value) && $value !== '')
                ->unique()->sort()->values()->all();
            // Label the run with what ai-service really produced (e.g. hierarchical-child-v1 + summary nodes).
            $pipelineConfig['chunking'] = $strategies === [] ? 'unknown' : implode('+', $strategies);
            if (isset($payload['ingestion']) && is_array($payload['ingestion'])) {
                $pipelineConfig['ingestion_checkpoint'] = [
                    'checkpoint_id' => $payload['ingestion']['checkpoint_id'] ?? null,
                    'total_chunks' => (int) ($payload['ingestion']['total_chunks'] ?? count($chunks)),
                    'reused_chunks' => (int) ($payload['ingestion']['reused_chunks'] ?? 0),
                    'embedded_chunks' => (int) ($payload['ingestion']['embedded_chunks'] ?? count($chunks)),
                ];
            }
            $sections = is_array($payload['sections'] ?? null) ? $payload['sections'] : [];
            $pipelineConfig['document_structure'] = [
                'section_count' => count($sections),
                'source' => $extraction['metadata']['structure_source'] ?? 'unstructured',
            ];
            if (is_array($extraction['metadata']['bookmark_quality'] ?? null)) {
                // Why native PDF bookmarks were accepted or replaced by inferred headings.
                $pipelineConfig['document_structure']['bookmark_quality'] = $extraction['metadata']['bookmark_quality'];
            }
            $ingestion = is_array($payload['ingestion'] ?? null) ? $payload['ingestion'] : [];
            if (isset($ingestion['chunking_mode'])) {
                $pipelineConfig['hierarchical_chunking'] = [
                    'chunking_mode' => (string) $ingestion['chunking_mode'],
                    'summary_count' => (int) ($ingestion['summary_count'] ?? 0),
                    'summary_generated' => (int) ($ingestion['summary_generated'] ?? 0),
                    'summary_cached' => (int) ($ingestion['summary_cached'] ?? 0),
                    'total_vectors' => (int) ($ingestion['total_vectors'] ?? count($chunks)),
                    'provider_usage' => is_array($ingestion['provider_usage'] ?? null) ? $ingestion['provider_usage'] : null,
                ];
            }
            $run->update(['stage' => 'persisting', 'pipeline_config' => $pipelineConfig]);
            DocumentExtraction::updateOrCreate(
                ['document_processing_run_id' => $run->id],
                [
                    'normalized_text' => (string) ($extraction['normalized_text'] ?? ''),
                    'character_count' => (int) ($extraction['character_count'] ?? 0),
                    'page_count' => isset($extraction['page_count']) ? (int) $extraction['page_count'] : null,
                    'metadata' => $extraction['metadata'] ?? [],
                ]
            );

            $storedSections = [];
            foreach ($sections as $section) {
                $sectionKey = (string) ($section['section_key'] ?? '');
                if ($sectionKey === '') {
                    continue;
                }
                $parentKey = $section['parent_key'] ?? null;
                $title = trim((string) ($section['title'] ?? '')) ?: 'Untitled section';
                $storedSections[$sectionKey] = DocumentSection::create([
                    'document_processing_run_id' => $run->id,
                    'parent_id' => $parentKey ? ($storedSections[$parentKey]->id ?? null) : null,
                    'section_key' => $sectionKey,
                    'level' => max(1, (int) ($section['level'] ?? 1)),
                    'order_index' => max(1, (int) ($section['order_index'] ?? count($storedSections) + 1)),
                    'title' => self::fit($title, 255),
                    'normalized_title' => self::fit(mb_strtolower($title), 255),
                    'source_locator' => self::fit($section['source_locator'] ?? null, 160),
                    'page_start' => isset($section['page_start']) ? (int) $section['page_start'] : null,
                    'page_end' => isset($section['page_end']) ? (int) $section['page_end'] : null,
                    'detection_source' => (string) ($section['detection_source'] ?? 'inferred_heading'),
                    'confidence' => (float) ($section['confidence'] ?? 0.5),
                    'content_word_count' => isset($section['content_word_count']) ? (int) $section['content_word_count'] : null,
                    'summary' => isset($section['summary']) ? (string) $section['summary'] : null,
                    'summary_hash' => isset($section['summary_hash']) ? (string) $section['summary_hash'] : null,
                    'summary_source' => isset($section['summary_source']) ? self::fit($section['summary_source'], 16) : null,
                    'summary_key_points' => is_array($section['summary_key_points'] ?? null) ? $section['summary_key_points'] : null,
                    'summary_vector_id' => isset($section['summary_vector_id']) ? self::fit($section['summary_vector_id'], 191) : null,
                ]);
            }

            foreach ($chunks as $chunk) {
                $sectionKey = $chunk['section_key'] ?? null;
                $storedChunk = DocumentChunk::create([
                    'document_processing_run_id' => $run->id,
                    'document_section_id' => $sectionKey ? ($storedSections[$sectionKey]->id ?? null) : null,
                    'chunk_index' => (int) $chunk['chunk_index'],
                    'content' => (string) $chunk['content'],
                    'source_locator' => self::fit($chunk['source_locator'] ?? null, 160),
                    'source_start' => self::fit($chunk['source_start'] ?? null, 160),
                    'source_end' => self::fit($chunk['source_end'] ?? null, 160),
                    'page_start' => isset($chunk['page_start']) ? (int) $chunk['page_start'] : null,
                    'page_end' => isset($chunk['page_end']) ? (int) $chunk['page_end'] : null,
                    'section_title' => self::fit($chunk['section_title'] ?? null, 255),
                    'heading_path' => $chunk['heading_path'] ?? null,
                    'chunking_strategy' => $chunk['chunking_strategy'] ?? null,
                    'node_type' => isset($chunk['node_type']) ? self::fit($chunk['node_type'], 32) : null,
                    'token_estimate' => isset($chunk['token_estimate']) ? (int) $chunk['token_estimate'] : null,
                    'content_hash' => (string) $chunk['content_hash'],
                ]);
                DocumentVectorReference::create([
                    'document_chunk_id' => $storedChunk->id,
                    'provider' => 'chromadb',
                    'embedding_model' => (string) ($payload['embedding_model'] ?? config('rag.embedding_model')),
                    'collection' => (string) ($payload['vector_store']['collection'] ?? 'flts_document_chunks'),
                    'vector_id' => (string) $chunk['vector_id'],
                    'dimensions' => (int) ($chunk['dimensions'] ?? 768),
                ]);
            }

            $run->update(['status' => 'processed', 'stage' => 'completed', 'finished_at' => now()]);
            $document->update([
                'processing_status' => 'processed', 'processing_error' => null,
                'processed_at' => now(),
            ]);
        });
    }

    /**
     * Cắt ngắn chuỗi theo độ dài tối đa của cột để tránh lỗi tràn độ dài khi lưu tiêu đề hoặc vị trí nguồn.
     */
    private static function fit(mixed $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = (string) $value;
        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)).'…' : $text;
    }

    /**
     * Cập nhật trạng thái thất bại cho lần chạy và tài liệu khi job xử lý gặp lỗi không thể phục hồi.
     */
    public function failed(Throwable $exception): void
    {
        $run = DocumentProcessingRun::with('document')->find($this->runId);
        if (!$run) {
            return;
        }

        $run->update([
            'status' => 'failed', 'stage' => 'failed', 'finished_at' => now(),
            // Queue/provider exceptions remain in logs; the persisted run must stay safe to return to a Lecturer.
            'error_detail' => ['code' => 'PROCESSING_FAILED', 'message' => 'Chưa thể hoàn tất xử lý tài liệu.', 'retryable' => true],
        ]);
        if ($run->document && $run->document->latest_processing_run_id === $run->id) {
            $run->document->update([
                'processing_status' => 'failed',
                'processing_error' => 'Xử lý tài liệu thất bại. Bạn có thể xử lý lại tài liệu này.',
            ]);
        }
    }
}
