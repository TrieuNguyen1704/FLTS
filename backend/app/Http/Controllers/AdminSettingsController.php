<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Models\Course;
use App\Models\DocumentProcessingRun;
use App\Models\LearningObjectGenerationRun;
use App\Models\TeachingDocument;
use App\Models\User;
use App\Services\AdminAlertService;
use App\Services\SystemSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminSettingsController
{
    /** Trả về cấu hình hệ thống hiện tại cùng danh sách giảng viên và khóa học sử dụng nhiều nhất. */
    public function show(SystemSettingService $settings): JsonResponse
    {
        return response()->json([
            'settings' => $settings->all(),
            'usage' => [
                'top_lecturers' => $this->topLecturers(),
                'top_courses' => $this->topCourses(),
            ],
        ]);
    }

    /** Cập nhật cấu hình hệ thống, thông báo, cảnh báo và ghi nhật ký kiểm toán. */
    public function update(Request $request, SystemSettingService $settings): JsonResponse
    {
        $data = $request->validate([
            'ai_generation_enabled' => ['sometimes', 'boolean'],
            'ai_daily_generation_limit_per_lecturer' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'ai_daily_document_limit_per_lecturer' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'ai_daily_qa_limit_per_student' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'ai_daily_global_generation_limit' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'announcement_enabled' => ['sometimes', 'boolean'],
            'announcement_message' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'announcement_level' => ['sometimes', 'in:info,warning,danger'],
            'alert_webhook_url' => ['sometimes', 'nullable', 'string', 'max:500', 'url'],
            'alert_on_pending_lecturer' => ['sometimes', 'boolean'],
            'alert_on_failed_jobs_threshold' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);

        $before = $settings->all();
        $after = $settings->setMany($data, $request->user()?->id);

        AdminAuditLog::create([
            'admin_id' => $request->user()?->id,
            'target_user_id' => null,
            'action' => 'system_settings_updated',
            'before_values' => $before,
            'after_values' => $after,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
        ]);

        return response()->json([
            'settings' => $after,
            'message' => 'Đã cập nhật cấu hình hệ thống.',
        ]);
    }

    /** Gửi cảnh báo thử nghiệm tới webhook đã cấu hình để kiểm tra kết nối. */
    public function testAlert(Request $request, SystemSettingService $settings, AdminAlertService $alerts): JsonResponse
    {
        if (trim($settings->getString('alert_webhook_url')) === '') {
            return response()->json([
                'message' => 'Chưa cấu hình URL webhook cảnh báo.',
            ], 422);
        }

        $sent = $alerts->send('test_alert', 'Kiểm tra kết nối cảnh báo FLTS', [
            'triggered_by' => $request->user()?->email,
        ]);

        if (! $sent) {
            return response()->json([
                'message' => 'Không thể gửi webhook cảnh báo. Vui lòng kiểm tra lại URL.',
            ], 422);
        }

        return response()->json([
            'message' => 'Đã gửi cảnh báo thử nghiệm thành công.',
        ]);
    }

    /** Lấy thông tin thông báo toàn hệ thống hiện tại. */
    public function announcement(SystemSettingService $settings): JsonResponse
    {
        return response()->json($settings->announcement());
    }

    /** Trả về trạng thái hạn mức sử dụng AI hiện tại của người dùng. */
    public function quotaStatus(Request $request, SystemSettingService $settings): JsonResponse
    {
        return response()->json($settings->quotaSnapshot($request->user()));
    }

    /** Lấy top 5 giảng viên có mức độ sử dụng xử lý tài liệu và sinh học liệu cao nhất. */
    private function topLecturers(): array
    {
        $lecturers = User::query()
            ->where('role', 'lecturer')
            ->select(['id', 'name', 'email'])
            ->withCount('courses')
            ->addSelect([
                'documents_count' => TeachingDocument::query()
                    ->selectRaw('COUNT(*)')
                    ->join('courses', 'courses.id', '=', 'teaching_documents.course_id')
                    ->whereColumn('courses.lecturer_id', 'users.id'),
                'storage_bytes' => TeachingDocument::query()
                    ->selectRaw('COALESCE(SUM(teaching_documents.size_bytes), 0)')
                    ->join('courses', 'courses.id', '=', 'teaching_documents.course_id')
                    ->whereColumn('courses.lecturer_id', 'users.id'),
                'document_runs_count' => DocumentProcessingRun::query()
                    ->selectRaw('COUNT(*)')
                    ->join('teaching_documents', 'teaching_documents.id', '=', 'document_processing_runs.teaching_document_id')
                    ->join('courses', 'courses.id', '=', 'teaching_documents.course_id')
                    ->whereColumn('courses.lecturer_id', 'users.id'),
                'generation_runs_count' => LearningObjectGenerationRun::query()
                    ->selectRaw('COUNT(*)')
                    ->join('learning_objects', 'learning_objects.id', '=', 'learning_object_generation_runs.learning_object_id')
                    ->join('courses', 'courses.id', '=', 'learning_objects.course_id')
                    ->whereColumn('courses.lecturer_id', 'users.id'),
            ])
            ->get()
            ->map(fn (User $lecturer) => [
                'id' => $lecturer->id,
                'name' => $lecturer->name,
                'email' => $lecturer->email,
                'courses_count' => (int) ($lecturer->courses_count ?? 0),
                'documents_count' => (int) ($lecturer->documents_count ?? 0),
                'storage_bytes' => (int) ($lecturer->storage_bytes ?? 0),
                'document_runs_count' => (int) ($lecturer->document_runs_count ?? 0),
                'generation_runs_count' => (int) ($lecturer->generation_runs_count ?? 0),
            ])
            ->sortByDesc(fn (array $row) => [$row['document_runs_count'] + $row['generation_runs_count'], $row['storage_bytes']])
            ->take(5)
            ->values();

        return $lecturers->all();
    }

    /** Lấy top 5 khóa học có mức độ sử dụng xử lý tài liệu và sinh học liệu cao nhất. */
    private function topCourses(): array
    {
        $courses = Course::query()
            ->with('lecturer:id,name,email')
            ->select(['id', 'code', 'name', 'lecturer_id'])
            ->withCount('documents')
            ->withSum('documents as storage_bytes', 'size_bytes')
            ->addSelect([
                'document_runs_count' => DocumentProcessingRun::query()
                    ->selectRaw('COUNT(*)')
                    ->join('teaching_documents', 'teaching_documents.id', '=', 'document_processing_runs.teaching_document_id')
                    ->whereColumn('teaching_documents.course_id', 'courses.id'),
                'generation_runs_count' => LearningObjectGenerationRun::query()
                    ->selectRaw('COUNT(*)')
                    ->join('learning_objects', 'learning_objects.id', '=', 'learning_object_generation_runs.learning_object_id')
                    ->whereColumn('learning_objects.course_id', 'courses.id'),
            ])
            ->get()
            ->map(fn (Course $course) => [
                'id' => $course->id,
                'code' => $course->code,
                'name' => $course->name,
                'lecturer' => $course->lecturer ? [
                    'id' => $course->lecturer->id,
                    'name' => $course->lecturer->name,
                    'email' => $course->lecturer->email,
                ] : null,
                'documents_count' => (int) ($course->documents_count ?? 0),
                'storage_bytes' => (int) ($course->storage_bytes ?? 0),
                'document_runs_count' => (int) ($course->document_runs_count ?? 0),
                'generation_runs_count' => (int) ($course->generation_runs_count ?? 0),
            ])
            ->sortByDesc(fn (array $row) => [$row['document_runs_count'] + $row['generation_runs_count'], $row['storage_bytes']])
            ->take(5)
            ->values();

        return $courses->all();
    }
}
