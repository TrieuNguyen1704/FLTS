<?php

namespace Tests\Feature;

use App\Jobs\GenerateQuizLearningObject;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\LearningObject;
use App\Models\TeachingDocument;
use App\Models\User;
use App\Services\RagService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\FakesTopicGuard;
use Tests\TestCase;

/**
 * Epic "Lớp học phần" C4: isolation matrix.
 *
 * Every learning object in the fixture belongs to section A. Each matrix cell is one test:
 * {course owner, other lecturer, student of A, student of B, student not in the course}
 * × {quiz attempt, flashcard study, flashcard test, mindmap, slide, source preview, analytics,
 *    learning event, section student list, create, regenerate, retry}.
 *
 * Expected codes: 403 when the actor may not use the route at all (wrong role, not the owner,
 * not enrolled); 404 when an enrolled student reaches an object of another section, so the
 * object's existence is not revealed.
 */
class ClassIsolationMatrixTest extends TestCase
{
    use RefreshDatabase;
    use FakesTopicGuard;

    private const ACTORS = ['owner', 'other_lecturer', 'student_a', 'student_b', 'outsider'];

    /** operation => expected status per actor, in ACTORS order. */
    private const MATRIX = [
        'quiz_attempt'      => [403, 403, 201, 404, 403],
        'flashcard_study'   => [403, 403, 200, 404, 403],
        'flashcard_test'    => [403, 403, 201, 404, 403],
        'mindmap_view'      => [200, 403, 200, 404, 403],
        'slide_view'        => [200, 403, 200, 404, 403],
        'source_preview'    => [200, 403, 403, 403, 403],
        'analytics'         => [200, 403, 403, 403, 403],
        'learning_event'    => [403, 403, 201, 404, 403],
        'section_students'  => [200, 403, 403, 403, 403],
        'create_quiz'       => [202, 403, 403, 403, 403],
        'regenerate_quiz'   => [202, 403, 403, 403, 403],
        'retry_generation'  => [202, 403, 403, 403, 403],
    ];

