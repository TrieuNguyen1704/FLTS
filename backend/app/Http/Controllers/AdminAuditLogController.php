<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAuditLogController
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'action' => ['nullable', 'string', 'max:64'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $query = trim((string) ($data['q'] ?? ''));
        $perPage = (int) ($data['per_page'] ?? 20);

        $logs = AdminAuditLog::query()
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
            ->when($data['to'] ?? null, fn ($builder, $to) => $builder->whereDate('created_at', '<=', $to))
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
