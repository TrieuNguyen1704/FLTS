<?php

namespace Tests\Feature;

use App\Jobs\ProcessTeachingDocument;
use App\Mail\LecturerRejectedMail;
use App\Mail\WelcomeMail;
use App\Models\Course;
use App\Models\DocumentProcessingRun;
use App\Models\LearningEvent;
use App\Models\LearningObject;
use App\Models\LearningObjectGenerationRun;
use App\Models\TeachingDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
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

    public function test_dashboard_returns_charts_and_system_health(): void
    {
        Http::fake([
            '*/health' => Http::response([
                'status' => 'ok',
                'embedding_model' => 'gemini-embedding-2',
                'generation_model' => 'gemini-3.5-flash-lite',
                'gemini_configured' => true,
            ], 200),
        ]);

        [, $adminToken] = $this->userWithToken('admin', 'admin');
        [$lecturer] = $this->userWithToken('lecturer', 'lecturer');
        $course = Course::create(['lecturer_id' => $lecturer->id, 'name' => 'Algorithms', 'code' => 'ALG-101']);
        $object = LearningObject::create([
            'course_id' => $course->id, 'type' => 'quiz', 'title' => 'Sorting Quiz',
            'status' => 'published', 'created_by' => $lecturer->id, 'published_at' => now(),
        ]);
        LearningObjectGenerationRun::create([
            'learning_object_id' => $object->id,
            'request_id' => 'req-1',
            'attempt_number' => 1,
            'status' => 'completed',
            'generation_params' => ['topic' => 'Sorting'],
            'started_at' => now()->subSeconds(12),
            'finished_at' => now(),
        ]);

        $response = $this->withToken($adminToken)->getJson('/api/admin/dashboard?days=7')
            ->assertOk()
            ->assertJsonPath('range_days', 7)
            ->assertJsonPath('content.learning_objects_by_type_and_status.quiz.published', 1)
            ->assertJsonPath('system_health.database.ok', true)
            ->assertJsonPath('system_health.ai_service.ok', true)
            ->assertJsonPath('system_health.vector_store.ok', true)
            ->assertJsonPath('system_health.queue.ok', true);

        $this->assertCount(7, $response->json('charts.activity_trend'));
        $this->assertCount(7, $response->json('charts.pipeline_trend'));
        $this->assertEquals(12.0, $response->json('charts.avg_gen_seconds'));
    }

    public function test_dashboard_failed_generation_alert_ignores_runs_fixed_by_retry(): void
    {
        [, $adminToken] = $this->userWithToken('admin', 'admin');
        [$lecturer] = $this->userWithToken('lecturer', 'lecturer');
        $course = Course::create(['lecturer_id' => $lecturer->id, 'name' => 'Algorithms', 'code' => 'ALG-101']);
        $runs = ['Retried' => ['failed', 'completed'], 'Broken' => ['failed']];
        foreach ($runs as $title => $statuses) {
            $object = LearningObject::create([
                'course_id' => $course->id, 'type' => 'quiz', 'title' => $title,
                'status' => 'draft', 'created_by' => $lecturer->id,
            ]);
            foreach ($statuses as $i => $status) {
                LearningObjectGenerationRun::create([
                    'learning_object_id' => $object->id, 'request_id' => "$title-$i",
                    'attempt_number' => $i + 1, 'status' => $status, 'generation_params' => [],
                ]);
            }
        }

        $this->withToken($adminToken)->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('operations.failed_generation_runs', 1);
    }

    public function test_audit_log_csv_export_and_operations_endpoints(): void
    {
        Queue::fake();

        [$admin, $adminToken] = $this->userWithToken('admin', 'admin');
        [$lecturer, $lecturerToken] = $this->userWithToken('lecturer', 'lecturer');
        $course = Course::create(['lecturer_id' => $lecturer->id, 'name' => 'Networks', 'code' => 'NET-101']);
        $document = TeachingDocument::create([
            'course_id' => $course->id, 'uploaded_by' => $lecturer->id, 'original_name' => 'ch1.pdf',
            'stored_path' => 'documents/ch1.pdf', 'mime_type' => 'application/pdf', 'extension' => 'pdf',
            'size_bytes' => 1024, 'processing_status' => 'failed', 'processing_error' => 'Gemini 429',
        ]);
        DocumentProcessingRun::create([
            'teaching_document_id' => $document->id,
            'requested_by' => $lecturer->id,
            'attempt_number' => 1,
            'status' => 'failed',
            'stage' => 'embedding',
            'error_detail' => ['message' => 'Gemini 429'],
        ]);

        DB::table('failed_jobs')->insert([
            'uuid' => 'job-uuid-123',
            'connection' => 'database',
            'queue' => 'documents',
            'payload' => json_encode(['displayName' => ProcessTeachingDocument::class]),
            'exception' => "RuntimeException: Boom\n#0 stack",
            'failed_at' => now(),
        ]);

        $this->withToken($lecturerToken)->get('/api/admin/audit-logs/export')->assertForbidden();
        $this->withToken($lecturerToken)->getJson('/api/admin/operations')->assertForbidden();

        $this->withToken($adminToken)->getJson('/api/admin/operations?status=failed')
            ->assertOk()
            ->assertJsonCount(1, 'document_runs')
            ->assertJsonCount(1, 'failed_jobs')
            ->assertJsonPath('document_runs.0.error_message', 'Gemini 429')
            ->assertJsonPath('failed_jobs.0.uuid', 'job-uuid-123');

        $this->withToken($adminToken)->postJson('/api/admin/operations/documents/'.$document->id.'/retry')
            ->assertStatus(202)
            ->assertJsonPath('run.attempt_number', 2);

        Queue::assertPushed(ProcessTeachingDocument::class);
        $this->assertSame('processing', $document->fresh()->processing_status);
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'document_run_retried',
        ]);

        $this->withToken($adminToken)->deleteJson('/api/admin/operations/failed-jobs/job-uuid-123')
            ->assertOk();
        $this->assertDatabaseMissing('failed_jobs', ['uuid' => 'job-uuid-123']);
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'failed_job_deleted',
        ]);

        $exportResponse = $this->withToken($adminToken)->get('/api/admin/audit-logs/export');
        $exportResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $exportResponse->headers->get('content-type'));
        $csv = $exportResponse->streamedContent();
        $this->assertStringContainsString('document_run_retried', $csv);
    }

    public function test_admin_settings_announcement_kill_switch_and_daily_quota_enforcement(): void
    {
        [$admin, $adminToken] = $this->userWithToken('admin', 'admin');
        [$lecturer, $lecturerToken] = $this->userWithToken('lecturer', 'lecturer');
        [, $studentToken] = $this->userWithToken('student', 'student');

        $course = Course::create(['lecturer_id' => $lecturer->id, 'name' => 'AI Systems', 'code' => 'AI-101']);
        $document = TeachingDocument::create([
            'course_id' => $course->id, 'uploaded_by' => $lecturer->id, 'original_name' => 'notes.pdf',
            'stored_path' => 'documents/notes.pdf', 'mime_type' => 'application/pdf', 'extension' => 'pdf',
            'size_bytes' => 4096, 'processing_status' => 'uploaded_pending_processing',
        ]);
        $object = LearningObject::create([
            'course_id' => $course->id, 'type' => 'quiz', 'title' => 'Intro Quiz',
            'status' => 'draft', 'created_by' => $lecturer->id,
        ]);

        $this->withToken($lecturerToken)->getJson('/api/admin/settings')->assertForbidden();
        $this->withToken($lecturerToken)->patchJson('/api/admin/settings', ['ai_generation_enabled' => false])->assertForbidden();

        // Enable announcement and turn off AI generation (kill-switch).
        $this->withToken($adminToken)->patchJson('/api/admin/settings', [
            'ai_generation_enabled' => false,
            'ai_daily_generation_limit_per_lecturer' => 1,
            'ai_daily_document_limit_per_lecturer' => 1,
            'announcement_enabled' => true,
            'announcement_message' => 'Bảo trì hệ thống lúc 22:00.',
            'announcement_level' => 'warning',
        ])->assertOk()
            ->assertJsonPath('settings.ai_generation_enabled', false)
            ->assertJsonPath('settings.announcement_enabled', true)
            ->assertJsonPath('settings.announcement_level', 'warning');

        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'system_settings_updated',
        ]);

        $this->withToken($studentToken)->getJson('/api/system/announcement')
            ->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('message', 'Bảo trì hệ thống lúc 22:00.')
            ->assertJsonPath('level', 'warning');

        // Kill-switch blocks both quiz generation and document processing with 429.
        $this->withToken($lecturerToken)->postJson("/api/courses/{$course->id}/learning-objects/quizzes", [
            'topic' => 'Neural Networks',
            'difficulty' => 'medium',
            'question_count' => 5,
        ])->assertStatus(429);

        $this->withToken($lecturerToken)->postJson("/api/courses/{$course->id}/documents/{$document->id}/processing-runs")
            ->assertStatus(429);

        // Failed runs do NOT count against quota, so seed one failed run first and ensure it is still allowed.
        LearningObjectGenerationRun::create([
            'learning_object_id' => $object->id,
            'request_id' => 'gen-failed-1',
            'attempt_number' => 99,
            'status' => 'failed',
            'generation_params' => ['topic' => 'AI Systems'],
        ]);
        DocumentProcessingRun::create([
            'teaching_document_id' => $document->id,
            'requested_by' => $lecturer->id,
            'attempt_number' => 99,
            'status' => 'failed',
        ]);

        // Re-enable AI generation, but seed today's usage at limit=1 so daily quota returns 429.
        $this->withToken($adminToken)->patchJson('/api/admin/settings', [
            'ai_generation_enabled' => true,
            'ai_daily_global_generation_limit' => 5,
        ])->assertOk();

        $this->withToken($lecturerToken)->getJson('/api/me/ai-quota')
            ->assertOk()
            ->assertJsonPath('generation.used', 0)
            ->assertJsonPath('generation.limit', 1)
            ->assertJsonPath('generation.remaining', 1)
            ->assertJsonPath('document.used', 0);

        LearningObjectGenerationRun::create([
            'learning_object_id' => $object->id,
            'request_id' => 'gen-today-1',
            'attempt_number' => 1,
            'status' => 'completed',
            'generation_params' => ['topic' => 'AI Systems'],
        ]);
        DocumentProcessingRun::create([
            'teaching_document_id' => $document->id,
            'requested_by' => $lecturer->id,
            'attempt_number' => 1,
            'status' => 'processed',
        ]);

        $this->withToken($lecturerToken)->postJson("/api/courses/{$course->id}/learning-objects/quizzes", [
            'topic' => 'Transformers',
            'difficulty' => 'medium',
            'question_count' => 5,
        ])->assertStatus(429);

        $this->withToken($lecturerToken)->postJson("/api/courses/{$course->id}/documents/{$document->id}/processing-runs")
            ->assertStatus(429);

        // Global daily generation cap blocks even when per-lecturer limit is raised.
        $this->withToken($adminToken)->patchJson('/api/admin/settings', [
            'ai_daily_generation_limit_per_lecturer' => 10,
            'ai_daily_global_generation_limit' => 1,
        ])->assertOk();

        $this->withToken($lecturerToken)->postJson("/api/courses/{$course->id}/learning-objects/quizzes", [
            'topic' => 'Attention',
            'difficulty' => 'medium',
            'question_count' => 5,
        ])->assertStatus(429);

        $this->withToken($adminToken)->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('usage.top_lecturers.0.id', $lecturer->id)
            ->assertJsonPath('usage.top_courses.0.id', $course->id);
    }

    public function test_admin_can_send_test_webhook_alert(): void
    {
        Http::fake([
            'https://hooks.example.test/*' => Http::response(['ok' => true], 200),
        ]);

        [, $adminToken] = $this->userWithToken('admin', 'admin');

        $this->withToken($adminToken)->postJson('/api/admin/settings/test-alert')
            ->assertStatus(422);

        $this->withToken($adminToken)->patchJson('/api/admin/settings', [
            'alert_webhook_url' => 'https://hooks.example.test/flts',
        ])->assertOk();

        $this->withToken($adminToken)->postJson('/api/admin/settings/test-alert')
            ->assertOk();

        Http::assertSent(fn ($request) => $request->url() === 'https://hooks.example.test/flts'
            && $request['event'] === 'test_alert');
    }

    public function test_admin_course_directory_returns_storage_and_counts(): void
    {
        [, $adminToken] = $this->userWithToken('admin', 'admin');
        [$lecturer, $lecturerToken] = $this->userWithToken('lecturer', 'lecturer');
        [$student] = $this->userWithToken('student', 'student');

        $course = Course::create(['lecturer_id' => $lecturer->id, 'name' => 'Operating Systems', 'code' => 'OS-201']);
        $course->students()->attach($student->id);
        TeachingDocument::create([
            'course_id' => $course->id, 'uploaded_by' => $lecturer->id, 'original_name' => 'os.pdf',
            'stored_path' => 'documents/os.pdf', 'mime_type' => 'application/pdf', 'extension' => 'pdf',
            'size_bytes' => 5120, 'processing_status' => 'processed',
        ]);
        $published = LearningObject::create([
            'course_id' => $course->id, 'type' => 'quiz', 'title' => 'Threads Quiz',
            'status' => 'published', 'created_by' => $lecturer->id, 'published_at' => now(),
        ]);
        LearningObject::create([
            'course_id' => $course->id, 'type' => 'flashcard', 'title' => 'Memory Cards',
            'status' => 'draft', 'created_by' => $lecturer->id,
        ]);
        LearningObjectGenerationRun::create([
            'learning_object_id' => $published->id,
            'request_id' => 'gen-os-1',
            'attempt_number' => 1,
            'status' => 'processed',
            'generation_params' => ['topic' => 'Threads'],
        ]);

        $this->withToken($lecturerToken)->getJson('/api/admin/courses')->assertForbidden();

        $this->withToken($adminToken)->getJson('/api/admin/courses?q=OS-201&sort=storage_bytes&direction=desc')
            ->assertOk()
            ->assertJsonCount(1, 'courses')
            ->assertJsonPath('courses.0.code', 'OS-201')
            ->assertJsonPath('courses.0.storage_bytes', 5120)
            ->assertJsonPath('courses.0.students_count', 1)
            ->assertJsonPath('courses.0.documents_count', 1)
            ->assertJsonPath('courses.0.learning_objects_count', 2)
            ->assertJsonPath('courses.0.published_objects_count', 1)
            ->assertJsonPath('courses.0.draft_objects_count', 1)
            ->assertJsonPath('courses.0.generation_runs_count', 1)
            ->assertJsonPath('courses.0.lecturer.id', $lecturer->id);
    }

    public function test_admin_user_session_revoke_verification_resend_and_lecturer_reject(): void
    {
        Mail::fake();

        [$admin, $adminToken] = $this->userWithToken('admin', 'admin');
        [$student, $studentToken] = $this->userWithToken('student', 'student');

        $unverifiedPending = User::create([
            'name' => 'Pending Lecturer',
            'email' => 'pending-lec@flts.test',
            'password' => Hash::make('Password123!'),
            'role' => 'lecturer',
            'account_status' => 'pending',
            'email_verified_at' => null,
            'api_token_hash' => hash('sha256', 'pending-token'),
        ]);

        // email_verified_at is exposed in index and show.
        $this->withToken($adminToken)->getJson('/api/admin/users?status=pending')
            ->assertOk()
            ->assertJsonPath('users.0.email_verified_at', null);

        $this->withToken($adminToken)->getJson('/api/admin/users/'.$student->id)
            ->assertOk()
            ->assertJsonPath('user.id', $student->id)
            ->assertJsonStructure(['user' => ['email_verified_at']]);

        // Cannot revoke own session.
        $this->withToken($adminToken)->postJson('/api/admin/users/'.$admin->id.'/revoke-session')
            ->assertStatus(422);

        // Revoke student session.
        $this->withToken($adminToken)->postJson('/api/admin/users/'.$student->id.'/revoke-session')
            ->assertOk();
        $this->assertNull($student->fresh()->api_token_hash);
        $this->withToken($studentToken)->getJson('/api/auth/me')->assertUnauthorized();
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'target_user_id' => $student->id,
            'action' => 'account_session_revoked',
        ]);

        // Cannot resend verification if already verified.
        $this->withToken($adminToken)->postJson('/api/admin/users/'.$student->id.'/resend-verification')
            ->assertStatus(422);

        // Resend verification to unverified user.
        $this->withToken($adminToken)->postJson('/api/admin/users/'.$unverifiedPending->id.'/resend-verification')
            ->assertOk();
        Mail::assertSent(WelcomeMail::class, fn (WelcomeMail $mail) => $mail->hasTo($unverifiedPending->email));
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $admin->id,
            'target_user_id' => $unverifiedPending->id,
            'action' => 'account_verification_resent',
        ]);

        // Cannot reject non-pending user.
        $this->withToken($adminToken)->postJson('/api/admin/users/'.$student->id.'/reject', [
            'reason' => 'Không phải giảng viên.',
        ])->assertStatus(422);

        // Reject pending lecturer.
        $reason = 'Không thuộc danh sách giảng viên khoa.';
        $this->withToken($adminToken)->postJson('/api/admin/users/'.$unverifiedPending->id.'/reject', [
            'reason' => $reason,
        ])->assertOk()
            ->assertJsonPath('user.account_status', 'suspended');

        $unverifiedPending->refresh();
        $this->assertSame('suspended', $unverifiedPending->account_status);
        $this->assertNull($unverifiedPending->api_token_hash);

        Mail::assertSent(LecturerRejectedMail::class, fn (LecturerRejectedMail $mail) => $mail->hasTo($unverifiedPending->email) && $mail->reason === $reason);

        $audit = \App\Models\AdminAuditLog::query()
            ->where('target_user_id', $unverifiedPending->id)
            ->where('action', 'lecturer_rejected')
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame($reason, $audit->after_values['reason'] ?? null);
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
