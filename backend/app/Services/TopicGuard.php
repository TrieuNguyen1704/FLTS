<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * Server-side gate that stops learning-object generation for a topic the selected sources do not cover.
 *
 * The browser's "Kiểm tra nguồn" step is only a convenience: create, regenerate and retry all pass
 * through this class, so calling the API directly cannot skip the check. A verdict produced by the
 * source-check endpoint is cached briefly, so the normal UI flow does not ask Gemini twice.
 */
class TopicGuard
{
    private const CACHE_MINUTES = 30;

    /**
     * Khởi tạo bộ kiểm soát chủ đề với dịch vụ RAG.
     */
    public function __construct(private readonly RagService $rag)
    {
    }

    /**
     * Lưu kết quả kiểm tra nguồn vào cache để tránh gọi lại AI khi giảng viên xác nhận tạo học liệu.
     */
    public function remember(Course $course, array $parameters, array $preview): void
    {
        if (!isset($preview['assessment'])) {
            return;
        }
        Cache::put($this->cacheKey($course, $parameters), $this->verdict($preview), now()->addMinutes(self::CACHE_MINUTES));
    }

    /**
     * Trả về phản hồi lỗi nếu chủ đề không được tài liệu nguồn hỗ trợ, hoặc null nếu cho phép tiếp tục tạo học liệu.
     *
     * @param  string  $type  quiz|flashcard|mindmap|slide
     * @param  array  $parameters  generation parameters (topic, document_ids, scope_mode, top_k, max_pages, count)
     */
    public function rejection(Course $course, string $type, array $parameters): ?JsonResponse
    {
        $key = $this->cacheKey($course, $parameters);
        $verdict = Cache::get($key);
        if (!is_array($verdict)) {
            try {
                $preview = $this->rag->previewSources($course, [
                    'topic' => $parameters['topic'],
                    'learning_object_type' => $type,
                    'requested_count' => $this->requestedCount($type, $parameters),
                    'document_ids' => $parameters['document_ids'] ?? [],
                    'top_k' => (int) ($parameters['top_k'] ?? 8),
                    'max_pages' => $type === 'quiz' ? null : ($parameters['max_pages'] ?? null),
                    'scope_mode' => $parameters['scope_mode'] ?? 'topic',
                    'section_keys' => $parameters['section_keys'] ?? [],
                ]);
            } catch (RagServiceException $exception) {
                if ($exception->reason === 'NO_GROUNDED_CONTEXT') {
                    return $this->blocked(null, 'Không tìm thấy đủ nội dung phù hợp trong tài liệu đã chọn.');
                }
                return $this->unavailable($exception->getCode() === 429);
            } catch (HttpClientException|\RuntimeException) {
                return $this->unavailable(false);
            }
            if (!is_array($preview) || !isset($preview['assessment'])) {
                // Fail closed: an unverifiable topic is not approved.
                return $this->unavailable(false);
            }
            $verdict = $this->verdict($preview);
            Cache::put($key, $verdict, now()->addMinutes(self::CACHE_MINUTES));
        }

        return $verdict['blocked'] ? $this->blocked($verdict['topic_supported'], $verdict['reason']) : null;
    }

    /**
     * Trích xuất phán quyết cho phép hay chặn từ kết quả xem trước nguồn của dịch vụ AI.
     */
    private function verdict(array $preview): array
    {
        $supported = $preview['topic_supported'] ?? null;
        return [
            // `insufficient` without a topic field also blocks, so an older AI service still fails safe.
            'blocked' => $supported === 'none' || ($preview['assessment'] ?? null) === 'insufficient',
            'topic_supported' => $supported,
            'reason' => $preview['topic_reason'] ?? $preview['message'] ?? null,
        ];
    }

    /**
     * Tạo phản hồi JSON mã 422 khi chủ đề không nằm trong tài liệu nguồn đã chọn.
     */
    private function blocked(?string $supported, ?string $reason): JsonResponse
    {
        $message = 'Chủ đề không nằm trong tài liệu nguồn đã chọn nên không thể tạo học liệu.';
        if ($reason) {
            $message .= ' '.$reason;
        }
        return response()->json([
            'message' => $message,
            'code' => 'TOPIC_NOT_IN_SOURCE',
            'topic_supported' => $supported ?? 'none',
            'reason' => $reason,
        ], 422);
    }

    /**
     * Tạo phản hồi JSON mã 429 hoặc 503 khi không thể kiểm tra chủ đề do dịch vụ AI bận hoặc gián đoạn.
     */
    private function unavailable(bool $rateLimited): JsonResponse
    {
        return response()->json([
            'message' => $rateLimited
                ? 'Chưa kiểm tra được chủ đề vì dịch vụ AI đang bận. Vui lòng thử lại sau ít phút.'
                : 'Chưa kiểm tra được chủ đề với tài liệu nguồn lúc này. Vui lòng thử lại sau.',
            'code' => 'TOPIC_CHECK_UNAVAILABLE',
        ], $rateLimited ? 429 : 503);
    }

    /**
     * Xác định số lượng mục yêu cầu chuẩn hóa trong giới hạn 2..20 tùy theo loại học liệu.
     */
    private function requestedCount(string $type, array $parameters): int
    {
        $count = match ($type) {
            'quiz' => $parameters['question_count'] ?? 5,
            'flashcard' => $parameters['card_count'] ?? 8,
            'mindmap' => $parameters['depth'] ?? 3,
            'slide' => $parameters['slide_count'] ?? 6,
            default => 5,
        };
        return max(2, min(20, (int) $count));
    }

    /**
     * Tạo khóa cache duy nhất cho kết quả kiểm tra chủ đề dựa trên khóa học, chủ đề và phạm vi tài liệu.
     */
    private function cacheKey(Course $course, array $parameters): string
    {
        $topic = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) ($parameters['topic'] ?? ''))));
        $documentIds = array_map('intval', $parameters['document_ids'] ?? []);
        sort($documentIds);
        return 'topic-guard:'.hash('sha256', json_encode([
            'course' => $course->id,
            'topic' => $topic,
            'documents' => array_values(array_unique($documentIds)),
            'scope' => $parameters['scope_mode'] ?? 'topic',
            'sections' => $parameters['section_keys'] ?? [],
        ]));
    }
}
