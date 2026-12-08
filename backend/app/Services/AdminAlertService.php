<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AdminAlertService
{
    public function __construct(private SystemSettingService $settings)
    {
    }

    public function send(string $event, string $title, array $context = []): bool
    {
        $webhookUrl = trim($this->settings->getString('alert_webhook_url'));
        if ($webhookUrl === '') {
            return false;
        }

        try {
            $response = Http::timeout(3)->post($webhookUrl, [
                'event' => $event,
                'title' => $title,
                'context' => $context,
                'timestamp' => now()->toIso8601String(),
            ]);

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning('Admin alert webhook failed: '.$e->getMessage(), ['event' => $event]);

            return false;
        }
    }

    public function notifyPendingLecturer(User $user): void
    {
        if (! $this->settings->getBool('alert_on_pending_lecturer')) {
            return;
        }

        $this->send('pending_lecturer', 'Giảng viên mới đăng ký chờ duyệt', [
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
        ]);
    }
}
