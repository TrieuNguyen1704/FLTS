<?php

namespace Tests\Feature;

use App\Mail\WelcomeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmailVerificationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_self_registered_account_must_open_the_emailed_link_before_login(): void
    {
        Mail::fake();
        $credentials = ['email' => 'verify@student.test', 'password' => 'Password123!'];
        $this->postJson('/api/auth/register', $credentials + [
            'name' => 'Verify Me', 'role' => 'student', 'password_confirmation' => 'Password123!',
        ])->assertCreated();

        $this->postJson('/api/auth/login', $credentials)->assertForbidden()->assertJsonPath('code', 'email_unverified');

        $link = '';
        Mail::assertSent(WelcomeMail::class, function (WelcomeMail $mail) use (&$link) {
            $link = $mail->build()->viewData['verifyUrl'];
            return $mail->hasTo('verify@student.test');
        });
        $path = parse_url($link, PHP_URL_PATH).'?'.parse_url($link, PHP_URL_QUERY);
        $this->assertStringStartsWith('http://localhost:8080/api/auth/verify-email/', $link);

        // A tampered signature is refused and the account stays locked.
        $this->get($path.'x')->assertRedirectContains('verified=invalid');
        $this->postJson('/api/auth/login', $credentials)->assertForbidden();

        $this->get($path)->assertRedirectContains('verified=1');
        $this->postJson('/api/auth/login', $credentials)->assertOk()->assertJsonStructure(['token']);
    }

    public function test_resend_only_mails_unverified_accounts_and_answers_neutrally(): void
    {
        Mail::fake();
        User::create(['name' => 'Old', 'email' => 'old@test.dev', 'password' => 'x', 'role' => 'student']);
        User::create(['name' => 'New', 'email' => 'new@test.dev', 'password' => 'x', 'role' => 'student', 'email_verified_at' => null]);

        foreach (['old@test.dev', 'new@test.dev', 'nobody@test.dev'] as $email) {
            $this->postJson('/api/auth/verify-email/resend', ['email' => $email])->assertOk();
        }

        Mail::assertSent(WelcomeMail::class, 1);
        Mail::assertSent(WelcomeMail::class, fn (WelcomeMail $mail) => $mail->hasTo('new@test.dev'));
    }
}
