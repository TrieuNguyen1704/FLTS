<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\LearningObject;
use App\Services\LearningEventRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LearningEventController
{
    private const CLIENT_EVENTS = [
        'learning_object_opened',
        'mindmap_completed',
        'slide_completed',
    ];

    public function store(Request $request, Course $course, LearningObject $learningObject, LearningEventRecorder $recorder): JsonResponse
    {
        abort_unless($learningObject->course_id === $course->id && $learningObject->status === 'published', 404);
        abort_unless($course->students()->where('users.id', $request->user()->id)->exists(), 403);
        $data = $request->validate([
            'event_type' => ['required', 'string', 'in:'.implode(',', self::CLIENT_EVENTS)],
            'request_id' => ['required', 'uuid'],
            'metadata' => ['nullable', 'array'],
        ]);
        if ($data['event_type'] === 'mindmap_completed') abort_unless($learningObject->type === 'mindmap', 422);
        if ($data['event_type'] === 'slide_completed') abort_unless($learningObject->type === 'slide', 422);
        $event = $recorder->record($request->user(), $learningObject, $data['event_type'], $data['metadata'] ?? [], $data['request_id']);
        return response()->json(['event' => $event], $event->wasRecentlyCreated ? 201 : 200);
    }
}
