<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class FsrsService
{
    public function review(?array $card, int $rating, \DateTimeInterface $reviewedAt, float $desiredRetention = 0.9): array
    {
        $response = Http::baseUrl(rtrim((string) config('rag.url'), '/'))
            ->acceptJson()
            ->withToken((string) config('rag.token'))
            ->connectTimeout(3)
            ->timeout(10)
            ->asJson()
            ->post('/internal/v1/fsrs/schedule', [
                'card' => $card,
                'rating' => $rating,
                'reviewed_at' => $reviewedAt->format(DATE_ATOM),
                'desired_retention' => $desiredRetention,
            ]);

        if (!$response->successful()) {
            throw new \RuntimeException('The spaced-repetition scheduler is temporarily unavailable.');
        }

        return $response->json();
    }
}
