<?php

namespace App\Jobs;

use App\Models\LearningObjectGenerationRun;
use App\Models\Quiz;
use App\Services\RagService;
use App\Services\RagServiceException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class GenerateQuizLearningObject implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    // Whole-document synthesis may span multiple cached map calls before final generation.
    public int $timeout = 1800;
    public bool $failOnTimeout = true;

    /**
     * Khởi tạo job tạo học liệu Quiz và đẩy vào hàng đợi generation.
     */
    public function __construct(public int $runId)
    {
        // Quiz generation is interactive work and must never wait behind long document ingestion jobs.
        $this->onQueue('generation');
    }

    /**
     * Thực thi quá trình gọi AI sinh bộ câu hỏi Quiz và lưu kết quả phiên bản mới.
     */
    public function handle(RagService $rag): void
    {
        $run = LearningObjectGenerationRun::with('learningObject.course')->findOrFail($this->runId);
        if ($run->status !== 'queued') {
            return;
        }

        $run->update([
            'status' => 'generating',
            'started_at' => now(),
            'error_code' => null,
            'error_message' => null,
        ]);

        try {
            $generated = $rag->generateQuiz($run->learningObject->course, $run->generation_params);
            $this->persistResult($run, $generated);
        } catch (RagServiceException $exception) {
            $this->markFailed($run, $exception->generationRunCode(), $exception->generationUserMessage('Quiz'));
        } catch (Throwable $exception) {
            report($exception);
            $this->markFailed($run, 'GENERATION_FAILED', 'Chưa thể tạo Quiz lúc này. Vui lòng thử lại sau.');
        }
    }

    /**
     * Lưu kết quả Quiz đã sinh vào phiên bản mới và khởi tạo bản ghi Quiz ban đầu nếu chưa có.
     */
    private function persistResult(LearningObjectGenerationRun $run, array $generated): void
    {
        $payload = $generated['quiz'] ?? null;
        if (!is_array($payload) || empty($payload['questions']) || !is_array($payload['questions'])) {
            throw new \RuntimeException('AI service returned an incomplete quiz result.');
        }

        DB::transaction(function () use ($run, $payload) {
            $lockedRun = LearningObjectGenerationRun::lockForUpdate()->findOrFail($run->id);
            if ($lockedRun->status !== 'generating') {
                return;
            }

            $parameters = $lockedRun->generation_params;
            $object = $lockedRun->learningObject()->lockForUpdate()->firstOrFail();
            $title = $parameters['requested_title'] ?: $payload['title'];
            $description = $parameters['requested_description'] ?: ($payload['description'] ?? null);
            if ($object->status === 'draft' && !$object->versions()->exists()) {
                $object->update(['title' => $title, 'description' => $description]);
            }
            $snapshot = $this->generatedSnapshot($payload, $parameters);
            $version = $object->versions()->create([
                'version_number' => ((int) $object->versions()->max('version_number')) + 1,
                'title' => $title,
                'description' => $description,
                'content_payload' => $snapshot,
                'generation_params' => collect($parameters)->except(['requested_title', 'requested_description', 'time_limit_minutes', 'passing_score'])->all(),
                'change_type' => 'generated',
                'created_by' => $object->created_by,
            ]);
            // Initial drafts keep the normalized quiz needed by the existing editor. Regeneration
            // stays isolated in its version until the lecturer explicitly publishes it.
            if (!$object->quizzes()->exists()) {
                $quiz = $object->quizzes()->create([
                    'learning_object_version_id' => $version->id,
                    'time_limit_minutes' => $snapshot['time_limit_minutes'],
                    'passing_score' => $snapshot['passing_score'],
                    'total_questions' => count($payload['questions']),
                ]);
                $this->replaceQuestions($quiz, $payload['questions']);
            }
            $lockedRun->update(['status' => 'completed', 'finished_at' => now()]);
        });
    }

    /**
     * Tạo danh sách câu hỏi và đáp án lựa chọn tương ứng cho bản ghi Quiz.
     */
    private function replaceQuestions(Quiz $quiz, array $questions): void
    {
        foreach (array_values($questions) as $questionIndex => $questionData) {
            $question = $quiz->questions()->create([
                'question_index' => $questionIndex,
                'question_text' => $questionData['question_text'] ?? $questionData['question'],
                'question_type' => 'single_choice',
                'explanation' => $questionData['explanation'],
                'citations' => $questionData['citations'],
            ]);
            foreach (array_values($questionData['options']) as $optionIndex => $optionText) {
                $question->options()->create([
                    'option_index' => $optionIndex,
                    'option_text' => $optionText,
                    'is_correct' => $optionIndex === (int) $questionData['correct_index'],
                ]);
            }
        }
    }

    /**
     * Trích xuất ảnh chụp dữ liệu câu hỏi và cấu hình hiện tại của một Quiz.
     */
    private function contentSnapshot(Quiz $quiz): array
    {
        return [
            'time_limit_minutes' => $quiz->time_limit_minutes,
            'passing_score' => $quiz->passing_score,
            'questions' => $quiz->questions->map(fn ($question) => [
                'question_text' => $question->question_text,
                'question_type' => $question->question_type,
                'explanation' => $question->explanation,
                'citations' => $question->citations,
                'options' => $question->options->map(fn ($option) => [
                    'option_text' => $option->option_text,
                    'is_correct' => $option->is_correct,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * Chuẩn hóa dữ liệu Quiz do AI trả về kèm tham số cấu hình để lưu làm nội dung phiên bản.
     */
    private function generatedSnapshot(array $payload, array $parameters): array
    {
        return [
            'time_limit_minutes' => $parameters['time_limit_minutes'] ?? null,
            'passing_score' => $parameters['passing_score'] ?? 60,
            'questions' => collect($payload['questions'])->values()->map(fn ($question) => [
                'question_text' => $question['question_text'] ?? $question['question'],
                'question_type' => 'single_choice',
                'explanation' => $question['explanation'],
                'citations' => $question['citations'],
                'options' => collect(array_values($question['options']))->map(fn ($text, $index) => [
                    'option_text' => $text,
                    'is_correct' => $index === (int) $question['correct_index'],
                ])->all(),
            ])->all(),
        ];
    }

    /**
     * Đánh dấu lần chạy tạo Quiz thất bại kèm mã lỗi và thông báo cho người dùng.
     */
    private function markFailed(LearningObjectGenerationRun $run, string $code, string $message): void
    {
        $run->update([
            'status' => 'failed',
            'error_code' => $code,
            'error_message' => $message,
            'finished_at' => now(),
        ]);
    }

    /**
     * Xử lý khi job bị lỗi hoặc quá thời gian bằng cách chuyển trạng thái lần chạy sang thất bại.
     */
    public function failed(?Throwable $exception): void
    {
        $run = LearningObjectGenerationRun::find($this->runId);
        if ($run && in_array($run->status, ['queued', 'generating'], true)) {
            $this->markFailed($run, 'GENERATION_TIMEOUT', 'Quá trình tạo Quiz mất quá nhiều thời gian. Vui lòng thử lại.');
        }
    }
}
