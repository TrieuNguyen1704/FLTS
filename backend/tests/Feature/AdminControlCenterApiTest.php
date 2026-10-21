<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LearningEvent;
use App\Models\LearningObject;
use App\Models\TeachingDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminControlCenterApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_administrators_can_open_the_control_center(): void
    {
        [$admin, $adminToken] = $this->userWithToken('admin', 'admin');
        [, $lecturerToken] = $this->userWithToken('lecturer', 'lecturer');

        $this->withToken($lecturerToken)->getJson('/api/admin/dashboard')->assertForbidden();
        $this->withToken($lecturerToken)->getJson('/api/admin/audit-logs')->assertForbidden();
        $this->withToken($adminToken)->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('summary.total_users', 2)
            ->assertJsonPath('users_by_role.admin', 1)
            ->assertJsonPath('users_by_role.lecturer', 1);
    }

    public function test_dashboard_and_account_detail_report_real_system_impact(): void
    {
        [, $adminToken] = $this->userWithToken('admin', 'admin');
        [$lecturer] = $this->userWithToken('lecturer', 'lecturer');
        [$student] = $this->userWithToken('student', 'student');
        $course = Course::create(['lecturer_id' => $lecturer->id, 'name' => 'Data Structures', 'code' => 'DS-101']);
        $course->students()->attach($student->id);
        TeachingDocument::create([
            'course_id' => $course->id, 'uploaded_by' => $lecturer->id, 'original_name' => 'chapter.pdf',
            'stored_path' => 'documents/chapter.pdf', 'mime_type' => 'application/pdf', 'extension' => 'pdf',
            'size_bytes' => 2048, 'processing_status' => 'processed',
        ]);
        $object = LearningObject::create([
            'course_id' => $course->id, 'type' => 'quiz', 'title' => 'Chapter quiz',
            'status' => 'published', 'created_by' => $lecturer->id, 'published_at' => now(),
        ]);
        LearningEvent::create([
            'user_id' => $student->id, 'course_id' => $course->id, 'learning_object_id' => $object->id,
            'event_type' => 'learning_object_viewed', 'occurred_at' => now(),
        ]);

        $this->withToken($adminToken)->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('summary.courses', 1)
            ->assertJsonPath('summary.enrollments', 1)
            ->assertJsonPath('summary.documents', 1)
            ->assertJsonPath('summary.learning_objects', 1)
            ->assertJsonPath('content.documents_by_status.processed', 1)
            ->assertJsonPath('content.learning_objects_by_status.published', 1);

        $this->withToken($adminToken)->getJson('/api/admin/users?role=lecturer&status=active&per_page=5')
            ->assertOk()
            ->assertJsonCount(1, 'users')
            ->assertJsonPath('users.0.impact.owned_courses', 1)
            ->assertJsonPath('users.0.impact.uploaded_documents', 1)
            ->assertJsonPath('pagination.total', 1);

        $this->withToken($adminToken)->getJson('/api/admin/users/'.$student->id)
            ->assertOk()
            ->assertJsonPath('impact.enrolled_courses', 1)
            ->assertJsonPath('impact.learning_events', 1)
            ->assertJsonCount(1, 'enrolled_courses');
    }

    public function test_account_changes_are_audited_and_permission_changes_revoke_the_session(): void
    {
        [$admin, $adminToken] = $this->userWithToken('admin', 'admin');
        [$target, $targetToken] = $this->userWithToken('student', 'target');

        $this->withToken($adminToken)->patchJson('/api/admin/users/'.$target->id, [
            'role' => 'lecturer',
            'account_status' => 'active',
        ])->assertOk()->assertJsonPath('user.role', 'lecturer');

        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'target_user_id' => $target->id,
            'action' => 'account_role_changed',
        ]);
        $this->assertNull($target->fresh()->api_token_hash);
        $this->withToken($targetToken)->getJson('/api/auth/me')->assertUnauthorized();

        $this->withToken($adminToken)->getJson('/api/admin/audit-logs?action=account_role_changed&q=target')
            ->assertOk()
            ->assertJsonCount(1, 'audit_logs')
            ->assertJsonPath('audit_logs.0.before_values.role', 'student')
            ->assertJsonPath('audit_logs.0.after_values.role', 'lecturer');
    }

    private function userWithToken(string $role, string $prefix): array
    {
        $user = User::create([
            'name' => ucfirst($prefix),
            'email' => $prefix.'@flts.test',
            'password' => Hash::make('Password123!'),
            'role' => $role,
        ]);
        $token = $prefix.'-token';
        $user->update(['api_token_hash' => hash('sha256', $token)]);

        return [$user, $token];
    }
}
