<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/** Welcome + account activation: the signed link is valid for 24 hours, a new one can be requested from the login page. */
class WelcomeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $user)
    {
    }

    public function build(): self
    {
        $frontend = rtrim((string) env('FRONTEND_URL', 'http://localhost:8080'), '/');

        return $this->subject('Kích hoạt tài khoản FLTS của bạn')
            ->view('emails.welcome', [
                'user' => $this->user,
                'verifyUrl' => $frontend.URL::temporarySignedRoute('verification.verify', now()->addDay(), ['user' => $this->user->id], false),
            ]);
    }
}
