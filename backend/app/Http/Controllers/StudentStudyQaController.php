<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\LearningEvent;
use App\Models\TeachingDocument;
use App\Services\RagService;
use App\Services\RagServiceException;
use App\Services\SystemSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentStudyQaController
{
    /**
     * Xử lý câu hỏi học tập của người dùng dựa trên giáo trình khóa học và ghi nhận sự kiện học tập.
     */
    public function ask(
        Request $request,
        Course $course,
        RagService $rag,
        SystemSettingService $settings
    ): JsonResponse {
        $user = $request->user();
        $allowed = ($user->role === 'lecturer' && $course->lecturer_id === $user->id)
            || ($user->role === 'student' && $course->students()->whereKey($user->id)->exists());
        abort_unless($allowed, 403);

        if ($quotaError = $settings->ensureStudyQaAllowed($user)) {
            return response()->json([
                'message' => $quotaError,
            ], 429);
        }

        if (! $course->documents()->where('processing_status', 'processed')->exists()) {
            return response()->json([
                'message' => 'Khóa học chưa có giáo trình nào được xử lý để hỏi đáp.',
            ], 422);
        }

        $data = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:1500'],
            'context_hint' => ['nullable', 'string', 'max:1000'],
            'history' => ['nullable', 'array', 'max:6'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:1200'],
        ]);

        $history = collect($data['history'] ?? [])
            ->map(fn (array $turn) => [
                'role' => $turn['role'],
                'content' => trim((string) $turn['content']),
            ])
            ->filter(fn (array $turn) => $turn['content'] !== '')
            ->values()
            ->all();

        try {
            $result = $rag->askStudyQuestion(
                $course,
                trim($data['question']),
                isset($data['context_hint']) ? trim((string) $data['context_hint']) : null,
                $history,
            );
        } catch (RagServiceException $exception) {
            $status = in_array($exception->getCode(), [422, 429], true) ? $exception->getCode() : 503;
            $message = $status === 429
                ? 'Hệ thống AI đang bận, vui lòng thử lại sau ít phút.'
                : ($status === 422 ? $exception->getMessage() : 'Trợ lý giáo trình tạm thời không khả dụng.');

            return response()->json(['message' => $message], $status);
        } catch (\RuntimeException) {
            return response()->json(['message' => 'Trợ lý giáo trình tạm thời không khả dụng.'], 503);
        }

        $citations = $this->enrichCitations($course, $result['citations'] ?? []);

        if ($user->role === 'student') {
            LearningEvent::create([
                'user_id' => $user->id,
                'course_id' => $course->id,
                'learning_object_id' => null,
                'event_type' => 'study_qa_asked',
                'occurred_at' => now(),
                'metadata' => [
                    'supported' => (bool) ($result['supported'] ?? false),
                    'citation_count' => count($citations),
                ],
            ]);
        }

        return response()->json([
            'supported' => (bool) ($result['supported'] ?? false),
            'answer' => (string) ($result['answer'] ?? ''),
            'refusal_reason' => $result['refusal_reason'] ?? null,
            'citations' => $citations,
            'follow_up_questions' => array_values($result['follow_up_questions'] ?? []),
            'quota' => $user->role === 'student' ? ($settings->quotaSnapshot($user)['study_qa'] ?? null) : null,
        ]);
    }

    /**
     * Bổ sung tên tài liệu gốc cho các trích dẫn nguồn trả về từ dịch vụ AI.
     */
    private function enrichCitations(Course $course, array $citations): array
    {
        $docIds = collect($citations)
            ->pluck('document_id')
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $docNames = $docIds->isEmpty()
            ? collect()
            : TeachingDocument::query()
                ->where('course_id', $course->id)
                ->whereIn('id', $docIds)
                ->pluck('original_name', 'id');

        return collect($citations)->map(function (array $citation) use ($docNames) {
            $docId = isset($citation['document_id']) && is_numeric($citation['document_id'])
                ? (int) $citation['document_id']
                : null;
            if ($docId && empty($citation['document_name']) && $docNames->has($docId)) {
                $citation['document_name'] = $docNames->get($docId);
            }

            return $citation;
        })->values()->all();
    }
}