    private array $f = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSupportedTopic();
        $this->f = $this->fixture();
    }

    public static function matrix(): iterable
    {
        foreach (self::MATRIX as $operation => $expected) {
            foreach (self::ACTORS as $index => $actor) {
                yield "{$operation} × {$actor}" => [$operation, $actor, $expected[$index]];
            }
        }
    }

    #[DataProvider('matrix')]
    public function test_isolation_cell(string $operation, string $actor, int $expected): void
    {
        $response = $this->perform($operation, $this->f['tokens'][$actor]);

        $this->assertSame($expected, $response->status(), "{$operation} as {$actor}: ".$response->getContent());
    }

    public function test_the_matrix_covers_every_actor_and_operation(): void
    {
        $this->assertCount(60, iterator_to_array(self::matrix()));
    }

    private function perform(string $operation, string $token)
    {
        $course = $this->f['course'];
        $base = "/api/courses/{$course->id}/learning-objects";
        $request = $this->withToken($token);
        Queue::fake();

        return match ($operation) {
            'quiz_attempt' => $request->postJson("{$base}/{$this->f['quiz']->id}/quiz-attempts"),
            'flashcard_study' => $request->getJson("{$base}/{$this->f['flashcard']->id}/flashcard-study"),
            'flashcard_test' => $request->postJson("{$base}/{$this->f['flashcard']->id}/flashcard-tests", [
                'question_count' => 3, 'question_types' => ['multiple_choice'],
            ]),
            'mindmap_view' => $request->getJson("{$base}/{$this->f['mindmap']->id}"),
            'slide_view' => $request->getJson("{$base}/{$this->f['slide']->id}"),
            'source_preview' => $request->postJson("{$base}/source-preview", [
                'topic' => 'retrieval augmented generation', 'learning_object_type' => 'quiz',
                'requested_count' => 5, 'top_k' => 8, 'document_ids' => [$this->f['document']->id],
            ]),
            'analytics' => $request->getJson("/api/courses/{$course->id}/learning-analytics?class_section_id={$this->f['sectionA']->id}"),
            'learning_event' => $request->postJson("{$base}/{$this->f['mindmap']->id}/events", [
                'event_type' => 'learning_object_opened', 'request_id' => (string) Str::uuid(),
            ]),
            'section_students' => $request->getJson("/api/courses/{$course->id}/class-sections/{$this->f['sectionA']->id}/students"),
            'create_quiz' => $request->postJson("{$base}/quizzes", [
                'topic' => 'retrieval augmented generation', 'difficulty' => 'medium', 'question_count' => 3,
                'top_k' => 3, 'class_section_id' => $this->f['sectionA']->id, 'request_id' => (string) Str::uuid(),
            ]),
            'regenerate_quiz' => $request->postJson("{$base}/{$this->f['quiz']->id}/regenerate", [
                'request_id' => (string) Str::uuid(), 'difficulty' => 'hard',
            ]),
            'retry_generation' => $request->postJson("{$base}/{$this->f['failed']->id}/generation-runs/retry"),
        };
    }

    private function fixture(): array
    {
        $password = bcrypt('Password123');
        $owner = User::create(['name' => 'Owner', 'email' => 'c4-owner@flts.test', 'password' => $password, 'role' => 'lecturer']);
        $otherLecturer = User::create(['name' => 'Other lecturer', 'email' => 'c4-other@flts.test', 'password' => $password, 'role' => 'lecturer']);
        $studentA = User::create(['name' => 'Student A', 'email' => 'c4-a@flts.test', 'password' => $password, 'role' => 'student']);
        $studentB = User::create(['name' => 'Student B', 'email' => 'c4-b@flts.test', 'password' => $password, 'role' => 'student']);
        $outsider = User::create(['name' => 'Outsider', 'email' => 'c4-out@flts.test', 'password' => $password, 'role' => 'student']);

        $course = Course::create(['name' => 'Isolation', 'code' => 'C4', 'lecturer_id' => $owner->id]);
        $sectionA = $course->primarySection();
        $sectionB = $course->classSections()->create(['name' => 'Lớp B', 'code' => 'B']);
        $course->students()->attach($studentA->id, ['class_section_id' => $sectionA->id]);
        $course->students()->attach($studentB->id, ['class_section_id' => $sectionB->id]);
        // The other lecturer owns a course too, so "not the owner" is tested, not "no course at all".
        Course::create(['name' => 'Other', 'code' => 'OTH', 'lecturer_id' => $otherLecturer->id]);

        $document = TeachingDocument::create([
            'course_id' => $course->id, 'uploaded_by' => $owner->id, 'original_name' => 'source.pdf',
            'stored_path' => 'documents/source.pdf', 'mime_type' => 'application/pdf', 'extension' => 'pdf',
            'size_bytes' => 100, 'processing_status' => 'processed',
        ]);

        $tokens = [];
        foreach (['owner' => $owner, 'other_lecturer' => $otherLecturer, 'student_a' => $studentA, 'student_b' => $studentB, 'outsider' => $outsider] as $key => $user) {
            $tokens[$key] = "c4-token-{$key}";
            $user->update(['api_token_hash' => hash('sha256', $tokens[$key])]);
        }

        Http::fake([
            '*/internal/v1/retrieval/source-preview' => Http::response($this->previewResponse($document->id), 200),
            '*' => Http::response($this->generatedQuiz(), 200),
        ]);

        $f = compact('course', 'sectionA', 'sectionB', 'document', 'tokens');
        $f['quiz'] = $this->publishedQuiz($course, $sectionA, $tokens['owner']);
        $f['flashcard'] = $this->publishedVersioned($course, $sectionA, $owner, 'flashcard', ['cards' => collect(range(1, 4))->map(fn ($i) => [
            'id' => $i, 'card_uuid' => "c4-card-{$i}", 'front' => "Front {$i}", 'back' => "Back {$i}", 'hint' => '',
            'citations' => [['vector_id' => "v-{$i}", 'source_locator' => "Page {$i}"]],
        ])->all()]);
        $f['mindmap'] = $this->publishedVersioned($course, $sectionA, $owner, 'mindmap', ['root' => [
            'label' => 'Root', 'citations' => [['vector_id' => 'v-1', 'source_locator' => 'Page 1']],
            'children' => [['label' => 'Child', 'citations' => [['vector_id' => 'v-2', 'source_locator' => 'Page 2']], 'children' => []]],
        ]]);
        $f['slide'] = $this->publishedVersioned($course, $sectionA, $owner, 'slide', ['slides' => [[
            'title' => 'Slide 1', 'bullets' => ['Point'], 'speaker_notes' => 'Notes',
            'citations' => [['vector_id' => 'v-1', 'source_locator' => 'Page 1']],
        ]]]);
        // A draft whose only generation failed before producing content: the retry target.
        $f['failed'] = LearningObject::create([
            'course_id' => $course->id, 'class_section_id' => $sectionA->id, 'type' => 'mindmap',
            'title' => 'Failed map', 'status' => 'draft', 'created_by' => $owner->id,
        ]);
        $f['failed']->generationRuns()->create([
            'request_id' => (string) Str::uuid(), 'attempt_number' => 1, 'status' => 'failed',
            'generation_params' => ['topic' => 'retrieval augmented generation', 'difficulty' => 'medium', 'depth' => 3, 'document_ids' => [], 'top_k' => 10, 'max_pages' => 5, 'scope_mode' => 'topic'],
        ]);

        return $f;
    }

    private function publishedQuiz(Course $course, ClassSection $section, string $ownerToken): LearningObject
    {
        Queue::fake();
        $response = $this->withToken($ownerToken)->postJson("/api/courses/{$course->id}/learning-objects/quizzes", [
            'topic' => 'retrieval augmented generation', 'difficulty' => 'medium', 'question_count' => 3, 'top_k' => 3,
            'class_section_id' => $section->id, 'request_id' => (string) Str::uuid(),
        ])->assertAccepted();
        (new GenerateQuizLearningObject($response->json('learning_object.generation.id')))->handle(app(RagService::class));
        $object = LearningObject::findOrFail($response->json('learning_object.id'));
        $this->withToken($ownerToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/publish")->assertOk();

        return $object->fresh();
    }

    private function publishedVersioned(Course $course, ClassSection $section, User $owner, string $type, array $payload): LearningObject
    {
        $object = LearningObject::create([
            'course_id' => $course->id, 'class_section_id' => $section->id, 'type' => $type,
            'title' => ucfirst($type), 'status' => 'published', 'created_by' => $owner->id, 'published_at' => now(),
        ]);
        $version = $object->versions()->create([
            'version_number' => 1, 'title' => $object->title, 'content_payload' => $payload,
            'generation_params' => ['topic' => 'retrieval augmented generation', 'difficulty' => 'medium'],
            'change_type' => 'generated', 'created_by' => $owner->id,
        ]);
        $object->update(['published_version_id' => $version->id]);

        return $object->fresh();
    }

    private function generatedQuiz(): array
    {
        return [
            'quiz' => [
                'title' => 'Generated quiz', 'description' => 'Three grounded questions.',
                'questions' => collect(range(1, 3))->map(fn ($index) => [
                    'question' => "Question {$index}?", 'options' => ['A', 'B', 'C', 'D'], 'correct_index' => 0,
                    'explanation' => 'Supported by the source.',
                    'citations' => [['vector_id' => '5:14:0', 'source_locator' => 'page 5', 'document_id' => 5, 'document_name' => 'chapter.pdf']],
                ])->all(),
            ],
            'retrieval' => ['match_count' => 1],
            'generation_model' => 'gemini-2.5-flash',
        ];
    }

    private function previewResponse(int $documentId): array
    {
        return [
            'assessment' => 'sufficient', 'message' => 'Nguồn phù hợp với yêu cầu hiện tại.',
            'suggested_max_output' => 10, 'requested_count' => 5, 'match_count' => 1, 'usable_match_count' => 1,
            'document_count' => 1, 'source_locator_count' => 1, 'topic_supported' => 'full',
            'matches' => [[
                'vector_id' => 'source:1:0', 'excerpt' => 'Retrieval augmented generation', 'score' => 0.81,
                'relevance' => 'high', 'document_id' => $documentId, 'document_name' => 'source.pdf', 'source_locator' => 'Page 1',
            ]],
            'retrieval' => ['query' => 'rag', 'top_k' => 8, 'max_pages' => 5, 'embedding_model' => 'gemini-embedding-2', 'collection' => 'flts_document_chunks'],
        ];
    }
}
