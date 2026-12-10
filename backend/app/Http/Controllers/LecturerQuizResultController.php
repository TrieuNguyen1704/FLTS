<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\LearningObject;
use App\Models\QuizAttempt;
use App\Services\ClassSectionScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LecturerQuizResultController
{
    /**
     * Lấy thống kê tổng hợp và danh sách kết quả làm bài kiểm tra của sinh viên trong lớp.
     */
    public function index(Request $request, Course $course, LearningObject $learningObject): JsonResponse
    {
        $this->ensureOwner($request, $course, $learningObject);
        $quiz = $learningObject->publishedVersion()->with('quiz')->first()?->quiz ?: $learningObject->quiz()->firstOrFail();
        $attempts = QuizAttempt::whereIn('quiz_id', $learningObject->quizzes()->pluck('id'))
            ->where('status', 'completed')->with('student:id,name,email')->latest('submitted_at')->get();
        $participants = $attempts->groupBy('student_id');
        $passingCount = $participants->filter(fn ($items) => (float) $items->first()->score >= $quiz->passing_score)->count();

        return response()->json([
            'quiz' => [
                'learning_object_id' => $learningObject->id,
                'title' => $learningObject->title,
                'passing_score' => $quiz->passing_score,
                'total_questions' => $quiz->total_questions,
                'time_limit_minutes' => $quiz->time_limit_minutes,
                'class_section' => ClassSectionScope::present($learningObject->classSection),
            ],
            'summary' => [
                // Only the quiz's own section can take it, so that section is the denominator.
                'enrolled_students' => $course->students()->wherePivot('class_section_id', $learningObject->class_section_id)->count(),
                'participants' => $participants->count(),
                'total_attempts' => $attempts->count(),
                'average_score' => $attempts->isEmpty() ? null : round((float) $attempts->avg('score'), 2),
                'highest_score' => $attempts->isEmpty() ? null : round((float) $attempts->max('score'), 2),
                'pass_rate' => $participants->isEmpty() ? null : round(($passingCount / $participants->count()) * 100, 2),
            ],
            'students' => $participants->map(function ($studentAttempts) {
                $latest = $studentAttempts->first();
                return [
                    'student' => $latest->student,
                    'attempts_count' => $studentAttempts->count(),
                    'latest_score' => (float) $latest->score,
                    'best_score' => (float) $studentAttempts->max('score'),
                    'last_submitted_at' => $latest->submitted_at,
                    'attempts' => $studentAttempts->map(fn ($attempt) => $this->attemptSummary($attempt))->values(),
                ];
            })->values(),
        ]);
    }

    /**
     * Xem chi tiết từng câu trả lời của một lượt làm bài kiểm tra đã hoàn thành.
     */
    public function show(Request $request, Course $course, LearningObject $learningObject, QuizAttempt $attempt): JsonResponse
    {
        $this->ensureOwner($request, $course, $learningObject);
        abort_unless($learningObject->quizzes()->whereKey($attempt->quiz_id)->exists() && $attempt->status === 'completed', 404);
        $quiz = $attempt->quiz()->with('questions.options')->firstOrFail();
        $attempt->load(['student:id,name,email', 'answers.selectedOption']);
        $answers = $attempt->answers->keyBy('quiz_question_id');

        return response()->json([
            'attempt' => array_merge($this->attemptSummary($attempt), ['student' => $attempt->student]),
            'questions' => $quiz->questions->map(function ($question) use ($answers) {
                $answer = $answers->get($question->id);
                $correct = $question->options->firstWhere('is_correct', true);
                return [
                    'id' => $question->id,
                    'question_index' => $question->question_index,
                    'question_text' => $question->question_text,
                    'selected_option_id' => $answer?->selected_option_id,
                    'correct_option_id' => $correct?->id,
                    'is_correct' => (bool) $answer?->is_correct,
                    'explanation' => $question->explanation,
                    'citations' => $question->citations,
                    'options' => $question->options->map(fn ($option) => [
                        'id' => $option->id,
                        'option_index' => $option->option_index,
                        'option_text' => $option->option_text,
                        'is_correct' => $option->is_correct,
                    ])->values(),
                ];
            })->values(),
        ]);
    }

    /**
     * Tổng hợp thông tin tóm tắt của một lượt làm bài kiểm tra (điểm, thời gian làm bài).
     */
    private function attemptSummary(QuizAttempt $attempt): array
    {
        $effectiveEnd = $attempt->auto_submitted && $attempt->expires_at
            ? $attempt->expires_at
            : $attempt->submitted_at;

        return [
            'id' => $attempt->id,
            'attempt_number' => $attempt->attempt_number,
            'score' => (float) $attempt->score,
            'total_correct' => $attempt->total_correct,
            'started_at' => $attempt->started_at,
            'expires_at' => $attempt->expires_at,
            'submitted_at' => $attempt->submitted_at,
            'auto_submitted' => $attempt->auto_submitted,
            'duration_seconds' => $effectiveEnd && $attempt->started_at
                ? $attempt->started_at->diffInSeconds($effectiveEnd)
                : null,
        ];
    }

    /**
     * Kiểm tra giảng viên sở hữu khóa học và học liệu là bài kiểm tra thuộc khóa học đó.
     */
    private function ensureOwner(Request $request, Course $course, LearningObject $object): void
    {
        abort_unless($request->user()->role === 'lecturer' && $course->lecturer_id === $request->user()->id, 403);
        abort_unless($object->course_id === $course->id && $object->type === 'quiz', 404);
    }
}
