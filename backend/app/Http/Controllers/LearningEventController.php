<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\LearningObject;
use App\Services\ClassSectionScope;
use App\Services\LearningEventRecorder;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LearningEventController
{
    private const METADATA_MAX_KEYS = 20;
    private const METADATA_MAX_DEPTH = 3;
    private const METADATA_MAX_BYTES = 2048;

    private const CLIENT_EVENTS = [
        'learning_object_opened',
        'mindmap_completed',
        'slide_completed',
    ];

    /**
     * Ghi nhận sự kiện học tập từ phía client (mở học liệu, hoàn thành mindmap hoặc slide).
     */
    public function store(Request $request, Course $course, LearningObject $learningObject, LearningEventRecorder $recorder): JsonResponse
    {
        abort_unless($learningObject->course_id === $course->id && $learningObject->status === 'published', 404);
        // Enrolled in the course (403) and the object belongs to the student's own section (404).
        app(ClassSectionScope::class)->ensureStudentCanReach($course, $request->user(), $learningObject);
        $data = $request->validate([
            'event_type' => ['required', 'string', 'in:'.implode(',', self::CLIENT_EVENTS)],
            'request_id' => ['required', 'uuid'],
            'metadata' => ['nullable', 'array', $this->metadataWithinLimits(...)],
        ]);
        if ($data['event_type'] === 'mindmap_completed') abort_unless($learningObject->type === 'mindmap', 422);
        if ($data['event_type'] === 'slide_completed') abort_unless($learningObject->type === 'slide', 422);
        $event = $recorder->record($request->user(), $learningObject, $data['event_type'], $data['metadata'] ?? [], $data['request_id']);
        return response()->json(['event' => $event], $event->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Kiểm tra giới hạn số khóa, độ sâu lồng nhau và dung lượng JSON của metadata sự kiện.
     */
    private function metadataWithinLimits(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_array($value)) return;
        if ($this->countKeys($value) > self::METADATA_MAX_KEYS) {
            $fail('Metadata có quá nhiều trường (tối đa '.self::METADATA_MAX_KEYS.').');
            return;
        }
        if ($this->depth($value) > self::METADATA_MAX_DEPTH) {
            $fail('Metadata lồng quá sâu (tối đa '.self::METADATA_MAX_DEPTH.' cấp).');
            return;
        }
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE);
        if ($encoded === false || strlen($encoded) > self::METADATA_MAX_BYTES) {
            $fail('Metadata vượt quá kích thước cho phép ('.self::METADATA_MAX_BYTES.' byte).');
        }
    }

    /**
     * Đếm đệ quy tổng số khóa trong mảng metadata.
     */
    private function countKeys(array $value): int
    {
        $count = count($value);
        foreach ($value as $child) {
            if (is_array($child)) $count += $this->countKeys($child);
        }
        return $count;
    }

    /**
     * Tính độ sâu lồng nhau tối đa của mảng metadata.
     */
    private function depth(array $value): int
    {
        $deepest = 0;
        foreach ($value as $child) {
            if (is_array($child)) $deepest = max($deepest, $this->depth($child));
        }
        return 1 + $deepest;
    }
}
