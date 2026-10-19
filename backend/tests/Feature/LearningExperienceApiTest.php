<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\FlashcardTestAttempt;
use App\Models\LearningObject;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class LearningExperienceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_timed_quiz_uses_only_server_saved_answers_after_deadline(): void
    {
        [$lecturer, $student, $course, $lecturerToken, $studentToken] = $this->actors();
        $object = $this->quizObject($course, $lecturer, 1);
        $quiz = $object->quiz()->with('questions.options')->firstOrFail();
        $start = $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/quiz-attempts")
            ->assertCreated()->assertJsonPath('attempt.status', 'in_progress');
        $attemptId = $start->json('attempt.id');
        $first = $quiz->questions[0];
        $saved = [['question_id' => $first->id, 'selected_option_id' => $first->options->firstWhere('is_correct', true)->id]];
        $this->withToken($studentToken)->patchJson("/api/courses/{$course->id}/learning-objects/{$object->id}/quiz-attempts/{$attemptId}", ['answers' => $saved])->assertOk();

        $this->travel(2)->minutes();
        $forged = $quiz->questions->map(fn ($question) => [
            'question_id' => $question->id,
            'selected_option_id' => $question->options->firstWhere('is_correct', true)->id,
        ])->all();
        $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/quiz-attempts/{$attemptId}/submit", ['answers' => $forged])
            ->assertOk()->assertJsonPath('timed_out', true)->assertJsonPath('attempt.total_correct', 1);
        $this->assertDatabaseHas('quiz_attempts', ['id' => $attemptId, 'auto_submitted' => true, 'status' => 'completed']);
        $this->withToken($lecturerToken)->getJson("/api/courses/{$course->id}/learning-objects/{$object->id}/quiz-results/attempts/{$attemptId}")
            ->assertOk()->assertJsonPath('attempt.duration_seconds', 60);
    }

    public function test_course_owner_can_view_quiz_results_and_attempt_answers(): void
    {
        [$lecturer, , $course, $lecturerToken, $studentToken] = $this->actors();
        $object = $this->quizObject($course, $lecturer);
        $quiz = $object->quiz()->with('questions.options')->firstOrFail();
        $attemptId = $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/quiz-attempts")->json('attempt.id');
        $answers = $quiz->questions->map(fn ($question) => [
            'question_id' => $question->id,
            'selected_option_id' => $question->options->firstWhere('is_correct', true)->id,
        ])->all();
        $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/quiz-attempts/{$attemptId}/submit", ['answers' => $answers])->assertOk();

        $this->withToken($lecturerToken)->getJson("/api/courses/{$course->id}/learning-objects/{$object->id}/quiz-results")
            ->assertOk()->assertJsonPath('summary.participants', 1)->assertJsonPath('students.0.best_score', 100);
        $this->withToken($lecturerToken)->getJson("/api/courses/{$course->id}/learning-objects/{$object->id}/quiz-results/attempts/{$attemptId}")
            ->assertOk()->assertJsonPath('questions.0.is_correct', true)->assertJsonPath('questions.0.options.0.is_correct', true);
        $this->withToken($studentToken)->getJson("/api/courses/{$course->id}/learning-objects/{$object->id}/quiz-results")->assertForbidden();
    }

    public function test_flashcard_review_is_persisted_by_fsrs_and_is_idempotent(): void
    {
        [$lecturer, $student, $course, , $studentToken] = $this->actors();
        $object = $this->flashcardObject($course, $lecturer);
        $reviewedAt = now()->utc()->toIso8601String();
        $dueAt = now()->addDay()->utc()->toIso8601String();
        Http::fake(['*/internal/v1/fsrs/schedule' => Http::response([
            'card' => ['card_id' => 1, 'state' => 1, 'step' => 1, 'stability' => 1.2, 'difficulty' => 5.1, 'due' => $dueAt, 'last_review' => $reviewedAt],
            'state' => 'learning', 'due_at' => $dueAt, 'stability' => 1.2,
            'difficulty' => 5.1, 'retrievability' => 0.9, 'interval_seconds' => 86400,
        ], 200)]);
        $dashboard = $this->withToken($studentToken)->getJson("/api/courses/{$course->id}/learning-objects/{$object->id}/flashcard-study")
            ->assertOk()->assertJsonPath('summary.new', 3);
        $sessionId = $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/flashcard-study/sessions", [
            'mode' => 'review', 'filter' => 'due', 'limit' => 20,
        ])->assertCreated()->json('session.id');
        $requestId = (string) Str::uuid();
        $payload = ['card_uuid' => 'card-1', 'rating' => 3, 'request_id' => $requestId, 'study_session_id' => $sessionId];
        $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/flashcard-study/reviews", $payload)
            ->assertOk()->assertJsonPath('progress.state', 'learning');
        $this->withToken($studentToken)->getJson("/api/courses/{$course->id}/learning-objects/{$object->id}/flashcard-study")
            ->assertOk()->assertJsonPath('summary.new', 2)->assertJsonPath('summary.learning', 1)->assertJsonPath('summary.due', 0);
        $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/flashcard-study/reviews", $payload)
            ->assertOk()->assertJsonPath('idempotent', true);
        $otherStudent = User::create(['name' => 'Other Student', 'email' => 'other-learning-student@flts.test', 'password' => bcrypt('Password123!'), 'role' => 'student']);
        $course->students()->attach($otherStudent->id);
        $otherToken = $this->token($otherStudent, 'other-student-learning-token');
        $this->withToken($otherToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/flashcard-study/reviews", [
            'card_uuid' => 'card-1', 'rating' => 3, 'request_id' => $requestId,
        ])->assertConflict();
        $this->assertDatabaseCount('flashcard_review_logs', 1);
        $this->assertDatabaseHas('flashcard_progress', ['student_id' => $student->id, 'card_uuid' => 'card-1']);
    }

    public function test_student_can_take_a_flashcard_test_without_changing_fsrs_history(): void
    {
        [$lecturer, , $course, , $studentToken] = $this->actors();
        $object = $this->flashcardObject($course, $lecturer);
        $start = $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/flashcard-tests", [
            'question_count' => 3, 'question_types' => ['multiple_choice', 'true_false'], 'time_limit_minutes' => 1,
        ])->assertCreated()->assertJsonCount(3, 'questions');
        $attemptId = $start->json('attempt.id');
        $snapshot = collect(FlashcardTestAttempt::findOrFail($attemptId)->question_snapshot);
        $saved = [[
            'question_index' => $snapshot[0]['question_index'],
            'selected_index' => $snapshot[0]['correct_index'],
        ]];
        $this->withToken($studentToken)->patchJson("/api/courses/{$course->id}/learning-objects/{$object->id}/flashcard-tests/{$attemptId}", ['answers' => $saved])
            ->assertOk()->assertJsonCount(1, 'attempt.draft_answers');
        $this->travel(2)->minutes();
        $lateAnswers = $snapshot->map(fn ($question) => [
            'question_index' => $question['question_index'], 'selected_index' => $question['correct_index'],
        ])->all();
        $this->withToken($studentToken)->postJson("/api/courses/{$course->id}/learning-objects/{$object->id}/flashcard-tests/{$attemptId}/submit", ['answers' => $lateAnswers])
            ->assertOk()->assertJsonPath('attempt.status', 'completed')->assertJsonPath('attempt.correct_count', 1)
            ->assertJsonPath('attempt.auto_submitted', true)->assertJsonPath('timed_out', true);
        $this->assertDatabaseCount('flashcard_review_logs', 0);
        $this->withToken($studentToken)->getJson("/api/courses/{$course->id}/learning-objects/{$object->id}/flashcard-tests")
            ->assertOk()->assertJsonCount(1, 'attempts');
    }

    private function actors(): array
    {
        $lecturer = User::create(['name' => 'Lecturer', 'email' => 'learning-lecturer@flts.test', 'password' => bcrypt('Password123!'), 'role' => 'lecturer']);
        $student = User::create(['name' => 'Student', 'email' => 'learning-student@flts.test', 'password' => bcrypt('Password123!'), 'role' => 'student']);
        $course = Course::create(['name' => 'Learning Course', 'code' => 'LEARN', 'lecturer_id' => $lecturer->id]);
        $course->students()->attach($student->id);
        return [$lecturer, $student, $course, $this->token($lecturer, 'lecturer-learning-token'), $this->token($student, 'student-learning-token')];
    }

    private function token(User $user, string $token): string
    {
        $user->update(['api_token_hash' => hash('sha256', $token)]);
        return $token;
    }

    private function quizObject(Course $course, User $lecturer, ?int $minutes = null): LearningObject
    {
        $object = LearningObject::create(['course_id' => $course->id, 'type' => 'quiz', 'title' => 'Timed Quiz', 'status' => 'published', 'created_by' => $lecturer->id, 'published_at' => now()]);
        $quiz = Quiz::create(['learning_object_id' => $object->id, 'time_limit_minutes' => $minutes, 'passing_score' => 60, 'total_questions' => 3]);
        foreach (range(0, 2) as $index) {
            $question = $quiz->questions()->create(['question_index' => $index, 'question_text' => "Question {$index}", 'question_type' => 'single_choice', 'explanation' => 'Explanation', 'citations' => [['vector_id' => "v{$index}"]]]);
            foreach (range(0, 3) as $option) $question->options()->create(['option_index' => $option, 'option_text' => "Option {$option}", 'is_correct' => $option === 0]);
        }
        return $object;
    }

    private function flashcardObject(Course $course, User $lecturer): LearningObject
    {
        $object = LearningObject::create(['course_id' => $course->id, 'type' => 'flashcard', 'title' => 'FSRS Deck', 'status' => 'published', 'created_by' => $lecturer->id, 'published_at' => now()]);
        $cards = collect(range(1, 3))->map(fn ($index) => [
            'id' => $index, 'card_uuid' => "card-{$index}", 'front' => "Front {$index}", 'back' => "Back {$index}",
            'hint' => "Hint {$index}", 'citations' => [['vector_id' => "vector-{$index}", 'source_locator' => "page {$index}"]],
        ])->all();
        $object->versions()->create(['version_number' => 1, 'content_payload' => ['cards' => $cards], 'generation_params' => [], 'created_by' => $lecturer->id]);
        return $object;
    }
}
