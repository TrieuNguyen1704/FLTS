<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\TeachingDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LearningObjectSourcePreviewApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_preview_course_scoped_sources_without_generation(): void
    {
        [$lecturer, $course, $document, $token] = $this->courseFixture();
        Http::fake(['*' => Http::response($this->previewResponse($document->id), 200)]);

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/source-preview", [
            'topic' => 'vector space',
            'learning_object_type' => 'flashcard',
            'requested_count' => 8,
            'document_ids' => [$document->id],
            'top_k' => 10,
            'max_pages' => 5,
        ])->assertOk()
            ->assertJsonPath('assessment', 'sufficient')
            ->assertJsonPath('matches.0.document_id', $document->id)
            ->assertJsonPath('suggested_max_output', 10);

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/internal/v1/retrieval/source-preview')
            && $request['course_id'] === $course->id
            && $request['learning_object_type'] === 'flashcard'
            && $request['requested_count'] === 8
            && $request['document_ids'] === [$document->id]
            && $request['top_k'] === 10
            && $request['max_pages'] === 5);
        $this->assertSame($lecturer->id, $course->lecturer_id);
    }

    public function test_preview_rejects_unprocessed_or_foreign_documents(): void
    {
        [, $course, , $token] = $this->courseFixture();
        $foreignLecturer = User::create([
            'name' => 'Foreign lecturer', 'email' => 'foreign-preview@flts.test',
            'password' => bcrypt('Password123!'), 'role' => 'lecturer',
        ]);
        $foreignCourse = Course::create(['lecturer_id' => $foreignLecturer->id, 'name' => 'Foreign', 'code' => 'SRC-2']);
        $foreignDocument = TeachingDocument::create([
            'course_id' => $foreignCourse->id, 'uploaded_by' => $foreignLecturer->id,
            'original_name' => 'foreign.pdf', 'stored_path' => 'documents/foreign.pdf',
            'mime_type' => 'application/pdf', 'extension' => 'pdf', 'size_bytes' => 100,
            'processing_status' => 'processed',
        ]);

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/source-preview", [
            'topic' => 'vector space', 'learning_object_type' => 'quiz', 'requested_count' => 5,
            'document_ids' => [$foreignDocument->id], 'top_k' => 8,
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Every selected document must belong to this course and be processed.');

        Http::assertNothingSent();
    }

    public function test_preview_enforces_course_owner_and_hides_internal_errors(): void
    {
        [, $course, , $token] = $this->courseFixture();
        $other = User::create([
            'name' => 'Other lecturer', 'email' => 'other-preview@flts.test',
            'password' => bcrypt('Password123!'), 'role' => 'lecturer',
        ]);
        $otherToken = $this->tokenFor($other, 'other-preview-token');

        $this->withToken($otherToken)->postJson("/api/courses/{$course->id}/learning-objects/source-preview", [
            'topic' => 'vector space', 'learning_object_type' => 'quiz',
            'requested_count' => 5, 'top_k' => 8,
        ])->assertForbidden();

        Http::fake(['*' => Http::response(['detail' => ['message' => 'provider secret diagnostics']], 503)]);
        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/source-preview", [
            'topic' => 'vector space', 'learning_object_type' => 'quiz',
            'requested_count' => 5, 'top_k' => 8,
        ])->assertStatus(503)
            ->assertJsonPath('message', 'Hệ thống kiểm tra nguồn tạm thời không phản hồi. Vui lòng thử lại sau ít phút.')
            ->assertJsonMissingPath('detail');
    }

    public function test_source_preview_returns_503_in_vietnamese_when_ai_service_is_unreachable(): void
    {
        [, $course, , $token] = $this->courseFixture();
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect to ai port 8001'));

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/source-preview", [
            'topic' => 'vector space', 'learning_object_type' => 'quiz',
            'requested_count' => 5, 'top_k' => 8,
        ])->assertStatus(503)
            ->assertJsonPath('message', 'Hệ thống kiểm tra nguồn tạm thời không phản hồi. Vui lòng thử lại sau ít phút.')
            ->assertDontSee('cURL error', false);
    }

    private function courseFixture(): array
    {
        $lecturer = User::create([
            'name' => 'Preview lecturer', 'email' => 'preview@flts.test',
            'password' => bcrypt('Password123!'), 'role' => 'lecturer',
        ]);
        $course = Course::create(['lecturer_id' => $lecturer->id, 'name' => 'Preview Course', 'code' => 'SRC-1']);
        $document = TeachingDocument::create([
            'course_id' => $course->id, 'uploaded_by' => $lecturer->id,
            'original_name' => 'source.pdf', 'stored_path' => 'documents/source.pdf',
            'mime_type' => 'application/pdf', 'extension' => 'pdf', 'size_bytes' => 100,
            'processing_status' => 'processed',
        ]);
        $token = $this->tokenFor($lecturer, 'preview-owner-token');
        return [$lecturer, $course, $document, $token];
    }

    private function tokenFor(User $user, string $token): string
    {
        $user->update(['api_token_hash' => hash('sha256', $token)]);
        return $token;
    }

    private function previewResponse(int $documentId): array
    {
        return [
            'assessment' => 'sufficient',
            'message' => 'Nguồn phù hợp với yêu cầu hiện tại.',
            'suggested_max_output' => 10,
            'requested_count' => 8,
            'match_count' => 3,
            'usable_match_count' => 3,
            'document_count' => 1,
            'source_locator_count' => 2,
            'matches' => [[
                'vector_id' => 'source:1:0', 'excerpt' => 'Vector source excerpt',
                'score' => 0.81, 'relevance' => 'high', 'document_id' => $documentId,
                'document_name' => 'source.pdf', 'source_locator' => 'Page 1',
            ]],
            'retrieval' => [
                'query' => 'vector space', 'top_k' => 10, 'max_pages' => 5,
                'embedding_model' => 'gemini-embedding-2', 'collection' => 'flts_document_chunks',
            ],
        ];
    }
}
