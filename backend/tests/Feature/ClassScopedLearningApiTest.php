<?php

namespace Tests\Feature;

use App\Jobs\GenerateQuizLearningObject;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\LearningObject;
use App\Models\User;
use App\Services\RagService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\FakesTopicGuard;
use Tests\TestCase;

/**
 * Epic "Lớp học phần" C2: learning objects, student access and analytics are scoped to a section.
 * Section A is the primary section of the course; section B is a second class.
 */
class ClassScopedLearningApiTest extends TestCase
{
    use RefreshDatabase;
    use FakesTopicGuard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSupportedTopic();
    }

    public function test_lecturer_must_pick_a_section_of_the_course_when_the_course_has_several(): void
    {
        ['course' => $course, 'lecturerToken' => $token, 'sectionB' => $sectionB] = $this->classes();
        $foreign = Course::create(['name' => 'Foreign', 'code' => 'FOR', 'lecturer_id' => User::where('role', 'lecturer')->first()->id])->primarySection();
        Queue::fake();
        $payload = ['topic' => 'retrieval augmented generation', 'difficulty' => 'medium', 'question_count' => 3, 'top_k' => 3];

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/quizzes", $payload + ['request_id' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonPath('errors.class_section_id.0', 'Vui lòng chọn lớp học phần cho học liệu này.');
        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/quizzes", $payload + ['request_id' => (string) Str::uuid(), 'class_section_id' => $foreign->id])
            ->assertUnprocessable()->assertJsonPath('errors.class_section_id.0', 'Lớp học phần không thuộc khóa học này.');

        $this->withToken($token)->postJson("/api/courses/{$course->id}/learning-objects/quizzes", $payload + ['request_id' => (string) Str::uuid(), 'class_section_id' => $sectionB->id])
            ->assertAccepted()
            ->assertJsonPath('learning_object.class_section_id', $sectionB->id)
            ->assertJsonPath('learning_object.class_section.name', 'Lớp B');
    }

    public function test_students_only_list_open_and_take_learning_objects_of_their_own_section(): void
    {
        $c = $this->classes();
        $quizA = $this->publishedQuiz($c, $c['sectionA']);
        $quizB = $this->publishedQuiz($c, $c['sectionB']);
        $course = $c['course'];
        $base = "/api/courses/{$course->id}/learning-objects";

        $this->withToken($c['studentAToken'])->getJson($base)->assertOk()
            ->assertJsonCount(1, 'learning_objects')->assertJsonPath('learning_objects.0.id', $quizA->id);
        $this->withToken($c['studentBToken'])->getJson($base)->assertOk()
            ->assertJsonCount(1, 'learning_objects')->assertJsonPath('learning_objects.0.id', $quizB->id);

        // Another section's object answers exactly like a missing object.
        $this->withToken($c['studentAToken'])->getJson("{$base}/{$quizB->id}")->assertNotFound();
        $this->withToken($c['studentAToken'])->postJson("{$base}/{$quizB->id}/quiz-attempts")->assertNotFound();
        $this->withToken($c['studentAToken'])->getJson("{$base}/{$quizB->id}/quiz-attempts")->assertNotFound();
        $this->withToken($c['studentAToken'])->postJson("{$base}/{$quizB->id}/events", [
            'event_type' => 'learning_object_opened', 'request_id' => (string) Str::uuid(),
        ])->assertNotFound();

        $this->withToken($c['studentAToken'])->getJson("{$base}/{$quizA->id}")->assertOk();
        $this->withToken($c['studentAToken'])->postJson("{$base}/{$quizA->id}/events", [
            'event_type' => 'learning_object_opened', 'request_id' => (string) Str::uuid(),
        ])->assertCreated();
        $this->assertDatabaseHas('learning_events', ['learning_object_id' => $quizA->id, 'class_section_id' => $c['sectionA']->id]);

        // Lecturer list can be narrowed to one section.
        $this->withToken($c['lecturerToken'])->getJson("{$base}?class_section_id={$c['sectionB']->id}")->assertOk()
            ->assertJsonCount(1, 'learning_objects')->assertJsonPath('learning_objects.0.class_section.name', 'Lớp B');
        $this->withToken($c['lecturerToken'])->getJson($base)->assertOk()->assertJsonCount(2, 'learning_objects');

        // Student progress counts only the student's own section.
        $this->withToken($c['studentBToken'])->getJson('/api/student/progress')->assertOk()
            ->assertJsonPath('summary.published_learning_objects', 1)
            ->assertJsonPath('learning_objects.0.id', $quizB->id)
            ->assertJsonPath('courses.0.class_section.name', 'Lớp B');
    }

    public function test_analytics_never_mix_sections_and_compare_them_side_by_side(): void
    {
        $c = $this->classes();
        $quizA = $this->publishedQuiz($c, $c['sectionA']);
        $this->publishedQuiz($c, $c['sectionB']);
        $course = $c['course'];
        $this->takeQuiz($course, $quizA, $c['studentAToken']);
        $analytics = "/api/courses/{$course->id}/learning-analytics";

        $this->withToken($c['lecturerToken'])->getJson("{$analytics}?class_section_id={$c['sectionB']->id}")->assertOk()
            ->assertJsonPath('class_section.name', 'Lớp B')
            ->assertJsonPath('summary.enrolled_students', 1)
            ->assertJsonPath('summary.published_learning_objects', 1)
            ->assertJsonPath('summary.quiz_attempts', 0)
            ->assertJsonPath('summary.active_students', 0);
        $this->withToken($c['lecturerToken'])->getJson("{$analytics}?class_section_id={$c['sectionA']->id}")->assertOk()
            ->assertJsonPath('summary.quiz_attempts', 1)
            ->assertJsonPath('summary.active_students', 1);

        $rows = $this->withToken($c['lecturerToken'])->getJson("{$analytics}/class-sections")->assertOk()
            ->assertJsonCount(2, 'class_sections')->json('class_sections');
        $this->assertSame([1, 0], array_column($rows, 'quiz_attempts'));
        $this->assertSame([1, 1], array_column($rows, 'enrolled_students'));

        // The quiz result page measures participation against the quiz's own section.
        $this->withToken($c['lecturerToken'])->getJson("/api/courses/{$course->id}/learning-objects/{$quizA->id}/quiz-results")->assertOk()
            ->assertJsonPath('summary.enrolled_students', 1)
            ->assertJsonPath('quiz.class_section.name', 'Lớp A');
        $this->withToken($c['lecturerToken'])->getJson("{$analytics}/learning-objects/{$quizA->id}")->assertOk()
            ->assertJsonPath('summary.enrolled_students', 1)
            ->assertJsonCount(1, 'students');

        // Section filters belong to the route course; other lecturers stay out.
        $foreign = Course::create(['name' => 'Foreign', 'code' => 'FOR', 'lecturer_id' => $c['lecturer']->id])->primarySection();
        $this->withToken($c['lecturerToken'])->getJson("{$analytics}?class_section_id={$foreign->id}")->assertNotFound();
        $other = User::create(['name' => 'Other', 'email' => 'c2-other@flts.test', 'password' => bcrypt('Password123'), 'role' => 'lecturer']);
        $this->withToken($this->tokenFor($other, 'c2-other-token'))->getJson("{$analytics}/class-sections")->assertForbidden();
        $this->withToken('c2-other-token')->getJson("/api/courses/{$course->id}/learning-objects?class_section_id={$c['sectionA']->id}")->assertForbidden();
    }

    public function test_regenerate_keeps_the_learning_object_in_its_section(): void
    {
        $c = $this->classes();
        $quizB = $this->publishedQuiz($c, $c['sectionB']);
        Queue::fake();

        $this->withToken($c['lecturerToken'])->postJson("/api/courses/{$c['course']->id}/learning-objects/{$quizB->id}/regenerate", [
            'request_id' => (string) Str::uuid(), 'difficulty' => 'hard',
        ])->assertAccepted()->assertJsonPath('learning_object.class_section_id', $c['sectionB']->id);
        $this->assertSame($c['sectionB']->id, $quizB->fresh()->class_section_id);
    }

    public function test_lecturer_copies_a_learning_object_to_another_section_as_a_draft(): void
    {
        $c = $this->classes();
        $quizA = $this->publishedQuiz($c, $c['sectionA']);
        $base = "/api/courses/{$c['course']->id}/learning-objects";
        $foreign = Course::create(['name' => 'Foreign', 'code' => 'FOR', 'lecturer_id' => $c['lecturer']->id])->primarySection();

        $this->withToken($c['lecturerToken'])->postJson("{$base}/{$quizA->id}/copy", ['class_section_id' => $foreign->id])->assertNotFound();
        $copyId = $this->withToken($c['lecturerToken'])->postJson("{$base}/{$quizA->id}/copy", ['class_section_id' => $c['sectionB']->id])
            ->assertCreated()
            ->assertJsonPath('learning_object.status', 'draft')
            ->assertJsonPath('learning_object.copied_from_id', $quizA->id)
            ->assertJsonPath('learning_object.class_section_id', $c['sectionB']->id)
            ->assertJsonPath('learning_object.total_questions', 3)
            ->json('learning_object.id');

        $this->withToken($c['lecturerToken'])->getJson("{$base}?class_section_id={$c['sectionB']->id}")->assertOk()
            ->assertJsonPath('learning_objects.0.total_questions', 3);
        // A draft copy stays hidden until the lecturer publishes it for section B.
        $this->withToken($c['studentBToken'])->getJson($base)->assertOk()->assertJsonCount(0, 'learning_objects');
        $this->withToken($c['lecturerToken'])->postJson("{$base}/{$copyId}/publish")->assertOk();
        $copy = LearningObject::findOrFail($copyId);
        $this->takeQuiz($c['course'], $copy, $c['studentBToken']);
        $this->assertSame('published', $quizA->fresh()->status);
    }

    public function test_lecturer_archives_in_bulk_and_unarchives_learning_objects(): void
    {
        $c = $this->classes();
        $published = $this->publishedQuiz($c, $c['sectionA']);
        $draft = LearningObject::create(['course_id' => $c['course']->id, 'class_section_id' => $c['sectionA']->id, 'type' => 'quiz', 'title' => 'Draft', 'status' => 'draft', 'created_by' => $c['lecturer']->id]);
        $base = "/api/courses/{$c['course']->id}/learning-objects";

        $this->withToken($c['studentAToken'])->postJson("{$base}/bulk-archive", ['ids' => [$published->id]])->assertForbidden();
        $this->withToken($c['lecturerToken'])->postJson("{$base}/bulk-archive", ['ids' => [$published->id, $draft->id]])
            ->assertOk()->assertJsonPath('archived', 2);
        $this->withToken($c['studentAToken'])->getJson($base)->assertOk()->assertJsonCount(0, 'learning_objects');

        // Unarchive returns each object to the state it had: published stays published, a draft stays a draft.
        $this->withToken($c['lecturerToken'])->postJson("{$base}/{$published->id}/unarchive")->assertOk()->assertJsonPath('learning_object.status', 'published');
        $this->withToken($c['lecturerToken'])->postJson("{$base}/{$draft->id}/unarchive")->assertOk()->assertJsonPath('learning_object.status', 'draft');
        $this->withToken($c['lecturerToken'])->postJson("{$base}/{$draft->id}/unarchive")->assertUnprocessable();
        $this->withToken($c['studentAToken'])->getJson($base)->assertOk()->assertJsonCount(1, 'learning_objects');
    }

    private function classes(): array
    {
        $lecturer = User::create(['name' => 'Lecturer', 'email' => 'c2-lecturer@flts.test', 'password' => bcrypt('Password123'), 'role' => 'lecturer']);
        $studentA = User::create(['name' => 'Student A', 'email' => 'c2-a@flts.test', 'password' => bcrypt('Password123'), 'role' => 'student']);
        $studentB = User::create(['name' => 'Student B', 'email' => 'c2-b@flts.test', 'password' => bcrypt('Password123'), 'role' => 'student']);
        $course = Course::create(['name' => 'Class scoped', 'code' => 'C2', 'lecturer_id' => $lecturer->id]);
        $sectionA = $course->primarySection();
        $sectionA->update(['name' => 'Lớp A', 'code' => 'A']);
        $sectionB = $course->classSections()->create(['name' => 'Lớp B', 'code' => 'B']);
        $course->students()->attach($studentA->id, ['class_section_id' => $sectionA->id]);
        $course->students()->attach($studentB->id, ['class_section_id' => $sectionB->id]);

        return [
            'lecturer' => $lecturer, 'course' => $course, 'sectionA' => $sectionA->fresh(), 'sectionB' => $sectionB,
            'lecturerToken' => $this->tokenFor($lecturer, 'c2-lecturer-token'),
            'studentAToken' => $this->tokenFor($studentA, 'c2-a-token'),
            'studentBToken' => $this->tokenFor($studentB, 'c2-b-token'),
        ];
    }

    private function publishedQuiz(array $c, ClassSection $section): LearningObject
    {
        Queue::fake();
        Http::fake(['*' => Http::response($this->generatedQuiz(), 200)]);
        $response = $this->withToken($c['lecturerToken'])->postJson("/api/courses/{$c['course']->id}/learning-objects/quizzes", [
            'topic' => 'retrieval augmented generation', 'difficulty' => 'medium', 'question_count' => 3, 'top_k' => 3,
            'class_section_id' => $section->id, 'request_id' => (string) Str::uuid(),
        ])->assertAccepted();
        (new GenerateQuizLearningObject($response->json('learning_object.generation.id')))->handle(app(RagService::class));
        $object = LearningObject::findOrFail($response->json('learning_object.id'));
        $this->withToken($c['lecturerToken'])->postJson("/api/courses/{$c['course']->id}/learning-objects/{$object->id}/publish")->assertOk();

        return $object->fresh();
    }

    private function takeQuiz(Course $course, LearningObject $object, string $token): void
    {
        $base = "/api/courses/{$course->id}/learning-objects/{$object->id}/quiz-attempts";
        $attemptId = $this->withToken($token)->postJson($base)->assertCreated()->json('attempt.id');
        $quiz = $object->quiz()->with('questions.options')->firstOrFail();
        $answers = $quiz->questions->map(fn ($question) => [
            'question_id' => $question->id,
            'selected_option_id' => $question->options->firstWhere('is_correct', true)->id,
        ])->values()->all();
        $this->withToken($token)->postJson("{$base}/{$attemptId}/submit", ['answers' => $answers])->assertOk();
    }

    private function generatedQuiz(): array
    {
        return [
            'quiz' => [
                'title' => 'Generated RAG Quiz',
                'description' => 'Three grounded questions.',
                'questions' => collect(range(1, 3))->map(fn ($index) => [
                    'question' => "Generated question {$index}?",
                    'options' => ['Option A', 'Option B', 'Option C', 'Option D'],
                    'correct_index' => ($index - 1) % 4,
                    'explanation' => 'This answer is supported by the retrieved source.',
                    'citations' => [['vector_id' => '5:14:0', 'source_locator' => 'page 5', 'document_id' => 5, 'document_name' => 'chapter.pdf']],
                ])->all(),
            ],
            'retrieval' => ['match_count' => 1],
            'generation_model' => 'gemini-2.5-flash',
        ];
    }

    private function tokenFor(User $user, string $token): string
    {
        $user->update(['api_token_hash' => hash('sha256', $token)]);

        return $token;
    }
}
