<?php

namespace Tests\Feature;

use App\Jobs\GenerateFlashcardLearningObject;
use App\Jobs\GenerateMindmapLearningObject;
use App\Jobs\GenerateQuizLearningObject;
use App\Jobs\GenerateSlideLearningObject;
use App\Models\Course;
use App\Models\LearningObject;
use App\Models\TeachingDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** S1: off-topic requests are refused by Laravel itself, whatever path queues generation. */
class TopicGuardApiTest extends TestCase
{
    use RefreshDatabase;

    private const OFF_TOPIC_REASON = 'Tài liệu Triết học Mác-Lênin không đề cập chủ đề này; tài liệu bàn về vật chất, ý thức và phép biện chứng.';

    public static function offTopicCreations(): array
    {
        return [
            'quiz, everyday statement' => ['quizzes', 'Bố mày là siêu nhân', ['question_count' => 5, 'top_k' => 8], GenerateQuizLearningObject::class],
            'quiz, cooking' => ['quizzes', 'Công thức nấu ăn ngon', ['question_count' => 5], GenerateQuizLearningObject::class],
            'flashcard' => ['flashcards', 'Công thức nấu ăn ngon', ['card_count' => 8], GenerateFlashcardLearningObject::class],
            'mindmap' => ['mindmaps', 'Bố mày là siêu nhân', ['depth' => 3], GenerateMindmapLearningObject::class],
            'slides' => ['slides', 'Công thức nấu ăn ngon', ['slide_count' => 6], GenerateSlideLearningObject::class],
        ];
    }

