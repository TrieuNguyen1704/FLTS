<?php

namespace App\Services;

use RuntimeException;

/** A browser-safe failure returned by the internal AI-service boundary. */
class RagServiceException extends RuntimeException
{
    /**
     * Khởi tạo ngoại lệ dịch vụ RAG kèm mã trạng thái và mã lý do an toàn.
     */
    public function __construct(string $message, int $code = 0, public readonly ?string $reason = null)
    {
        parent::__construct($message, $code);
    }

    /**
     * Ánh xạ mã lý do lỗi nội bộ sang mã lỗi chuẩn lưu trên lần chạy tạo học liệu.
     */
    public function generationRunCode(): string
    {
        return match ($this->reason) {
            'GEMINI_RATE_LIMITED' => 'RATE_LIMITED',
            'GEMINI_UNAVAILABLE' => 'SERVICE_BUSY',
            'NO_GROUNDED_CONTEXT' => 'NO_CONTEXT',
            'UNGROUNDABLE_CITATION' => 'GROUNDING_VALIDATION_FAILED',
            'LEARNING_OBJECT_QUALITY_INSUFFICIENT' => 'QUALITY_INSUFFICIENT',
            default => 'SERVICE_UNAVAILABLE',
        };
    }

    /**
     * Trả về thông báo lỗi thân thiện bằng tiếng Việt cho người dùng theo loại học liệu.
     */
    public function generationUserMessage(string $objectName): string
    {
        return match ($this->reason) {
            'GEMINI_RATE_LIMITED' => "Dịch vụ tạo {$objectName} đang bận. Vui lòng thử lại sau ít phút.",
            'GEMINI_UNAVAILABLE' => "Dịch vụ AI đang quá tải tạm thời khi tạo {$objectName}. Các phần đã hoàn tất được giữ lại; vui lòng thử lại sau ít phút.",
            'NO_GROUNDED_CONTEXT' => 'Không tìm thấy đủ nội dung phù hợp trong tài liệu đã chọn.',
            'UNGROUNDABLE_CITATION' => "AI chưa tìm đúng nguồn cho nội dung {$objectName} nên chưa lưu. Vui lòng thử lại.",
            'LEARNING_OBJECT_QUALITY_INSUFFICIENT' => "Tài liệu chưa đủ nội dung cho số lượng {$objectName} bạn chọn. Hãy giảm số lượng hoặc chọn thêm tài liệu.",
            default => "Chưa thể tạo {$objectName} lúc này. Vui lòng thử lại sau.",
        };
    }
}
