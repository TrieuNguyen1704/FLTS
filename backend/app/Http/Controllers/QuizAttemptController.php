<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\LearningObject;
use App\Services\ClassSectionScope;
use App\Models\QuizAttempt;
use App\Services\LearningEventRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class QuizAttemptController
{
    /**
     * Bắt đầu hoặc tiếp tục lượt làm bài kiểm tra đang dở của sinh viên.
     */
    public function start(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->ensureStudentAccess($request, $course, $learningObject);
        $quiz = $this->publishedQuiz($learningObject);
        $attempt = $quiz->attempts()->where('student_id', $request->user()->id)->where('status', 'in_progress')->latest()->first();

        // An abandoned timed attempt is finalized from its last server-saved draft before a retake starts.
        if ($attempt && $this->isExpired($attempt)) {
            $this->completeAttempt($attempt, $quiz->questions, collect($attempt->draft_answers ?? []), true);
            $attempt = null;
        }

        if (!$attempt) {
            $nextNumber = ((int) $quiz->attempts()->where('student_id', $request->user()->id)->max('attempt_number')) + 1;
            $startedAt = now();
            $attempt = $quiz->attempts()->create([
                'student_id' => $request->user()->id,
                'attempt_number' => $nextNumber,
                'score' => 0,
                'total_correct' => 0,
                'started_at' => $startedAt,
                'expires_at' => $quiz->time_limit_minutes ? $startedAt->copy()->addMinutes($quiz->time_limit_minutes) : null,
                'draft_answers' => [],
                'status' => 'in_progress',
            ]);
        }

        return response()->json([
            'attempt' => $this->attemptSummary($attempt, true),
            'quiz' => $this->studentQuiz($learningObject, $quiz),
            'server_time' => now(),
        ], 201);
    }

    /**
     * Lưu bản nháp câu trả lời của sinh viên hoặc tự động nộp nếu bài đã hết giờ.
     */
    public function saveDraft(Request $request, Course $course, LearningObject $learningObject, QuizAttempt $attempt): JsonResponse
    {
        $this->ensureStudentAccess($request, $course, $learningObject);
        $quiz = $this->publishedQuiz($learningObject);
        $this->ensureAttemptOwner($request, $quiz->id, $attempt);
        abort_unless($attempt->status === 'in_progress', 422, 'Lượt làm bài này đã được nộp.');

        if ($this->isExpired($attempt)) {
            $results = $this->completeAttempt($attempt, $quiz->questions, collect($attempt->draft_answers ?? []), true);
            $completed = $attempt->fresh();
            $bestScore = (float) $quiz->attempts()->where('student_id', $request->user()->id)
                ->where('status', 'completed')->max('score');

            // A draft request can race the browser countdown at the deadline. Return the final result
            // directly so the UI does not issue a second submit against an already-completed attempt.
            return response()->json([
                'attempt' => $this->attemptSummary($completed),
                'latest_score' => (float) $completed->score,
                'best_score' => $bestScore,
                'results' => $results,
                'timed_out' => true,
            ]);
        }

        $answers = $this->validatedAnswers($request, $quiz->questions, false);
        $attempt->update(['draft_answers' => $answers->values()->all()]);
        return response()->json(['attempt' => $this->attemptSummary($attempt->fresh(), true), 'server_time' => now()]);
    }

    /**
     * Nộp bài kiểm tra, chấm điểm và ghi nhận sự kiện hoàn thành bài kiểm tra.
     */
    public function submit(Request $request, Course $course, LearningObject $learningObject, QuizAttempt $attempt): JsonResponse
    {
        $this->ensureStudentAccess($request, $course, $learningObject);
        $quiz = $this->publishedQuiz($learningObject);
        $this->ensureAttemptOwner($request, $quiz->id, $attempt);
        abort_unless($attempt->status === 'in_progress', 422, 'Lượt làm bài này đã được nộp.');

        $expired = $this->isExpired($attempt);
        // Late requests cannot introduce new answers; only drafts saved before the deadline are graded.
        $answers = $expired
            ? collect($attempt->draft_answers ?? [])
            : $this->validatedAnswers($request, $quiz->questions, true);
        if (!$expired) {
            $attempt->update(['draft_answers' => $answers->values()->all()]);
        }

        $results = $this->completeAttempt($attempt, $quiz->questions, $answers, $expired);
        app(LearningEventRecorder::class)->record($request->user(), $learningObject, 'quiz_completed', [
            'attempt_id' => $attempt->id,
            'score' => (float) $attempt->fresh()->score,
            'auto_submitted' => $expired,
        ], '00000000-0000-4000-8000-'.str_pad((string) $attempt->id, 12, '0', STR_PAD_LEFT));
        $bestScore = (float) $quiz->attempts()->where('student_id', $request->user()->id)->where('status', 'completed')->max('score');

        return response()->json([
            'attempt' => $this->attemptSummary($attempt->fresh()),
            'latest_score' => (float) $attempt->fresh()->score,
            'best_score' => $bestScore,
            'results' => $results,
            'timed_out' => $expired,
        ]);
    }

    /**
     * Lấy lịch sử các lượt làm bài kiểm tra đã hoàn thành của sinh viên.
     */
    public function history(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->ensureStudentAccess($request, $course, $learningObject);
        $quiz = $this->publishedQuiz($learningObject);
        $active = $quiz->attempts()->where('student_id', $request->user()->id)->where('status', 'in_progress')->latest()->first();
        if ($active && $this->isExpired($active)) {
            $this->completeAttempt($active, $quiz->questions, collect($active->draft_answers ?? []), true);
        }

        $quizIds = $learningObject->quizzes()->pluck('id');
        $attempts = QuizAttempt::whereIn('quiz_id', $quizIds)->where('student_id', $request->user()->id)
            ->where('status', 'completed')->latest('submitted_at')->get();
        return response()->json([
            'attempts' => $attempts->map(fn ($attempt) => $this->attemptSummary($attempt)),
            'latest_score' => $attempts->isEmpty() ? null : (float) $attempts->first()->score,
            'best_score' => $attempts->isEmpty() ? null : (float) $attempts->max('score'),
        ]);
    }

    /**
     * Chấm điểm, lưu chi tiết câu trả lời và đánh dấu hoàn thành lượt làm bài trong giao dịch.
     */
    private function completeAttempt(QuizAttempt $attempt, Collection $questions, Collection $answers, bool $autoSubmitted): array
    {
        $submitted = $answers->keyBy('question_id');
        $results = [];
        $correctCount = 0;

        DB::transaction(function () use ($attempt, $questions, $submitted, $autoSubmitted, &$results, &$correctCount) {
            $attempt->answers()->delete();
            foreach ($questions as $question) {
                $selectedId = $submitted->get($question->id)['selected_option_id'] ?? null;
                $selected = $selectedId ? $question->options->firstWhere('id', (int) $selectedId) : null;
                $correct = $question->options->firstWhere('is_correct', true);
                $isCorrect = $selected && $correct && $selected->id === $correct->id;
                if ($isCorrect) $correctCount++;
                $attempt->answers()->create([
                    'quiz_question_id' => $question->id,
                    'selected_option_id' => $selected?->id,
                    'is_correct' => (bool) $isCorrect,
                ]);
                $results[] = [
                    'question_id' => $question->id,
                    'selected_option_id' => $selected?->id,
                    'correct_option_id' => $correct?->id,
                    'correct_option_index' => $correct?->option_index,
                    'is_correct' => (bool) $isCorrect,
                    'explanation' => $question->explanation,
                    'citations' => $question->citations,
                ];
            }
            $attempt->update([
                'score' => round(($correctCount / max(1, $questions->count())) * 100, 2),
                'total_correct' => $correctCount,
                'submitted_at' => now(),
                'auto_submitted' => $autoSubmitted,
                'status' => 'completed',
            ]);
        });

        return $results;
    }

    /**
     * Xác thực danh sách câu trả lời gửi lên khớp với câu hỏi và lựa chọn của bài kiểm tra.
     */
    private function validatedAnswers(Request $request, Collection $questions, bool $requireEveryQuestion): Collection
    {
        $data = $request->validate([
            'answers' => [$requireEveryQuestion ? 'required' : 'sometimes', 'array'],
            'answers.*.question_id' => ['required', 'integer', 'distinct'],
            'answers.*.selected_option_id' => ['nullable', 'integer'],
        ]);
        $answers = collect($data['answers'] ?? []);
        $questionIds = $questions->pluck('id');
        abort_unless($answers->pluck('question_id')->diff($questionIds)->isEmpty(), 422, 'Có câu trả lời không thuộc Quiz này.');
        if ($requireEveryQuestion) {
            abort_unless($answers->count() === $questions->count() && $questionIds->diff($answers->pluck('question_id'))->isEmpty(), 422, 'Hãy trả lời mỗi câu hỏi đúng một lần trước khi nộp bài.');
        }
        foreach ($answers as $answer) {
            if ($answer['selected_option_id'] === null) continue;
            $question = $questions->firstWhere('id', (int) $answer['question_id']);
            abort_unless($question?->options->contains('id', (int) $answer['selected_option_id']), 422, 'Có lựa chọn không thuộc câu hỏi tương ứng.');
        }
        return $answers;
    }

    /**
     * Tạo payload bài kiểm tra cho sinh viên (ẩn đáp án đúng và giải thích).
     */
    private function studentQuiz(LearningObject $object, $quiz): array
    {
        return [
            'learning_object_id' => $object->id,
            'title' => $object->title,
            'description' => $object->description,
            'time_limit_minutes' => $quiz->time_limit_minutes,
            'passing_score' => $quiz->passing_score,
            'questions' => $quiz->questions->map(fn ($question) => [
                'id' => $question->id,
                'question_index' => $question->question_index,
                'question_text' => $question->question_text,
                'options' => $question->options->map(fn ($option) => [
                    'id' => $option->id,
                    'option_index' => $option->option_index,
                    'option_text' => $option->option_text,
                ])->values(),
            ])->values(),
        ];
    }

    /**
     * Định dạng thông tin tóm tắt của một lượt làm bài kiểm tra.
     */
    private function attemptSummary(QuizAttempt $attempt, bool $withDraft = false): array
    {
        $summary = [
            'id' => $attempt->id,
            'attempt_number' => $attempt->attempt_number,
            'score' => (float) $attempt->score,
            'total_correct' => $attempt->total_correct,
            'status' => $attempt->status,
            'started_at' => $attempt->started_at,
            'expires_at' => $attempt->expires_at,
            'submitted_at' => $attempt->submitted_at,
            'auto_submitted' => $attempt->auto_submitted,
        ];
        if ($withDraft) $summary['draft_answers'] = $attempt->draft_answers ?? [];
        return $summary;
    }

    /**
     * Kiểm tra lượt làm bài đã quá thời hạn quy định hay chưa.
     */
    private function isExpired(QuizAttempt $attempt): bool
    {
        return $attempt->expires_at !== null && now()->greaterThanOrEqualTo($attempt->expires_at);
    }

    /**
     * Kiểm tra lượt làm bài thuộc về đúng bài kiểm tra và sinh viên hiện tại.
     */
    private function ensureAttemptOwner(Request $request, int $quizId, QuizAttempt $attempt): void
    {
        abort_unless($attempt->quiz_id === $quizId && $attempt->student_id === $request->user()->id, 404);
    }

    /**
     * Kiểm tra học liệu là quiz đã xuất bản và sinh viên thuộc lớp học phần được phép truy cập.
     */
    private function ensureStudentAccess(Request $request, Course $course, LearningObject $object): void
    {
        abort_unless($object->course_id === $course->id && $object->status === 'published' && $object->type === 'quiz', 404);
        // Enrolled in the course (403) and the object belongs to the student's own section (404).
        app(ClassSectionScope::class)->ensureStudentCanReach($course, $request->user(), $object);
    }

    /**
     * Lấy bản ghi Quiz từ phiên bản đã xuất bản của học liệu.
     */
    private function publishedQuiz(LearningObject $object)
    {
        $version = $object->publishedVersion()->with('quiz.questions.options')->first();
        return $version?->quiz ?: $object->quiz()->with('questions.options')->firstOrFail();
    }
}
