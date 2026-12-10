<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** Sent when an Admin approves a self-registered lecturer (pending -> active). */
class LecturerApprovedMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Khởi tạo mailable thông báo duyệt tài khoản giảng viên.
     */
    public function __construct(public User $user)
    {
    }

    /**
     * Xây dựng nội dung email thông báo tài khoản giảng viên đã được phê duyệt kèm liên kết đăng nhập.
     */
    public function build(): self
    {
        return $this->subject('Tài khoản giảng viên FLTS đã được duyệt')
            ->view('emails.lecturer-approved', [
                'user' => $this->user,
                'loginUrl' => rtrim((string) env('FRONTEND_URL', 'http://localhost:8080'), '/').'/login',
            ]);
    }
}
