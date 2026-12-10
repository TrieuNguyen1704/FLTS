<?php

namespace App\Services;

use App\Models\Course;
use App\Models\TeachingDocument;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class RagService
{
    /**
     * Gửi tệp tài liệu giảng dạy sang dịch vụ AI để trích xuất, phân đoạn và tạo vector.
     */
    public function processDocument(TeachingDocument $document, int $runId, ?int $maxPages = null): array
    {
        $stream = fopen(storage_path('app/'.$document->stored_path), 'r');
        if ($stream === false) {
            throw new \RuntimeException('Không còn tìm thấy tệp tài liệu đã tải lên. Hãy xóa và tải lại tài liệu.');
        }

        try {
            $data = [
                'document_id' => (string) $document->id,
                'course_id' => (string) $document->course_id,
                'processing_run_id' => (string) $runId,
                'mime_type' => $document->mime_type,
                'extension' => $document->extension,
            ];
            if ($maxPages !== null && $maxPages > 0) {
                $data['max_pages'] = (string) $maxPages;
            }
            $response = $this->client(1200)->attach('file', $stream, $document->original_name)->post('/internal/v1/documents/process', $data);
        } finally {
            fclose($stream);
        }

        return $this->unwrap($response, 'document processing');
    }

    /**
     * Truy vấn trạng thái xử lý hiện tại của một tài liệu từ dịch vụ AI.
     */
    public function documentProcessingStatus(TeachingDocument $document): array
    {
        // A failed Laravel HTTP request does not necessarily cancel synchronous work already running in FastAPI.
        return $this->unwrap(
            $this->client(10)->get('/internal/v1/documents/'.$document->id.'/processing-status'),
            'document processing status'
        );
    }

    /**
     * Tìm kiếm các đoạn nội dung liên quan trong khóa học theo câu truy vấn ngữ nghĩa.
     */
    public function search(Course $course, string $query, int $topK, array $documentIds = []): array
    {
        return $this->unwrap($this->client()->asJson()->post('/internal/v1/retrieval/search', [
            'course_id' => $course->id,
            'query' => $query,
            'top_k' => $topK,
            'document_ids' => array_values($documentIds),
        ]), 'retrieval');
    }

    /**
     * Kiểm tra trước mức độ bao phủ của tài liệu nguồn đối với chủ đề và số lượng học liệu yêu cầu.
     */
    public function previewSources(Course $course, array $parameters): array
    {
        return $this->unwrap($this->client(30)->asJson()->post('/internal/v1/retrieval/source-preview', [
            'course_id' => $course->id,
            'topic' => $parameters['topic'],
            'learning_object_type' => $parameters['learning_object_type'],
            'requested_count' => $parameters['requested_count'],
            'document_ids' => array_values($parameters['document_ids'] ?? []),
            'top_k' => $parameters['top_k'],
            'max_pages' => $parameters['max_pages'] ?? null,
            'scope_mode' => $parameters['scope_mode'] ?? 'topic',
            'section_keys' => array_values($parameters['section_keys'] ?? []),
        ]), 'source preview');
    }

    /**
     * Gọi dịch vụ AI để sinh đoạn nội dung kèm dẫn chứng từ tài liệu của khóa học.
     */
    public function generateEvidence(Course $course, string $prompt, int $topK): array
    {
        return $this->unwrap($this->client()->asJson()->post('/internal/v1/evidence/generate', [
            'course_id' => $course->id,
            'prompt' => $prompt,
            'top_k' => $topK,
        ]), 'evidence generation');
    }

    /**
     * Gửi câu hỏi học tập của sinh viên kèm ngữ cảnh và lịch sử hội thoại tới trợ lý AI.
     */
    public function askStudyQuestion(
        Course $course,
        string $question,
        ?string $contextHint = null,
        array $history = [],
        int $topK = 6
    ): array {
        return $this->unwrap($this->client(45)->asJson()->post('/internal/v1/tutor/ask', [
            'course_id' => $course->id,
            'question' => $question,
            'context_hint' => $contextHint,
            'history' => array_values($history),
            'top_k' => $topK,
        ]), 'study Q&A');
    }

    /**
     * Gọi dịch vụ AI để sinh bộ câu hỏi Quiz dựa trên tài liệu và tham số cấu hình.
     */
    public function generateQuiz(Course $course, array $parameters): array
    {
        $wholeDocument = ($parameters['scope_mode'] ?? 'topic') === 'whole_document';
        return $this->unwrap($this->client($wholeDocument ? 1500 : 120)->asJson()->post('/internal/v1/generation/quiz', [
            'course_id' => $course->id,
            'topic' => $parameters['topic'],
            'difficulty' => $parameters['difficulty'],
            'question_count' => $parameters['question_count'],
            'document_ids' => array_values($parameters['document_ids'] ?? []),
            'top_k' => $parameters['top_k'],
            'scope_mode' => $parameters['scope_mode'] ?? 'topic',
            'section_keys' => array_values($parameters['section_keys'] ?? []),
        ]), 'quiz generation');
    }

    /**
     * Gọi dịch vụ AI để sinh bộ thẻ ghi nhớ Flashcard dựa trên tài liệu và tham số cấu hình.
     */
    public function generateFlashcards(Course $course, array $parameters): array
    {
        $wholeDocument = ($parameters['scope_mode'] ?? 'topic') === 'whole_document';
        return $this->unwrap($this->client($wholeDocument ? 1500 : 120)->asJson()->post('/internal/v1/learning-objects/generate-flashcards', [
            'course_id' => $course->id,
            'topic' => $parameters['topic'],
            'difficulty' => $parameters['difficulty'],
            'card_count' => $parameters['card_count'],
            'document_ids' => array_values($parameters['document_ids'] ?? []),
            'top_k' => $parameters['top_k'],
            'max_pages' => $parameters['max_pages'],
            'scope_mode' => $parameters['scope_mode'] ?? 'topic',
            'section_keys' => array_values($parameters['section_keys'] ?? []),
        ]), 'flashcard generation');
    }

    /**
     * Gọi dịch vụ AI để sinh sơ đồ tư duy Mindmap dựa trên tài liệu và tham số cấu hình.
     */
    public function generateMindmap(Course $course, array $parameters): array
    {
        $wholeDocument = ($parameters['scope_mode'] ?? 'topic') === 'whole_document';
        return $this->unwrap($this->client($wholeDocument ? 1500 : 120)->asJson()->post('/internal/v1/learning-objects/generate-mindmap', [
            'course_id' => $course->id,
            'topic' => $parameters['topic'],
            'difficulty' => $parameters['difficulty'],
            'depth' => $parameters['depth'],
            'document_ids' => array_values($parameters['document_ids'] ?? []),
            'top_k' => $parameters['top_k'],
            'max_pages' => $parameters['max_pages'],
            'scope_mode' => $parameters['scope_mode'] ?? 'topic',
            'section_keys' => array_values($parameters['section_keys'] ?? []),
            'target_node_count' => $parameters['target_node_count'] ?? 30,
        ]), 'mindmap generation');
    }

    /**
     * Gọi dịch vụ AI để sinh nội dung bài trình chiếu Slide dựa trên tài liệu và tham số cấu hình.
     */
    public function generateSlides(Course $course, array $parameters): array
    {
        $wholeDocument = ($parameters['scope_mode'] ?? 'topic') === 'whole_document';
        return $this->unwrap($this->client($wholeDocument ? 1500 : 120)->asJson()->post('/internal/v1/learning-objects/generate-slides', [
            'course_id' => $course->id,
            'topic' => $parameters['topic'],
            'difficulty' => $parameters['difficulty'],
            'slide_count' => $parameters['slide_count'],
            'document_ids' => array_values($parameters['document_ids'] ?? []),
            'top_k' => $parameters['top_k'],
            'max_pages' => $parameters['max_pages'],
            'scope_mode' => $parameters['scope_mode'] ?? 'topic',
            'section_keys' => array_values($parameters['section_keys'] ?? []),
        ]), 'slide generation');
    }

    /**
     * Xóa toàn bộ vector của một tài liệu khỏi kho lưu trữ vector.
     */
    public function deleteDocumentVectors(TeachingDocument $document): void
    {
        $this->unwrap($this->client()->delete('/internal/v1/documents/'.$document->id.'/vectors'), 'vector cleanup');
    }

    /**
     * Xóa các vector phát sinh từ một lần chạy xử lý tài liệu cụ thể.
     */
    public function deleteProcessingRunVectors(TeachingDocument $document, int $runId): void
    {
        $this->unwrap(
            $this->client()->delete('/internal/v1/documents/'.$document->id.'/processing-runs/'.$runId.'/vectors'),
            'processing-run vector cleanup'
        );
    }

    /**
     * Hoàn tất quá trình nạp tài liệu và dọn dẹp các vector cũ hoặc checkpoint tạm trên dịch vụ AI.
     */
    public function finalizeDocumentIngestion(TeachingDocument $document, int $runId, string $checkpointId): void
    {
        $this->unwrap(
            $this->client()->delete(
                '/internal/v1/documents/'.$document->id.'/processing-runs/'.$runId.'/finalize/'.rawurlencode($checkpointId)
            ),
            'document ingestion finalization'
        );
    }

    /**
     * Xóa toàn bộ vector thuộc về một khóa học khỏi kho lưu trữ vector.
     */
    public function deleteCourseVectors(Course $course): void
    {
        $this->unwrap($this->client(30)->delete('/internal/v1/courses/'.$course->id.'/vectors'), 'course vector cleanup');
    }

    /**
     * Kiểm tra tình trạng hoạt động và cấu hình mô hình của dịch vụ AI.
     */
    public function health(): array
    {
        try {
            $response = Http::baseUrl(rtrim((string) config('rag.url'), '/'))
                ->acceptJson()
                ->connectTimeout(2)
                ->timeout(3)
                ->get('/health');

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'status' => 'degraded',
                    'embedding_model' => null,
                    'generation_model' => null,
                    'gemini_configured' => false,
                ];
            }

            $data = $response->json();

            return [
                'ok' => ($data['status'] ?? null) === 'ok',
                'status' => $data['status'] ?? 'ok',
                'embedding_model' => $data['embedding_model'] ?? null,
                'generation_model' => $data['generation_model'] ?? null,
                'gemini_configured' => (bool) ($data['gemini_configured'] ?? false),
            ];
        } catch (\Throwable) {
            return [
                'ok' => false,
                'status' => 'unreachable',
                'embedding_model' => null,
                'generation_model' => null,
                'gemini_configured' => false,
            ];
        }
    }

    /**
     * Khởi tạo HTTP client có xác thực token nội bộ và cấu hình timeout để gọi dịch vụ AI.
     */
    private function client(int $timeout = 600)
    {
        return Http::baseUrl(rtrim((string) config('rag.url'), '/'))
            ->acceptJson()
            ->withToken((string) config('rag.token'))
            ->connectTimeout(5)
            ->timeout($timeout);
    }

    /**
     * Giải mã phản hồi JSON từ dịch vụ AI hoặc chuyển đổi lỗi HTTP thành RagServiceException an toàn.
     */
    private function unwrap(Response $response, string $operation): array
    {
        if ($response->successful()) {
            return $response->json();
        }

        $error = $response->json('detail');
        $code = is_array($error) ? ($error['code'] ?? null) : null;
        if ($response->status() === 429 || $code === 'GEMINI_RATE_LIMITED') {
            throw new RagServiceException('Hệ thống đang bận, vui lòng thử lại sau ít phút.', 429, 'GEMINI_RATE_LIMITED');
        }
        if ($response->status() === 422 && $code === 'NO_GROUNDED_CONTEXT') {
            throw new RagServiceException('Không tìm thấy nội dung phù hợp trong tài liệu đã xử lý.', 422, 'NO_GROUNDED_CONTEXT');
        }
        if (in_array($code, ['UNGROUNDABLE_CITATION', 'LEARNING_OBJECT_QUALITY_INSUFFICIENT'], true)) {
            // Preserve a browser-safe category so queued jobs can report grounded rejection
            // without exposing the provider response, prompt, or source contents.
            throw new RagServiceException('AI output failed grounded quality validation.', 502, $code);
        }

        // Do not pass FastAPI/provider diagnostics through the public Laravel API.
        throw new RagServiceException("AI service {$operation} is temporarily unavailable.", 503, $code);
    }
}
