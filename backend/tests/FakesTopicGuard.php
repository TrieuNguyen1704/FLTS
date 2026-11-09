<?php

namespace Tests;

use Illuminate\Support\Facades\Http;

/**
 * Generation endpoints now ask the AI service whether the topic is covered (TopicGuard).
 * Tests that are about something else register an approving source check first; Laravel uses
 * the first matching fake, so a later `Http::fake(['*' => ...])` in the test still handles
 * every other AI-service call.
 */
trait FakesTopicGuard
{
    protected function fakeSupportedTopic(): void
    {
        Http::fake(['*/internal/v1/retrieval/source-preview' => Http::response([
            'assessment' => 'sufficient',
            'message' => 'Nguồn phù hợp với yêu cầu hiện tại.',
            'topic_supported' => 'full',
            'topic_reason' => 'Tài liệu trình bày trực tiếp chủ đề này.',
            'matches' => [],
        ], 200)]);
    }
}
