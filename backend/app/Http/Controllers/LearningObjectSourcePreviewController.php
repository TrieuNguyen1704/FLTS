<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\DocumentSection;
use App\Services\RagService;
use App\Services\RagServiceException;
use App\Services\TopicGuard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LearningObjectSourcePreviewController
{
    private const UNAVAILABLE_MESSAGE = 'Hệ thống kiểm tra nguồn tạm thời không phản hồi. Vui lòng thử lại sau ít phút.';

    /**
     * Kiểm tra và xem trước nguồn tài liệu phù hợp với chủ đề hoặc phạm vi trước khi tạo học liệu.
     */
    public function store(Request $request, Course $course, RagService $rag, TopicGuard $topicGuard): JsonResponse
    {
        abort_unless($request->user()->id === $course->lecturer_id, 403);

        $data = $request->validate([
            'topic' => ['required', 'string', 'min:3', 'max:500'],
            'learning_object_type' => ['required', 'in:quiz,flashcard,mindmap,slide'],
            'requested_count' => ['required', 'integer', 'min:2', 'max:20'],
            'document_ids' => ['nullable', 'array', 'max:50'],
            'document_ids.*' => ['integer'],
            'top_k' => ['required', 'integer', 'min:3', 'max:15'],
            'max_pages' => ['nullable', 'integer', 'min:1', 'max:10'],
            'scope_mode' => ['nullable', 'in:topic,whole_document'],
            'section_ids' => ['nullable', 'array', 'max:100'],
            'section_ids.*' => ['integer'],
        ]);

        $bounds = [
            'quiz' => [3, 20],
            'flashcard' => [5, 15],
            'mindmap' => [2, 5],
            'slide' => [5, 10],
        ][$data['learning_object_type']];
        if ($data['requested_count'] < $bounds[0] || $data['requested_count'] > $bounds[1]) {
            return response()->json(['message' => 'Số lượng yêu cầu không hợp lệ với loại học liệu này.'], 422);
        }

        $documentIds = array_values(array_unique($data['document_ids'] ?? []));
        if (($data['scope_mode'] ?? 'topic') === 'whole_document' && $documentIds === []) {
            return response()->json(['message' => 'Hãy chọn ít nhất một tài liệu đã xử lý để tổng hợp toàn tài liệu.'], 422);
        }
        if ($documentIds !== [] && $course->documents()
            ->whereIn('id', $documentIds)
            ->where('processing_status', 'processed')
            ->count() !== count($documentIds)) {
            return response()->json(['message' => 'Mọi tài liệu được chọn phải thuộc khóa học này và đã xử lý xong.'], 422);
        }

        $sectionKeys = DocumentSection::scopeKeys($course, $documentIds, ($data['scope_mode'] ?? 'topic') === 'whole_document' ? ($data['section_ids'] ?? []) : []);
        if ($sectionKeys === null) {
            return response()->json(['message' => 'Chương đã chọn không thuộc các tài liệu đã chọn. Hãy tải lại trang và chọn lại.'], 422);
        }

        try {
            $parameters = [...collect($data)->except('section_ids')->all(), 'document_ids' => $documentIds, 'section_keys' => $sectionKeys];
            $preview = $rag->previewSources($course, $parameters);
            // Generation reuses this verdict instead of asking the AI service a second time.
            $topicGuard->remember($course, $parameters, $preview);
            return response()->json($preview);
        } catch (RagServiceException $exception) {
            $message = $exception->getCode() === 429
                ? 'Hệ thống đang bận, vui lòng thử lại sau ít phút.'
                : self::UNAVAILABLE_MESSAGE;
            return response()->json(['message' => $message], $exception->getCode());
        } catch (ConnectionException|\RuntimeException) {
            // ConnectionException (ai-service stopped or unreachable) is not a RuntimeException and used to surface as 500.
            return response()->json(['message' => self::UNAVAILABLE_MESSAGE], 503);
        }
    }
}
