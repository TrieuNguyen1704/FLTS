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

    public function __construct(public User $user)
    {
    }

    public function build(): self
    {
        return $this->subject('Tài khoản giảng viên FLTS đã được duyệt')
            ->view('emails.lecturer-approved', [
                'user' => $this->user,
                'loginUrl' => rtrim((string) env('FRONTEND_URL', 'http://localhost:8080'), '/').'/login',
            ]);
    }
}
