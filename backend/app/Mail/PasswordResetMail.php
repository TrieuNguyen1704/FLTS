<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class PasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Khởi tạo mailable đặt lại mật khẩu với email và token xác thực.
     */
    public function __construct(public string $email, public string $token)
    {
    }

    /**
     * Xây dựng nội dung email đặt lại mật khẩu kèm đường dẫn xác nhận token trên frontend.
     */
    public function build(): self
    {
        // The local Mailpit service makes the reset link inspectable without exposing an SMTP provider or secrets.
        return $this->subject('Reset your FLTS password')
            ->view('emails.password-reset', [
                'resetUrl' => rtrim((string) env('FRONTEND_URL', 'http://localhost:8080'), '/')
                    .'/reset-password?email='.urlencode($this->email).'&token='.urlencode($this->token),
            ]);
    }
}
