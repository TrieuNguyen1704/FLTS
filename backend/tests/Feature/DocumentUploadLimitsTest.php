<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\DocumentExtraction;
use App\Models\DocumentProcessingRun;
use App\Models\TeachingDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Session S7 + 8a: one configurable upload limit (config/documents.php) exposed to the SPA,
 * and the per-document page summary with pages that have no text layer.
 */
class DocumentUploadLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_endpoint_exposes_the_configured_limits(): void
    {
        [, , $token] = $this->ownerCourse();

        $this->withToken($token)->getJson('/api/settings/documents')->assertOk()->assertExactJson([
            'max_mb' => 50,
            'max_bytes' => 50 * 1024 * 1024,
            'extensions' => ['pdf', 'doc', 'docx'],
            'large_document_pages' => 300,
        ]);
        $this->flushHeaders()->getJson('/api/settings/documents')->assertUnauthorized();
    }

    public function test_a_file_under_the_limit_is_accepted_and_one_over_it_is_refused_with_the_number(): void
    {
        Storage::fake('local');
        [, $course, $token] = $this->ownerCourse();
        $route = "/api/courses/{$course->id}/documents";

        $this->withToken($token)->post($route, ['document' => UploadedFile::fake()->create('big-book.pdf', 45 * 1024, 'application/pdf')])
            ->assertCreated();
        $this->withToken($token)->postJson($route, ['document' => UploadedFile::fake()->create('too-big.pdf', 50 * 1024 + 1, 'application/pdf')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.document.0', 'Tệp vượt quá giới hạn tải lên 50 MB.');
    }

    public function test_the_limit_follows_configuration(): void
    {
        Storage::fake('local');
        config(['documents.max_mb' => 25, 'documents.max_kb' => 25 * 1024]);
        [, $course, $token] = $this->ownerCourse();

        $this->withToken($token)->getJson('/api/settings/documents')->assertJsonPath('max_mb', 25);
        $this->withToken($token)->postJson("/api/courses/{$course->id}/documents", ['document' => UploadedFile::fake()->create('mid.pdf', 30 * 1024, 'application/pdf')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.document.0', 'Tệp vượt quá giới hạn tải lên 25 MB.');
    }

    public function test_document_list_reports_pages_without_text(): void
    {
        [$owner, $course, $token] = $this->ownerCourse();
        $document = TeachingDocument::create([
            'course_id' => $course->id, 'uploaded_by' => $owner->id, 'original_name' => 'slides.pdf',
            'stored_path' => 'documents/slides.pdf', 'mime_type' => 'application/pdf', 'extension' => 'pdf',
            'size_bytes' => 100, 'processing_status' => 'processed',
        ]);
        $run = DocumentProcessingRun::create(['teaching_document_id' => $document->id, 'requested_by' => $owner->id, 'attempt_number' => 1, 'status' => 'completed', 'stage' => 'completed']);
        $document->update(['latest_processing_run_id' => $run->id]);
        DocumentExtraction::create([
            'document_processing_run_id' => $run->id, 'normalized_text' => 'x', 'character_count' => 1, 'page_count' => 40,
            'metadata' => ['total_pages' => 40, 'extracted_pages' => 40, 'text_pages' => 21, 'skipped_pages' => 12, 'skipped_page_numbers' => [3, 4, 5], 'ocr_pages' => 7, 'ocr_engine' => 'gemini-3.5-flash-lite'],
        ]);
        // A document processed before 8a has no page counts: null means unknown, not zero.
        $legacy = TeachingDocument::create([
            'course_id' => $course->id, 'uploaded_by' => $owner->id, 'original_name' => 'legacy.pdf',
            'stored_path' => 'documents/legacy.pdf', 'mime_type' => 'application/pdf', 'extension' => 'pdf',
            'size_bytes' => 100, 'processing_status' => 'processed',
        ]);
        $legacyRun = DocumentProcessingRun::create(['teaching_document_id' => $legacy->id, 'requested_by' => $owner->id, 'attempt_number' => 1, 'status' => 'completed', 'stage' => 'completed']);
        $legacy->update(['latest_processing_run_id' => $legacyRun->id]);
        DocumentExtraction::create(['document_processing_run_id' => $legacyRun->id, 'normalized_text' => 'x', 'character_count' => 1, 'page_count' => 10, 'metadata' => ['extracted_pages' => 10, 'total_pages' => 10]]);

        $documents = collect($this->withToken($token)->getJson("/api/courses/{$course->id}/documents")->assertOk()->json('documents'))->keyBy('original_name');

        $this->assertSame(['total_pages' => 40, 'extracted_pages' => 40, 'text_pages' => 21, 'skipped_pages' => 12, 'skipped_page_numbers' => [3, 4, 5], 'ocr_pages' => 7, 'chunk_count' => 0],
            $documents['slides.pdf']['extraction_summary']);
        $this->assertNull($documents['legacy.pdf']['extraction_summary']['skipped_pages']);
        $this->assertArrayNotHasKey('latest_processing_run', $documents['slides.pdf']);
    }

    private function ownerCourse(): array
    {
        $owner = User::create(['name' => 'Owner', 'email' => 's7-owner@flts.test', 'password' => Hash::make('Password123'), 'role' => 'lecturer']);
        $owner->update(['api_token_hash' => hash('sha256', 's7-owner-token')]);

        return [$owner, Course::create(['name' => 'S7', 'code' => 'S7', 'lecturer_id' => $owner->id]), 's7-owner-token'];
    }
}
