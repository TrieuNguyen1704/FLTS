<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * UX1: messages the SPA shows to users come back in Vietnamese, including framework defaults
 * (missing records, bare abort(403), validation) and the session errors of the token middleware.
 */
class ApiMessagesInVietnameseTest extends TestCase
{
    use RefreshDatabase;

    public function test_session_errors_are_vietnamese(): void
    {
        $this->getJson('/api/courses')->assertUnauthorized()
            ->assertJsonPath('message', 'Vui lòng đăng nhập để tiếp tục.');
        $this->withToken('no-such-token')->getJson('/api/courses')->assertUnauthorized()
            ->assertJsonPath('message', 'Phiên đăng nhập đã hết hoặc tài khoản vừa đăng nhập ở nơi khác. Vui lòng đăng nhập lại.');
    }

    public function test_missing_records_and_bare_forbidden_responses_are_vietnamese_and_name_no_model(): void
    {
        [$owner, $course] = $this->course();
        $other = User::create(['name' => 'Other', 'email' => 'ux1-other@flts.test', 'password' => Hash::make('Password123'), 'role' => 'lecturer']);
        $other->update(['api_token_hash' => hash('sha256', 'ux1-other-token')]);

        $missing = $this->withToken('ux1-owner-token')->getJson('/api/courses/999999')->assertNotFound()
            ->assertJsonPath('message', 'Không tìm thấy dữ liệu được yêu cầu.');
        $this->assertStringNotContainsString('App\\Models', $missing->getContent());

        $this->withToken('ux1-other-token')->getJson("/api/courses/{$course->id}")->assertForbidden()
            ->assertJsonPath('message', 'Bạn không có quyền thực hiện thao tác này.');
    }

    public function test_validation_errors_use_vietnamese_messages_and_field_names(): void
    {
        $this->course();

        $this->withToken('ux1-owner-token')->postJson('/api/courses', [])->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'Vui lòng nhập tên.')
            ->assertJsonPath('errors.code.0', 'Vui lòng nhập mã.')
            ->assertJsonPath('message', 'Vui lòng nhập tên. (và 1 lỗi khác)');

        $this->postJson('/api/auth/register', [
            'name' => 'New', 'email' => 'ux1-new@flts.test', 'role' => 'student',
            'password' => 'onlyletters', 'password_confirmation' => 'onlyletters',
        ])->assertUnprocessable()->assertJsonPath('errors.password.0', 'Mật khẩu phải có ít nhất một chữ số.');
    }

    public function test_controller_messages_are_vietnamese(): void
    {
        User::create(['name' => 'Someone', 'email' => 'ux1-login@flts.test', 'password' => Hash::make('Password123'), 'role' => 'student']);

        $this->postJson('/api/auth/login', ['email' => 'ux1-login@flts.test', 'password' => 'wrong-pass1'])
            ->assertUnprocessable()->assertJsonPath('message', 'Email hoặc mật khẩu không đúng.');
    }

    private function course(): array
    {
        $owner = User::create(['name' => 'Owner', 'email' => 'ux1-owner@flts.test', 'password' => Hash::make('Password123'), 'role' => 'lecturer']);
        $owner->update(['api_token_hash' => hash('sha256', 'ux1-owner-token')]);

        return [$owner, Course::create(['name' => 'UX1', 'code' => 'UX1', 'lecturer_id' => $owner->id])];
    }
}
