<?php

namespace Tests\Feature;

use App\Jobs\ProcessTeachingDocument;
use App\Models\Course;
use App\Models\DocumentProcessingRun;
use App\Models\DocumentSection;
use App\Models\TeachingDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SprintTwoRagApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_course_owner_can_queue_a_document_processing_run(): void
    {
        Queue::fake();
        [$lecturer, $course, $document, $token] = $this->ownedDocument();

        $this->withToken($token)->postJson("/api/courses/{$course->id}/documents/{$document->id}/processing-runs")
            ->assertStatus(202)
            ->assertJsonPath('run.status', 'queued')
            ->assertJsonPath('run.stage', 'queued');

        $this->assertDatabaseHas('document_processing_runs', ['teaching_document_id' => $document->id, 'requested_by' => $lecturer->id, 'attempt_number' => 1, 'status' => 'queued']);
        $this->assertDatabaseHas('teaching_documents', ['id' => $document->id, 'processing_status' => 'processing']);
        Queue::assertPushed(ProcessTeachingDocument::class);
    }

    public function test_non_owner_cannot_queue_or_read_processing_details(): void
    {
        Queue::fake();
        [, $course, $document] = $this->ownedDocument();
        $other = User::create(['name' => 'Other', 'email' => 'other@test.dev', 'password' => bcrypt('Password123!'), 'role' => 'lecturer']);
        $token = 'other-token';
        $other->update(['api_token_hash' => hash('sha256', $token)]);

        $this->withToken($token)->postJson("/api/courses/{$course->id}/documents/{$document->id}/processing-runs")->assertForbidden();
        $this->withToken($token)->getJson("/api/courses/{$course->id}/documents/{$document->id}/processing")->assertForbidden();
        Queue::assertNothingPushed();
    }

    public function test_only_failed_document_can_be_retried(): void
    {
        Queue::fake();
        [, $course, $document, $token] = $this->ownedDocument();
        $this->withToken($token)->postJson("/api/courses/{$course->id}/documents/{$document->id}/processing-runs/retry")->assertUnprocessable();

        $document->update(['processing_status' => 'failed']);
        DocumentProcessingRun::create(['teaching_document_id' => $document->id, 'requested_by' => $document->uploaded_by, 'attempt_number' => 1, 'status' => 'failed', 'stage' => 'failed']);
        Http::fake(['*' => Http::response(['document_id' => $document->id, 'active' => false, 'processing_run_id' => null], 200)]);
        $this->withToken($token)->postJson("/api/courses/{$course->id}/documents/{$document->id}/processing-runs/retry")
            ->assertStatus(202)->assertJsonPath('run.attempt_number', 2);
    }

    public function test_retry_does_not_create_a_run_while_fastapi_still_owns_the_document_lock(): void
    {
        Queue::fake();
        [, $course, $document, $token] = $this->ownedDocument();
        $document->update(['processing_status' => 'failed']);
        $existingRun = DocumentProcessingRun::create([
            'teaching_document_id' => $document->id, 'requested_by' => $document->uploaded_by,
            'attempt_number' => 1, 'status' => 'failed', 'stage' => 'failed',
        ]);
        Http::fake(['*' => Http::response([
            'document_id' => $document->id, 'active' => true, 'processing_run_id' => $existingRun->id,
        ], 200)]);

        $this->withToken($token)
            ->postJson("/api/courses/{$course->id}/documents/{$document->id}/processing-runs/retry")
            ->assertStatus(409)
            ->assertJsonPath('message', 'The previous AI processing request is still finishing. Please wait before retrying.');

        $this->assertSame(1, $document->processingRuns()->count());
        Queue::assertNothingPushed();
    }

    public function test_processing_job_persists_a_successful_fastapi_result_with_vector_model_metadata(): void
    {
        [$lecturer, , $document] = $this->ownedDocument();
        $run = DocumentProcessingRun::create([
            'teaching_document_id' => $document->id, 'requested_by' => $lecturer->id,
            'attempt_number' => 1, 'status' => 'queued', 'stage' => 'queued',
        ]);
        $document->update(['latest_processing_run_id' => $run->id, 'processing_status' => 'processing']);
        $path = storage_path('app/'.$document->stored_path);
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, 'source document content');

        Http::fake([
            '*' => Http::response([
                'embedding_model' => 'text-embedding-004',
                'extraction' => ['normalized_text' => 'Extracted chapter text', 'character_count' => 22, 'page_count' => 1, 'metadata' => ['parser' => 'pypdf', 'structure_source' => 'pdf_bookmark']],
                'sections' => [[
                    'section_key' => 'section-0001', 'parent_key' => null, 'level' => 1,
                    'order_index' => 1, 'title' => 'Chapter one', 'source_locator' => 'page 1',
                    'page_start' => 1, 'page_end' => 1, 'detection_source' => 'pdf_bookmark', 'confidence' => .98,
                ]],
                'chunks' => [[
                    'chunk_index' => 0, 'content' => 'Extracted chapter text', 'source_locator' => 'page 1',
                    'section_key' => 'section-0001', 'section_title' => 'Chapter one', 'heading_path' => ['Chapter one'],
                    'token_estimate' => 4, 'content_hash' => str_repeat('a', 64), 'vector_id' => '1:1:0', 'dimensions' => 768,
                ]],
                'vector_store' => ['provider' => 'chromadb', 'collection' => 'flts_document_chunks'],
                'ingestion' => [
                    'checkpoint_id' => str_repeat('b', 64), 'staging_collection' => 'flts_document_chunks_staging',
                    'total_chunks' => 1, 'reused_chunks' => 0, 'embedded_chunks' => 1,
                ],
            ], 200),
        ]);

        try {
            (new ProcessTeachingDocument($run->id))->handle(app(\App\Services\RagService::class));
        } finally {
            @unlink($path);
        }

        $this->assertDatabaseHas('document_processing_runs', ['id' => $run->id, 'status' => 'processed', 'stage' => 'completed']);
        $this->assertDatabaseHas('document_extractions', ['document_processing_run_id' => $run->id, 'character_count' => 22]);
        $this->assertDatabaseHas('document_sections', ['document_processing_run_id' => $run->id, 'title' => 'Chapter one']);
        $this->assertDatabaseHas('document_chunks', ['document_processing_run_id' => $run->id, 'source_locator' => 'page 1']);
        $this->assertNotNull($run->fresh()->chunks()->firstOrFail()->document_section_id);
        $this->assertDatabaseHas('document_vector_references', ['vector_id' => '1:1:0', 'embedding_model' => 'text-embedding-004', 'dimensions' => 768]);
        $this->assertSame(1, $run->fresh()->pipeline_config['ingestion_checkpoint']['embedded_chunks']);
        $this->assertSame('pdf_bookmark', $run->fresh()->pipeline_config['document_structure']['source']);
        Http::assertSent(function ($request) {
            $contentType = $request->header('Content-Type');
            return $request->method() === 'POST'
                && str_ends_with($request->url(), '/internal/v1/documents/process')
                && is_array($contentType)
                && isset($contentType[0])
                && str_starts_with($contentType[0], 'multipart/form-data;');
        });
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_ends_with($request->url(), '/internal/v1/documents/'.$document->id.'/processing-runs/'.$run->id.'/finalize/'.str_repeat('b', 64)));
    }

    public function test_processing_job_persists_hierarchical_sections_summaries_and_child_chunks(): void
    {
        [$lecturer, , $document] = $this->ownedDocument();
        $run = DocumentProcessingRun::create([
            'teaching_document_id' => $document->id, 'requested_by' => $lecturer->id,
            'attempt_number' => 1, 'status' => 'queued', 'stage' => 'queued',
        ]);
        $document->update(['latest_processing_run_id' => $run->id, 'processing_status' => 'processing']);
        $path = storage_path('app/'.$document->stored_path);
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, 'source document content');
        $keyPoints = [['text' => 'Vật chất có trước ý thức.', 'vector_ids' => ['1:'.$run->id.':1']]];

        Http::fake([
            '*' => Http::response([
                'embedding_model' => 'gemini-embedding-2',
                'extraction' => ['normalized_text' => 'Text', 'character_count' => 4, 'page_count' => 2, 'metadata' => [
                    'parser' => 'pypdf', 'structure_source' => 'pdf_bookmark',
                    'bookmark_quality' => ['decision' => 'accepted', 'reasons' => [], 'original_count' => 4, 'kept_count' => 2],
                ]],
                'sections' => [[
                    'section_key' => 'section-0001', 'parent_key' => null, 'level' => 1, 'order_index' => 1,
                    'title' => 'CHƯƠNG 2', 'source_locator' => 'page 1', 'page_start' => 1, 'page_end' => 2,
                    'detection_source' => 'pdf_bookmark', 'confidence' => .98, 'content_word_count' => 40,
                    'summary' => 'Tóm tắt chương.', 'summary_hash' => str_repeat('c', 64), 'summary_source' => 'children',
                    'summary_key_points' => [], 'summary_vector_id' => '1:'.$run->id.':s:1',
                ], [
                    'section_key' => 'section-0002', 'parent_key' => 'section-0001', 'level' => 2, 'order_index' => 2,
                    'title' => 'I. Vật chất', 'source_locator' => 'page 2', 'page_start' => 2, 'page_end' => 2,
                    'detection_source' => 'pdf_bookmark', 'confidence' => .98, 'content_word_count' => 300,
                    'summary' => 'Tóm tắt mục vật chất.', 'summary_hash' => str_repeat('d', 64), 'summary_source' => 'text',
                    'summary_key_points' => $keyPoints, 'summary_vector_id' => '1:'.$run->id.':s:2',
                ]],
                'chunks' => [[
                    'chunk_index' => 0, 'content' => 'Section: CHƯƠNG 2\n\nMở đầu', 'source_locator' => 'page 1',
                    'section_key' => 'section-0001', 'section_title' => 'CHƯƠNG 2', 'heading_path' => ['CHƯƠNG 2'],
                    'chunking_strategy' => 'hierarchical-child-v1', 'node_type' => 'child', 'section_order' => 1,
                    'token_estimate' => 4, 'content_hash' => str_repeat('a', 64), 'vector_id' => '1:'.$run->id.':0', 'dimensions' => 768,
                ], [
                    'chunk_index' => 1, 'content' => 'Section: CHƯƠNG 2 > I. Vật chất\n\nVật chất có trước.', 'source_locator' => 'page 2',
                    'section_key' => 'section-0002', 'section_title' => 'I. Vật chất', 'heading_path' => ['CHƯƠNG 2', 'I. Vật chất'],
                    'chunking_strategy' => 'hierarchical-child-v1', 'node_type' => 'child', 'section_order' => 2,
                    'token_estimate' => 4, 'content_hash' => str_repeat('e', 64), 'vector_id' => '1:'.$run->id.':1', 'dimensions' => 768,
                ]],
                'vector_store' => ['provider' => 'chromadb', 'collection' => 'flts_document_chunks'],
                'ingestion' => [
                    'checkpoint_id' => str_repeat('b', 64), 'staging_collection' => 'flts_document_chunks_staging',
                    'total_chunks' => 2, 'reused_chunks' => 0, 'embedded_chunks' => 4, 'chunking_mode' => 'hierarchical',
                    'summary_count' => 2, 'summary_generated' => 2, 'summary_cached' => 0, 'total_vectors' => 4,
                    'provider_usage' => ['generation_calls' => 2, 'embedding_items' => 4],
                ],
            ], 200),
        ]);

        try {
            (new ProcessTeachingDocument($run->id))->handle(app(\App\Services\RagService::class));
        } finally {
            @unlink($path);
        }

        $run->refresh();
        $this->assertSame('processed', $run->status);
        $chapter = DocumentSection::where('document_processing_run_id', $run->id)->where('section_key', 'section-0001')->firstOrFail();
        $subsection = DocumentSection::where('document_processing_run_id', $run->id)->where('section_key', 'section-0002')->firstOrFail();
        $this->assertSame($chapter->id, $subsection->parent_id);
        $this->assertSame('Tóm tắt mục vật chất.', $subsection->summary);
        $this->assertSame(str_repeat('d', 64), $subsection->summary_hash);
        $this->assertSame($keyPoints, $subsection->summary_key_points);
        $this->assertSame('1:'.$run->id.':s:2', $subsection->summary_vector_id);
        $this->assertSame(300, $subsection->content_word_count);
        $child = $run->chunks()->where('chunk_index', 1)->firstOrFail();
        $this->assertSame('child', $child->node_type);
        $this->assertSame($subsection->id, $child->document_section_id);
        // Chroma holds one vector per child plus one per section summary; MySQL can reconcile both.
        $this->assertSame(4, $run->chunks()->count() + DocumentSection::where('document_processing_run_id', $run->id)->whereNotNull('summary_vector_id')->count());
        $this->assertSame('hierarchical', $run->pipeline_config['hierarchical_chunking']['chunking_mode']);
        $this->assertSame(4, $run->pipeline_config['hierarchical_chunking']['total_vectors']);
        // The run label comes from the strategies ai-service returned, not a hard-coded placeholder.
        $this->assertSame('hierarchical-child-v1', $run->pipeline_config['chunking']);
        $this->assertSame('accepted', $run->pipeline_config['document_structure']['bookmark_quality']['decision']);
    }

    public function test_processing_job_trims_oversized_structure_labels_to_their_columns(): void
    {
        [$lecturer, , $document] = $this->ownedDocument();
        $run = DocumentProcessingRun::create([
            'teaching_document_id' => $document->id, 'requested_by' => $lecturer->id,
            'attempt_number' => 1, 'status' => 'queued', 'stage' => 'queued',
        ]);
        $document->update(['latest_processing_run_id' => $run->id, 'processing_status' => 'processing']);
        $path = storage_path('app/'.$document->stored_path);
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, 'source document content');
        // A misdetected heading: a whole Vietnamese paragraph promoted to a section title.
        $longTitle = str_repeat('Chủ nghĩa duy vật biện chứng ', 20);
        $longLocator = 'page 1 '.str_repeat('đoạn ', 60);

        Http::fake([
            '*' => Http::response([
                'embedding_model' => 'gemini-embedding-2',
                'extraction' => ['normalized_text' => 'Extracted text', 'character_count' => 14, 'page_count' => 1, 'metadata' => []],
                'sections' => [[
                    'section_key' => 'section-0001', 'parent_key' => null, 'level' => 1,
                    'order_index' => 1, 'title' => $longTitle, 'source_locator' => $longLocator,
                ]],
                'chunks' => [[
                    'chunk_index' => 0, 'content' => 'Extracted text', 'source_locator' => $longLocator,
                    'source_start' => $longLocator, 'source_end' => $longLocator,
                    'section_key' => 'section-0001', 'section_title' => $longTitle, 'heading_path' => [$longTitle],
                    'content_hash' => str_repeat('a', 64), 'vector_id' => '1:1:0', 'dimensions' => 768,
                ]],
                'vector_store' => ['provider' => 'chromadb', 'collection' => 'flts_document_chunks'],
            ], 200),
        ]);

        try {
            (new ProcessTeachingDocument($run->id))->handle(app(\App\Services\RagService::class));
        } finally {
            @unlink($path);
        }

        $this->assertDatabaseHas('document_processing_runs', ['id' => $run->id, 'status' => 'processed']);
        $section = $run->fresh()->sections()->firstOrFail();
        $chunk = $run->fresh()->chunks()->firstOrFail();
        $this->assertSame(255, mb_strlen($section->title));
        $this->assertStringStartsWith('Chủ nghĩa duy vật biện chứng', $section->title);
        $this->assertStringEndsWith('…', $section->title);
        $this->assertLessThanOrEqual(255, mb_strlen($section->normalized_title));
        $this->assertLessThanOrEqual(160, mb_strlen($section->source_locator));
        $this->assertLessThanOrEqual(255, mb_strlen($chunk->section_title));
        foreach (['source_locator', 'source_start', 'source_end'] as $column) {
            $this->assertLessThanOrEqual(160, mb_strlen($chunk->{$column}));
        }
    }

    public function test_terminal_job_failure_marks_the_latest_document_run_as_retryable(): void
    {
        [$lecturer, , $document] = $this->ownedDocument();
        $run = DocumentProcessingRun::create([
            'teaching_document_id' => $document->id, 'requested_by' => $lecturer->id,
            'attempt_number' => 1, 'status' => 'processing', 'stage' => 'embedding',
        ]);
        $document->update(['latest_processing_run_id' => $run->id, 'processing_status' => 'processing']);

        (new ProcessTeachingDocument($run->id))->failed(new \RuntimeException('Gemini is unavailable.'));

        $this->assertDatabaseHas('document_processing_runs', ['id' => $run->id, 'status' => 'failed', 'stage' => 'failed']);
        $this->assertDatabaseHas('teaching_documents', ['id' => $document->id, 'processing_status' => 'failed']);
        $this->assertSame('Processing failed. You can retry this document.', $document->fresh()->processing_error);
    }

    public function test_processing_document_cannot_be_deleted_while_its_job_may_still_write_vectors(): void
    {
        [, $course, $document, $token] = $this->ownedDocument();
        $document->update(['processing_status' => 'processing']);

        $this->withToken($token)->deleteJson("/api/courses/{$course->id}/documents/{$document->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'This document is currently being processed and cannot be deleted yet.');

        $this->assertDatabaseHas('teaching_documents', ['id' => $document->id]);
    }

    public function test_terminal_document_deletion_requires_vector_cleanup_first(): void
    {
        [, $course, $document, $token] = $this->ownedDocument();
        $document->update(['processing_status' => 'failed']);
        Http::fake(['*' => Http::response(['deleted' => true], 200)]);

        $this->withToken($token)->deleteJson("/api/courses/{$course->id}/documents/{$document->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Document deleted.');

        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_ends_with($request->url(), "/internal/v1/documents/{$document->id}/vectors"));
        $this->assertDatabaseMissing('teaching_documents', ['id' => $document->id]);
    }

    public function test_public_rag_errors_do_not_return_fastapi_diagnostics(): void
    {
        [, $course, , $token] = $this->ownedDocument();
        Http::fake(['*' => Http::response(['detail' => ['message' => 'internal host and provider detail']], 503)]);

        $this->withToken($token)->postJson("/api/courses/{$course->id}/retrieval-tests", ['query' => 'Find the source'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'RAG retrieval is temporarily unavailable.')
            ->assertJsonMissingPath('detail');
    }

    public function test_rate_limited_evidence_returns_a_safe_retryable_response(): void
    {
        [, $course, , $token] = $this->ownedDocument();
        Http::fake(['*' => Http::response(['detail' => ['code' => 'GEMINI_RATE_LIMITED', 'message' => 'provider quota detail']], 429)]);

        $this->withToken($token)->postJson("/api/courses/{$course->id}/evidence-prototypes", ['prompt' => 'Find the source'])
            ->assertStatus(429)
            ->assertJsonPath('message', 'Gemini is temporarily rate limited. Please retry shortly.')
            ->assertJsonMissingPath('detail');
    }

    private function ownedDocument(): array
    {
        $lecturer = User::create(['name' => 'Lecturer', 'email' => 'owner@test.dev', 'password' => bcrypt('Password123!'), 'role' => 'lecturer']);
        $course = Course::create(['lecturer_id' => $lecturer->id, 'name' => 'Course', 'code' => 'RAG-1']);
        $document = TeachingDocument::create([
            'course_id' => $course->id, 'uploaded_by' => $lecturer->id, 'original_name' => 'chapter.pdf',
            'stored_path' => 'documents/1/chapter.pdf', 'mime_type' => 'application/pdf', 'extension' => 'pdf',
            'size_bytes' => 100, 'processing_status' => 'uploaded_pending_processing',
        ]);
        $token = 'owner-token';
        $lecturer->update(['api_token_hash' => hash('sha256', $token)]);
        return [$lecturer, $course, $document, $token];
    }
}
