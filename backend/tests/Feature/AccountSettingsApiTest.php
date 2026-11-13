<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * UX2: a signed-in user changes their own name and password; a password change signs the account out everywhere.
 */
class AccountSettingsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_updates_their_name(): void
    {
        [$user, $token] = $this->signedInUser();

        $this->withToken($token)->patchJson('/api/auth/me', ['name' => '  Nguyễn Văn B  '])
            ->assertOk()->assertJsonPath('user.name', 'Nguyễn Văn B');
        $this->assertSame('Nguyễn Văn B', $user->fresh()->name);

        $this->withToken($token)->patchJson('/api/auth/me', ['name' => ''])
            ->assertUnprocessable()->assertJsonPath('errors.name.0', 'Vui lòng nhập tên.');
        // Only the name is writable here: role and email are ignored.
        $this->withToken($token)->patchJson('/api/auth/me', ['name' => 'B', 'role' => 'admin', 'email' => 'x@flts.test'])->assertOk();
        $this->assertSame(['student', 'ux2@flts.test'], [$user->fresh()->role, $user->fresh()->email]);
    }

    public function test_password_change_requires_the_current_password_and_signs_out_everywhere(): void
    {
        [$user, $token] = $this->signedInUser();

        $this->withToken($token)->putJson('/api/auth/password', [
            'current_password' => 'Wrong12345', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123',
        ])->assertUnprocessable()->assertJsonPath('errors.current_password.0', 'Mật khẩu hiện tại không đúng.');

        $this->withToken($token)->putJson('/api/auth/password', [
            'current_password' => 'Password123', 'password' => 'Password123', 'password_confirmation' => 'Password123',
        ])->assertUnprocessable()->assertJsonPath('errors.password.0', 'Mật khẩu phải khác mật khẩu hiện tại.');

        $this->withToken($token)->putJson('/api/auth/password', [
            'current_password' => 'Password123', 'password' => 'short', 'password_confirmation' => 'short',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertTrue(Hash::check('Password123', $user->fresh()->password));

        $this->withToken($token)->putJson('/api/auth/password', [
            'current_password' => 'Password123', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewPass123', $user->fresh()->password));
        $this->assertNull($user->fresh()->api_token_hash);
        $this->flushHeaders()->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
        $this->flushHeaders()->postJson('/api/auth/login', ['email' => 'ux2@flts.test', 'password' => 'NewPass123'])->assertOk();
    }

    public function test_account_routes_need_a_token_and_password_change_is_rate_limited(): void
    {
        $this->patchJson('/api/auth/me', ['name' => 'X'])->assertUnauthorized();
        $this->putJson('/api/auth/password', [])->assertUnauthorized();

        [, $token] = $this->signedInUser();
        $wrong = ['current_password' => 'Wrong12345', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'];
        for ($i = 0; $i < 5; $i++) {
            $this->withToken($token)->putJson('/api/auth/password', $wrong)->assertUnprocessable();
        }
        $this->withToken($token)->putJson('/api/auth/password', $wrong)->assertStatus(429);
    }

    private function signedInUser(): array
    {
        $user = User::create(['name' => 'UX2', 'email' => 'ux2@flts.test', 'password' => Hash::make('Password123'), 'role' => 'student']);
        $user->forceFill(['api_token_hash' => hash('sha256', 'ux2-token')])->save();

        return [$user, 'ux2-token'];
    }
}
