<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Services\RagService;
use App\Services\RagServiceException;
use App\Services\TopicGuard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LearningObjectSourcePreviewController
{
    private const UNAVAILABLE_MESSAGE = 'Hệ thống kiểm tra nguồn tạm thời không phản hồi. Vui lòng thử lại sau ít phút.';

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
        ]);

        $bounds = [
            'quiz' => [3, 20],
            'flashcard' => [5, 15],
            'mindmap' => [2, 5],
            'slide' => [5, 10],
        ][$data['learning_object_type']];
        if ($data['requested_count'] < $bounds[0] || $data['requested_count'] > $bounds[1]) {
            return response()->json(['message' => 'The requested output count is invalid for this learning object type.'], 422);
        }

        $documentIds = array_values(array_unique($data['document_ids'] ?? []));
        if (($data['scope_mode'] ?? 'topic') === 'whole_document' && $documentIds === []) {
            return response()->json(['message' => 'Select at least one processed document for whole-document synthesis.'], 422);
        }
        if ($documentIds !== [] && $course->documents()
            ->whereIn('id', $documentIds)
            ->where('processing_status', 'processed')
            ->count() !== count($documentIds)) {
            return response()->json(['message' => 'Every selected document must belong to this course and be processed.'], 422);
        }

        try {
            $parameters = [...$data, 'document_ids' => $documentIds];
            $preview = $rag->previewSources($course, $parameters);
            // Generation reuses this verdict instead of asking the AI service a second time.
            $topicGuard->remember($course, $parameters, $preview);
            return response()->json($preview);
        } catch (RagServiceException $exception) {
            $message = $exception->getCode() === 429
                ? 'Dịch vụ AI đang bị giới hạn lượt gọi. Vui lòng thử lại sau ít phút.'
                : self::UNAVAILABLE_MESSAGE;
            return response()->json(['message' => $message], $exception->getCode());
        } catch (ConnectionException|\RuntimeException) {
            // ConnectionException (ai-service stopped or unreachable) is not a RuntimeException and used to surface as 500.
            return response()->json(['message' => self::UNAVAILABLE_MESSAGE], 503);
        }
    }
}
