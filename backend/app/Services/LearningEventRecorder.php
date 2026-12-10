<?php

namespace App\Services;

use App\Models\LearningEvent;
use App\Models\LearningObject;
use App\Models\User;

class LearningEventRecorder
{
    /**
     * Ghi nhận sự kiện học tập của người dùng với hỗ trợ chống trùng lặp theo request_id.
     */
    public function record(User $user, LearningObject $object, string $eventType, array $metadata = [], ?string $requestId = null): LearningEvent
    {
        if ($requestId) {
            $existing = LearningEvent::where('request_id', $requestId)->first();
            if ($existing) {
                abort_unless($existing->user_id === $user->id && $existing->learning_object_id === $object->id && $existing->event_type === $eventType, 409, 'Mã sự kiện học tập này đã được sử dụng.');
                return $existing;
            }
        }
        $attributes = $requestId ? ['request_id' => $requestId] : [
            'user_id' => $user->id,
            'learning_object_id' => $object->id,
            'event_type' => $eventType,
            'occurred_at' => now(),
        ];

        return LearningEvent::firstOrCreate($attributes, [
            'user_id' => $user->id,
            'course_id' => $object->course_id,
            'learning_object_id' => $object->id,
            'event_type' => $eventType,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }
}
