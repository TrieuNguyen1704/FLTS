<?php

namespace Tests\Feature;

use App\Mail\LecturerApprovedMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LecturerApprovalApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_self_registered_lecturer_waits_for_admin_approval_after_email_check(): void
    {
        Mail::fake();
        $credentials = ['email' => 'new@lecturer.test', 'password' => 'Password123'];
        $this->postJson('/api/auth/register', $credentials + [
            'name' => 'New Lecturer', 'role' => 'lecturer', 'password_confirmation' => 'Password123',
        ])->assertCreated()->assertJsonPath('user.account_status', 'pending');
        $lecturer = User::where('email', 'new@lecturer.test')->first();

        // The mailbox is checked first, then the Admin approval.
        $this->postJson('/api/auth/login', $credentials)->assertForbidden()->assertJsonPath('code', 'email_unverified');
        $lecturer->forceFill(['email_verified_at' => now()])->save();
        $this->postJson('/api/auth/login', $credentials)->assertForbidden()->assertJsonPath('code', 'account_pending');

        $admin = User::create(['name' => 'Admin', 'email' => 'admin@approve.test', 'password' => 'x', 'role' => 'admin']);
        $admin->forceFill(['api_token_hash' => hash('sha256', 'approve-admin')])->save();
        $this->withToken('approve-admin')->getJson('/api/admin/dashboard')->assertOk()->assertJsonPath('summary.pending_users', 1);
        $this->withToken('approve-admin')->getJson('/api/admin/users?status=pending')->assertOk()->assertJsonPath('users.0.email', 'new@lecturer.test');
        Mail::assertNotSent(LecturerApprovedMail::class);
        $this->withToken('approve-admin')->patchJson('/api/admin/users/'.$lecturer->id, ['account_status' => 'active'])->assertOk();
        Mail::assertSent(LecturerApprovedMail::class, fn (LecturerApprovedMail $mail) => $mail->hasTo('new@lecturer.test'));
        // Re-activating after a suspension is not an approval and sends nothing new.
        $this->withToken('approve-admin')->patchJson('/api/admin/users/'.$lecturer->id, ['account_status' => 'suspended'])->assertOk();
        $this->withToken('approve-admin')->patchJson('/api/admin/users/'.$lecturer->id, ['account_status' => 'active'])->assertOk();
        Mail::assertSent(LecturerApprovedMail::class, 1);

        $this->flushHeaders()->postJson('/api/auth/login', $credentials)->assertOk()->assertJsonStructure(['token']);
    }

    public function test_self_registered_student_needs_no_approval(): void
    {
        Mail::fake();
        $this->postJson('/api/auth/register', [
            'name' => 'Student', 'email' => 'new@student.test', 'role' => 'student',
            'password' => 'Password123', 'password_confirmation' => 'Password123',
        ])->assertCreated()->assertJsonPath('user.account_status', 'active');
    }
}