    #[DataProvider('offTopicCreations')]
    public function test_direct_api_creation_of_off_topic_material_is_rejected_in_vietnamese(
        string $endpoint, string $topic, array $extra, string $job,
    ): void {
        [$course, $document, $token] = $this->fixture();
        Queue::fake();
        $this->fakePreview('none', self::OFF_TOPIC_REASON);

        $response = $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/{$endpoint}", [
            'topic' => $topic, 'difficulty' => 'medium', 'document_ids' => [$document->id],
            'request_id' => (string) Str::uuid(), ...$extra,
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('code', 'TOPIC_NOT_IN_SOURCE')
            ->assertJsonPath('topic_supported', 'none')
            ->assertJsonPath('reason', self::OFF_TOPIC_REASON);
        $this->assertStringStartsWith('Chủ đề không nằm trong tài liệu nguồn đã chọn', $response->json('message'));
        $this->assertStringContainsString(self::OFF_TOPIC_REASON, $response->json('message'));
        $this->assertDatabaseCount('learning_objects', 0);
        $this->assertDatabaseCount('learning_object_generation_runs', 0);
        Queue::assertNotPushed($job);
        Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/internal/v1/retrieval/source-preview')
            && $request['topic'] === $topic && $request['document_ids'] === [$document->id]);
        Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url(), '/generat'));
    }

    public function test_on_topic_creation_is_still_queued_and_sends_the_generation_scope_to_the_check(): void
    {
        [$course, $document, $token] = $this->fixture();
        Queue::fake();
        $this->fakePreview('full', 'Tài liệu trình bày trực tiếp mối quan hệ giữa vật chất và ý thức.');

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/slides", [
            'topic' => 'Mối quan hệ giữa vật chất và ý thức', 'difficulty' => 'medium', 'slide_count' => 6,
            'document_ids' => [$document->id], 'top_k' => 9, 'max_pages' => 4, 'scope_mode' => 'whole_document',
            'request_id' => (string) Str::uuid(),
        ])->assertAccepted()->assertJsonPath('learning_object.generation.status', 'queued');

        Queue::assertPushed(GenerateSlideLearningObject::class);
        Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/internal/v1/retrieval/source-preview')
            && $request['learning_object_type'] === 'slide' && $request['requested_count'] === 6
            && $request['top_k'] === 9 && $request['max_pages'] === 4 && $request['scope_mode'] === 'whole_document');
    }

    public function test_partial_topic_is_allowed(): void
    {
        [$course, $document, $token] = $this->fixture();
        Queue::fake();
        $this->fakePreview('partial', 'Tài liệu chỉ nhắc ngắn gọn đến chủ đề này.', 'limited');

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/quizzes", [
            'topic' => 'Hình thái kinh tế - xã hội', 'difficulty' => 'easy', 'question_count' => 3,
            'document_ids' => [$document->id], 'request_id' => (string) Str::uuid(),
        ])->assertAccepted();
        Queue::assertPushed(GenerateQuizLearningObject::class);
    }

    public function test_regenerate_with_an_off_topic_topic_is_rejected_and_on_topic_is_queued(): void
    {
        [$course, $document, $token, $lecturer] = $this->fixture();
        $object = $this->generatedFlashcards($course, $lecturer, 'Vật chất và ý thức', $document->id);
        Queue::fake();
        $this->fakePreviewByTopic(['Công thức nấu ăn ngon' => 'none']);

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/regenerate", [
            'request_id' => (string) Str::uuid(), 'topic' => 'Công thức nấu ăn ngon',
        ])->assertUnprocessable()->assertJsonPath('code', 'TOPIC_NOT_IN_SOURCE');
        $this->assertSame(0, $object->generationRuns()->count());
        Queue::assertNothingPushed();

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/regenerate", [
            'request_id' => (string) Str::uuid(), 'topic' => 'Phép biện chứng duy vật',
        ])->assertAccepted();
        Queue::assertPushed(GenerateFlashcardLearningObject::class);
    }

    public function test_regenerate_rechecks_the_stored_topic_when_none_is_supplied(): void
    {
        [$course, $document, $token, $lecturer] = $this->fixture();
        $object = $this->generatedFlashcards($course, $lecturer, 'Bố mày là siêu nhân', $document->id);
        Queue::fake();
        $this->fakePreview('none', self::OFF_TOPIC_REASON);

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/regenerate", [
            'request_id' => (string) Str::uuid(),
        ])->assertUnprocessable()->assertJsonPath('code', 'TOPIC_NOT_IN_SOURCE');
        Queue::assertNothingPushed();
    }

    public function test_retry_of_a_failed_off_topic_generation_is_rejected(): void
    {
        [$course, $document, $token, $lecturer] = $this->fixture();
        Queue::fake();
        $object = LearningObject::create([
            'course_id' => $course->id, 'type' => 'quiz', 'title' => 'Quiz: Bố mày là siêu nhân',
            'status' => 'draft', 'created_by' => $lecturer->id,
        ]);
        $object->generationRuns()->create([
            'request_id' => (string) Str::uuid(), 'attempt_number' => 1, 'status' => 'failed',
            'generation_params' => ['topic' => 'Bố mày là siêu nhân', 'difficulty' => 'medium', 'question_count' => 5, 'document_ids' => [$document->id], 'top_k' => 8],
            'error_code' => 'NO_CONTEXT', 'error_message' => 'Không tìm thấy đủ nội dung phù hợp trong tài liệu đã chọn.',
        ]);
        $this->fakePreview('none', self::OFF_TOPIC_REASON);

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/generation-runs/retry")
            ->assertUnprocessable()->assertJsonPath('code', 'TOPIC_NOT_IN_SOURCE');
        $this->assertSame(1, $object->generationRuns()->count());
        Queue::assertNothingPushed();
    }

    public function test_source_check_verdict_is_reused_so_gemini_is_not_asked_twice(): void
    {
        [$course, $document, $token] = $this->fixture();
        Queue::fake();
        $this->fakePreview('none', self::OFF_TOPIC_REASON);

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/source-preview", [
            'topic' => 'Công thức  nấu ăn ngon', 'learning_object_type' => 'quiz', 'requested_count' => 5,
            'document_ids' => [$document->id], 'top_k' => 8,
        ])->assertOk()->assertJsonPath('topic_supported', 'none');

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/quizzes", [
            'topic' => 'công thức nấu ăn ngon', 'difficulty' => 'medium', 'question_count' => 5,
            'document_ids' => [$document->id], 'request_id' => (string) Str::uuid(),
        ])->assertUnprocessable()->assertJsonPath('code', 'TOPIC_NOT_IN_SOURCE');

        Http::assertSentCount(1);
    }

    public function test_guard_fails_closed_when_the_ai_service_cannot_check_the_topic(): void
    {
        [$course, $document, $token] = $this->fixture();
        Queue::fake();
        Http::fake(['*' => Http::response(['detail' => ['code' => 'TOPIC_CHECK_UNAVAILABLE', 'message' => 'provider detail']], 503)]);

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/quizzes", [
            'topic' => 'Phép biện chứng duy vật', 'difficulty' => 'medium', 'question_count' => 5,
            'document_ids' => [$document->id], 'request_id' => (string) Str::uuid(),
        ])->assertStatus(503)
            ->assertJsonPath('code', 'TOPIC_CHECK_UNAVAILABLE')
            ->assertJsonPath('message', 'Chưa kiểm tra được chủ đề với tài liệu nguồn lúc này. Vui lòng thử lại sau.')
            ->assertJsonMissing(['provider detail']);
        $this->assertDatabaseCount('learning_objects', 0);
        Queue::assertNothingPushed();
    }

    public function test_guard_reports_rate_limit_in_vietnamese(): void
    {
        [$course, $document, $token] = $this->fixture();
        Queue::fake();
        Http::fake(['*' => Http::response(['detail' => ['code' => 'GEMINI_RATE_LIMITED']], 429)]);

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/mindmaps", [
            'topic' => 'Phép biện chứng duy vật', 'difficulty' => 'medium', 'depth' => 3,
            'document_ids' => [$document->id], 'request_id' => (string) Str::uuid(),
        ])->assertStatus(429)->assertJsonPath('message', 'Chưa kiểm tra được chủ đề vì dịch vụ AI đang bận. Vui lòng thử lại sau ít phút.');
        Queue::assertNothingPushed();
    }

    private function fixture(): array
    {
        $lecturer = User::create(['name' => 'Guard lecturer', 'email' => 'guard@flts.test', 'password' => bcrypt('Password123!'), 'role' => 'lecturer']);
        $course = Course::create(['lecturer_id' => $lecturer->id, 'name' => 'Triết học Mác-Lênin', 'code' => 'PHI-150']);
        $document = TeachingDocument::create([
            'course_id' => $course->id, 'uploaded_by' => $lecturer->id,
            'original_name' => 'triet-hoc.pdf', 'stored_path' => 'documents/triet-hoc.pdf',
            'mime_type' => 'application/pdf', 'extension' => 'pdf', 'size_bytes' => 100,
            'processing_status' => 'processed',
        ]);
        $lecturer->update(['api_token_hash' => hash('sha256', 'guard-token')]);
        return [$course, $document, 'guard-token', $lecturer];
    }

    private function generatedFlashcards(Course $course, User $lecturer, string $topic, int $documentId): LearningObject
    {
        $object = LearningObject::create([
            'course_id' => $course->id, 'type' => 'flashcard', 'title' => "Flashcard: {$topic}",
            'status' => 'draft', 'created_by' => $lecturer->id,
        ]);
        $object->versions()->create([
            'version_number' => 1, 'title' => $object->title,
            'content_payload' => ['cards' => [['id' => 1, 'front' => 'Q', 'back' => 'A', 'hint' => '', 'citations' => [['vector_id' => '1:1:0']]]]],
            'generation_params' => ['topic' => $topic, 'difficulty' => 'medium', 'card_count' => 5, 'document_ids' => [$documentId], 'top_k' => 10, 'max_pages' => 5, 'scope_mode' => 'topic'],
            'change_type' => 'generated', 'created_by' => $lecturer->id,
        ]);
        return $object;
    }

    private function fakePreview(string $supported, string $reason, ?string $assessment = null): void
    {
        Http::fake(['*/internal/v1/retrieval/source-preview' => Http::response($this->previewBody($supported, $reason, $assessment), 200)]);
    }

    private function fakePreviewByTopic(array $verdicts): void
    {
        Http::fake(['*/internal/v1/retrieval/source-preview' => function (HttpRequest $request) use ($verdicts) {
            $supported = $verdicts[$request['topic']] ?? 'full';
            return Http::response($this->previewBody($supported, $supported === 'none' ? self::OFF_TOPIC_REASON : 'Tài liệu có nội dung này.'), 200);
        }]);
    }

    private function previewBody(string $supported, string $reason, ?string $assessment = null): array
    {
        return [
            'assessment' => $assessment ?? ($supported === 'none' ? 'insufficient' : 'sufficient'),
            'message' => $reason,
            'topic_supported' => $supported,
            'topic_reason' => $reason,
            'topic_check' => ['method' => 'llm', 'best_similarity' => 0.61, 'min_similarity' => 0.5],
            'suggested_max_output' => $supported === 'none' ? 0 : 5,
            'requested_count' => 5,
            'match_count' => 1,
            'usable_match_count' => 1,
            'document_count' => 1,
            'source_locator_count' => 1,
            'matches' => [],
            'retrieval' => ['query' => 'x', 'top_k' => 8, 'max_pages' => null, 'embedding_model' => 'gemini-embedding-2', 'collection' => 'c', 'scope_mode' => 'topic', 'total_scope_chunks' => 1],
        ];
    }
}
