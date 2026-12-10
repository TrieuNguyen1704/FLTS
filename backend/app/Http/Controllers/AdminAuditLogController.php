<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminAuditLogController
{
    /** Lấy danh sách nhật ký kiểm toán quản trị có phân trang và bộ lọc. */
    public function index(Request $request): JsonResponse
    {
        $data = $this->validateFilters($request, true);
        $perPage = (int) ($data['per_page'] ?? 20);

        $logs = $this->filteredQuery($data)
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'audit_logs' => collect($logs->items())->map(fn (AdminAuditLog $log) => $this->row($log))->values(),
            'pagination' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
            'actions' => AdminAuditLog::query()->distinct()->orderBy('action')->pluck('action')->values(),
        ]);
    }

    /** Xuất tối đa 5000 bản ghi nhật ký kiểm toán ra tệp CSV UTF-8. */
    public function export(Request $request): StreamedResponse
    {
        $data = $this->validateFilters($request, false);
        $logs = $this->filteredQuery($data)->latest()->limit(5000)->get();
        $filename = 'flts-audit-logs-'.now()->toDateString().'.csv';

        return response()->streamDownload(function () use ($logs) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM ensures Excel opens Vietnamese characters cleanly.
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'ID', 'Thoi gian', 'Hanh dong', 'Quan tri vien', 'Email quan tri vien',
                'Doi tuong', 'Email doi tuong', 'Gia tri truoc', 'Gia tri sau', 'IP',
            ]);

            foreach ($logs as $log) {
                fputcsv($handle, [
                    $log->id,
                    $log->created_at?->toIso8601String() ?? '',
                    $log->action,
                    $log->administrator?->name ?? '',
                    $log->administrator?->email ?? '',
                    $log->targetUser?->name ?? '',
                    $log->targetUser?->email ?? '',
                    $log->before_values ? json_encode($log->before_values, JSON_UNESCAPED_UNICODE) : '',
                    $log->after_values ? json_encode($log->after_values, JSON_UNESCAPED_UNICODE) : '',
                    $log->ip_address ?? '',
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Xác thực các tham số lọc và phân trang cho nhật ký kiểm toán. */
    private function validateFilters(Request $request, bool $withPagination): array
    {
        $rules = [
            'q' => ['nullable', 'string', 'max:120'],
            'action' => ['nullable', 'string', 'max:64'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ];
        if ($withPagination) {
            $rules['page'] = ['nullable', 'integer', 'min:1'];
            $rules['per_page'] = ['nullable', 'integer', 'min:5', 'max:100'];
        }

        return $request->validate($rules);
    }

    /** Tạo truy vấn nhật ký kiểm toán đã áp dụng bộ lọc từ khóa, hành động và thời gian. */
    private function filteredQuery(array $data): Builder
    {
        $query = trim((string) ($data['q'] ?? ''));

        return AdminAuditLog::query()
            ->with(['administrator:id,name,email', 'targetUser:id,name,email'])
            ->when($query !== '', function ($builder) use ($query) {
                $builder->where(function ($matching) use ($query) {
                    $matching->whereHas('administrator', fn ($user) => $user
                        ->where('name', 'like', "%{$query}%")
                        ->orWhere('email', 'like', "%{$query}%"))
                        ->orWhereHas('targetUser', fn ($user) => $user
                            ->where('name', 'like', "%{$query}%")
                            ->orWhere('email', 'like', "%{$query}%"));
                });
            })
            ->when($data['action'] ?? null, fn ($builder, $action) => $builder->where('action', $action))
            ->when($data['from'] ?? null, fn ($builder, $from) => $builder->whereDate('created_at', '>=', $from))
            ->when($data['to'] ?? null, fn ($builder, $to) => $builder->whereDate('created_at', '<=', $to));
    }

    /** Chuẩn hóa dữ liệu một bản ghi nhật ký kiểm toán để trả về API. */
    private function row(AdminAuditLog $log): array
    {
        return [
            'id' => $log->id,
            'action' => $log->action,
            'before_values' => $log->before_values,
            'after_values' => $log->after_values,
            'ip_address' => $log->ip_address,
            'administrator' => $log->administrator,
            'target_user' => $log->targetUser,
            'created_at' => $log->created_at?->toISOString(),
        ];
    }
}
