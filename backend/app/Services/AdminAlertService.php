<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AdminAlertService
{
    /**
     * Khởi tạo dịch vụ gửi cảnh báo quản trị với cấu hình hệ thống.
     */
    public function __construct(private SystemSettingService $settings)
    {
    }

    /**
     * Gửi thông báo cảnh báo qua webhook đã cấu hình cho một sự kiện quản trị.
     */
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

    /**
     * Gửi cảnh báo khi có giảng viên mới đăng ký đang chờ phê duyệt nếu tính năng được bật.
     */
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
