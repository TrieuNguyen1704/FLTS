<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Models\Course;
use App\Models\DocumentProcessingRun;
use App\Models\DocumentVectorReference;
use App\Models\LearningEvent;
use App\Models\LearningObject;
use App\Models\LearningObjectGenerationRun;
use App\Models\TeachingDocument;
use App\Models\User;
use App\Services\RagService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminDashboardController
{
    private const OBJECT_TYPES = ['quiz', 'flashcard', 'mindmap', 'slide'];
    private const OBJECT_STATUSES = ['published', 'draft', 'archived'];

    /** Tổng hợp số liệu thống kê, biểu đồ xu hướng và tình trạng hệ thống cho bảng điều khiển quản trị. */
    public function __invoke(Request $request, RagService $rag): JsonResponse
    {
        $validated = $request->validate([
            'days' => ['nullable', 'integer', 'in:7,14,30'],
        ]);
        $days = (int) ($validated['days'] ?? 14);
        $since = now()->subDays($days - 1)->startOfDay();

        $usersByRole = $this->groupCounts(User::query(), 'role', User::ROLES);
        $documentsByStatus = $this->groupCounts(TeachingDocument::query(), 'processing_status', [
            'uploaded_pending_processing', 'processing', 'processed', 'failed',
        ]);
        $objectsByStatus = $this->groupCounts(LearningObject::query(), 'status', self::OBJECT_STATUSES);
        $objectsByType = $this->groupCounts(LearningObject::query(), 'type', self::OBJECT_TYPES);
        $objectsByTypeAndStatus = $this->objectsByTypeAndStatus();

        $queuedJobs = DB::table('jobs')->count();
        $failedJobs = DB::table('failed_jobs')->count();

        $recentAudit = AdminAuditLog::query()
            ->with(['administrator:id,name,email', 'targetUser:id,name,email'])
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn (AdminAuditLog $log) => $this->auditRow($log));

        $aiHealth = $rag->health();
        $dbHealth = $this->databaseHealth();
        $totalVectors = Schema::hasTable('document_vector_references')
            ? DocumentVectorReference::query()->count()
            : 0;

        return response()->json([
            'range_days' => $days,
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
                'learning_objects_by_type_and_status' => $objectsByTypeAndStatus,
                'learning_events_last_7_days' => LearningEvent::query()->where('occurred_at', '>=', now()->subDays(7))->count(),
            ],
            'operations' => [
                'queued_jobs' => $queuedJobs,
                'failed_jobs' => $failedJobs,
                'documents_processing' => TeachingDocument::query()->where('processing_status', 'processing')->count(),
                'documents_failed' => TeachingDocument::query()->where('processing_status', 'failed')->count(),
                'active_document_runs' => DocumentProcessingRun::query()->whereIn('status', ['queued', 'processing'])->count(),
                'active_generation_runs' => LearningObjectGenerationRun::query()->whereIn('status', ['queued', 'generating'])->count(),
                // Learning objects whose latest attempt failed; a failed run fixed by a later retry no longer counts.
                'failed_generation_runs' => LearningObject::query()->whereHas('latestGenerationRun', fn ($run) => $run->where('status', 'failed'))->count(),
            ],
            'charts' => $this->buildCharts($days, $since),
            'system_health' => [
                'database' => $dbHealth,
                'ai_service' => $aiHealth,
                'vector_store' => [
                    'ok' => (bool) ($aiHealth['ok'] ?? false),
                    'total_vectors' => $totalVectors,
                ],
                'queue' => [
                    'ok' => $failedJobs === 0,
                    'queued_jobs' => $queuedJobs,
                    'failed_jobs' => $failedJobs,
                ],
            ],
            'recent_users' => User::query()
                ->select(['id', 'name', 'email', 'role', 'account_status', 'created_at'])
                ->latest()
                ->limit(6)
                ->get(),
            'recent_admin_activity' => $recentAudit,
        ]);
    }

    /** Đếm số lượng bản ghi theo từng giá trị khóa của một cột chỉ định. */
    private function groupCounts($query, string $column, array $keys): array
    {
        $counts = $query->selectRaw("{$column} as item_key, COUNT(*) as aggregate")
            ->groupBy($column)
            ->pluck('aggregate', 'item_key');

        return collect($keys)->mapWithKeys(fn (string $key) => [$key => (int) ($counts[$key] ?? 0)])->all();
    }

    /** Thống kê ma trận số lượng học liệu theo từng loại và trạng thái. */
    private function objectsByTypeAndStatus(): array
    {
        $rows = LearningObject::query()
            ->selectRaw('type, status, COUNT(*) as aggregate')
            ->groupBy('type', 'status')
            ->get();

        $matrix = [];
        foreach (self::OBJECT_TYPES as $type) {
            $matrix[$type] = array_fill_keys(self::OBJECT_STATUSES, 0);
        }

        foreach ($rows as $row) {
            if (isset($matrix[$row->type][$row->status])) {
                $matrix[$row->type][$row->status] = (int) $row->aggregate;
            }
        }

        return $matrix;
    }

    /** Xây dựng dữ liệu biểu đồ xu hướng hoạt động và pipeline xử lý theo ngày. */
    private function buildCharts(int $days, Carbon $since): array
    {
        $dates = [];
        for ($i = 0; $i < $days; $i++) {
            $dates[] = $since->copy()->addDays($i)->toDateString();
        }

        $eventsByDate = $this->countByDate(
            LearningEvent::query()->where('occurred_at', '>=', $since)->pluck('occurred_at')
        );
        $usersByDate = $this->countByDate(
            User::query()->where('created_at', '>=', $since)->pluck('created_at')
        );

        $docRuns = DocumentProcessingRun::query()
            ->where('created_at', '>=', $since)
            ->get(['status', 'created_at', 'started_at', 'finished_at']);

        $genRuns = LearningObjectGenerationRun::query()
            ->where('created_at', '>=', $since)
            ->get(['status', 'created_at', 'started_at', 'finished_at']);

        $genRunsByDate = $this->countByDate($genRuns->pluck('created_at'));

        $docSucceededByDate = $this->countByDate(
            $docRuns->where('status', 'processed')->pluck('created_at')
        );
        $docFailedByDate = $this->countByDate(
            $docRuns->where('status', 'failed')->pluck('created_at')
        );
        $genSucceededByDate = $this->countByDate(
            $genRuns->where('status', 'completed')->pluck('created_at')
        );
        $genFailedByDate = $this->countByDate(
            $genRuns->where('status', 'failed')->pluck('created_at')
        );

        $activityTrend = [];
        $pipelineTrend = [];
        foreach ($dates as $date) {
            $activityTrend[] = [
                'date' => $date,
                'learning_events' => $eventsByDate[$date] ?? 0,
                'new_users' => $usersByDate[$date] ?? 0,
                'generation_runs' => $genRunsByDate[$date] ?? 0,
            ];
            $pipelineTrend[] = [
                'date' => $date,
                'doc_succeeded' => $docSucceededByDate[$date] ?? 0,
                'doc_failed' => $docFailedByDate[$date] ?? 0,
                'gen_succeeded' => $genSucceededByDate[$date] ?? 0,
                'gen_failed' => $genFailedByDate[$date] ?? 0,
            ];
        }

        return [
            'activity_trend' => $activityTrend,
            'pipeline_trend' => $pipelineTrend,
            'avg_doc_seconds' => $this->averageDurationSeconds($docRuns->where('status', 'processed')),
            'avg_gen_seconds' => $this->averageDurationSeconds($genRuns->where('status', 'completed')),
        ];
    }

    /** Nhóm và đếm số lượng mốc thời gian theo từng ngày (YYYY-MM-DD). */
    private function countByDate(Collection $timestamps): array
    {
        $counts = [];
        foreach ($timestamps as $timestamp) {
            if (! $timestamp) {
                continue;
            }
            $date = Carbon::parse($timestamp)->toDateString();
            $counts[$date] = ($counts[$date] ?? 0) + 1;
        }

        return $counts;
    }

    /** Tính thời lượng chạy trung bình (tính bằng giây) của các lượt xử lý đã hoàn thành. */
    private function averageDurationSeconds(Collection $runs): ?float
    {
        $durations = [];
        foreach ($runs as $run) {
            if ($run->started_at && $run->finished_at) {
                $durations[] = max(0, $run->started_at->diffInSeconds($run->finished_at));
            }
        }

        if ($durations === []) {
            return null;
        }

        return round(array_sum($durations) / count($durations), 1);
    }

    /** Kiểm tra kết nối cơ sở dữ liệu hiện tại và trả về trạng thái hoạt động. */
    private function databaseHealth(): array
    {
        $driver = config('database.default');
        try {
            DB::select('select 1');

            return ['ok' => true, 'driver' => $driver];
        } catch (\Throwable) {
            return ['ok' => false, 'driver' => $driver];
        }
    }

    /** Chuẩn hóa dữ liệu một bản ghi nhật ký kiểm toán gần đây cho bảng điều khiển. */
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
