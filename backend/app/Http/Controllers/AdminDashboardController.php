<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Models\Course;
use App\Models\DocumentProcessingRun;
use App\Models\LearningEvent;
use App\Models\LearningObject;
use App\Models\LearningObjectGenerationRun;
use App\Models\TeachingDocument;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminDashboardController
{
    public function __invoke(): JsonResponse
    {
        $usersByRole = $this->groupCounts(User::query(), 'role', User::ROLES);
        $documentsByStatus = $this->groupCounts(TeachingDocument::query(), 'processing_status', [
            'uploaded_pending_processing', 'processing', 'processed', 'failed',
        ]);
        $objectsByStatus = $this->groupCounts(LearningObject::query(), 'status', ['draft', 'published', 'archived']);
        $objectsByType = $this->groupCounts(LearningObject::query(), 'type', ['quiz', 'flashcard', 'mindmap', 'slide']);

        $recentAudit = AdminAuditLog::query()
            ->with(['administrator:id,name,email', 'targetUser:id,name,email'])
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn (AdminAuditLog $log) => $this->auditRow($log));

        return response()->json([
            'summary' => [
                'total_users' => User::query()->count(),
                'active_users' => User::query()->where('account_status', 'active')->count(),
                'suspended_users' => User::query()->where('account_status', 'suspended')->count(),
                'pending_users' => User::query()->where('account_status', 'pending')->count(),
                'new_users_last_30_days' => User::query()->where('created_at', '>=', now()->subDays(30))->count(),
                'courses' => Course::query()->count(),
                'enrollments' => DB::table('course_enrollments')->count(),
                'documents' => TeachingDocument::query()->count(),
                'learning_objects' => LearningObject::query()->count(),
            ],
            'users_by_role' => $usersByRole,
            'content' => [
                'documents_by_status' => $documentsByStatus,
                'learning_objects_by_status' => $objectsByStatus,
                'learning_objects_by_type' => $objectsByType,
                'learning_events_last_7_days' => LearningEvent::query()->where('occurred_at', '>=', now()->subDays(7))->count(),
            ],
            'operations' => [
                'queued_jobs' => DB::table('jobs')->count(),
                'failed_jobs' => DB::table('failed_jobs')->count(),
                'documents_processing' => TeachingDocument::query()->where('processing_status', 'processing')->count(),
                'documents_failed' => TeachingDocument::query()->where('processing_status', 'failed')->count(),
                'active_document_runs' => DocumentProcessingRun::query()->whereIn('status', ['queued', 'processing'])->count(),
                'active_generation_runs' => LearningObjectGenerationRun::query()->whereIn('status', ['queued', 'generating'])->count(),
                'failed_generation_runs' => LearningObjectGenerationRun::query()->where('status', 'failed')->count(),
            ],
            'recent_users' => User::query()
                ->select(['id', 'name', 'email', 'role', 'account_status', 'created_at'])
                ->latest()
                ->limit(6)
                ->get(),
            'recent_admin_activity' => $recentAudit,
        ]);
    }

    private function groupCounts($query, string $column, array $keys): array
    {
        $counts = $query->selectRaw("{$column} as item_key, COUNT(*) as aggregate")
            ->groupBy($column)
            ->pluck('aggregate', 'item_key');

        return collect($keys)->mapWithKeys(fn (string $key) => [$key => (int) ($counts[$key] ?? 0)])->all();
    }

    private function auditRow(AdminAuditLog $log): array
    {
        return [
            'id' => $log->id,
            'action' => $log->action,
            'before_values' => $log->before_values,
            'after_values' => $log->after_values,
            'administrator' => $log->administrator,
            'target_user' => $log->targetUser,
            'created_at' => $log->created_at?->toISOString(),
        ];
    }
}
