<?php

namespace App\Jobs;

use App\Models\LearningObjectGenerationRun;
use App\Services\RagService;
use App\Services\RagServiceException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class GenerateFlashcardLearningObject implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    // Whole-document synthesis may span multiple cached map calls before final generation.
    public int $timeout = 1800;
    public bool $failOnTimeout = true;

    /**
     * Khởi tạo job tạo học liệu Flashcard và đẩy vào hàng đợi generation.
     */
    public function __construct(public int $runId)
    {
        $this->onQueue('generation');
    }

    /**
     * Thực thi quá trình gọi AI sinh bộ thẻ Flashcard và lưu kết quả phiên bản mới.
     */
    public function handle(RagService $rag): void
    {
        $run = LearningObjectGenerationRun::with('learningObject.course')->findOrFail($this->runId);
        if ($run->status !== 'queued' || $run->learningObject?->type !== 'flashcard') {
            return;
        }

        $run->update([
            'status' => 'generating',
            'started_at' => now(),
            'error_code' => null,
            'error_message' => null,
        ]);

        try {
            $generated = $rag->generateFlashcards($run->learningObject->course, $run->generation_params);
            $this->persistResult($run, $generated);
        } catch (RagServiceException $exception) {
            $this->markFailed($run, $exception->generationRunCode(), $exception->generationUserMessage('Flashcard'));
        } catch (Throwable $exception) {
            report($exception);
            $this->markFailed($run, 'GENERATION_FAILED', 'Chưa thể tạo Flashcard lúc này. Vui lòng thử lại sau.');
        }
    }

    /**
     * Lưu kết quả Flashcard đã sinh vào cơ sở dữ liệu và cập nhật trạng thái hoàn tất cho lần chạy.
     */
    private function persistResult(LearningObjectGenerationRun $run, array $generated): void
    {
        $payload = $generated['flashcards'] ?? null;
        if (!is_array($payload) || empty($payload['cards']) || !is_array($payload['cards'])) {
            throw new \RuntimeException('AI service returned an incomplete flashcard result.');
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
            $cards = collect($payload['cards'])->values()->map(fn (array $card, int $index) => array_merge($card, [
                'id' => $index + 1,
                'card_uuid' => (string) Str::uuid(),
            ]))->all();
            $object->versions()->create([
                'version_number' => ((int) $object->versions()->max('version_number')) + 1,
                'title' => $title,
                'description' => $description,
                'content_payload' => ['cards' => $cards],
                'generation_params' => collect($parameters)->except(['requested_title', 'requested_description'])->all(),
                'change_type' => 'generated',
                'created_by' => $object->created_by,
            ]);
            $lockedRun->update(['status' => 'completed', 'finished_at' => now()]);
        });
    }

    /**
     * Đánh dấu lần chạy tạo học liệu thất bại kèm mã lỗi và thông báo cho người dùng.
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
            $this->markFailed($run, 'GENERATION_TIMEOUT', 'Quá trình tạo Flashcard mất quá nhiều thời gian. Vui lòng thử lại.');
        }
    }
}
