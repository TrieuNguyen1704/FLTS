<?php

namespace App\Http\Controllers;

use App\Mail\LecturerApprovedMail;
use App\Models\AdminAuditLog;
use App\Models\LearningEvent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AdminUserController
{
    private const ACCOUNT_COUNTS = [
        'courses', 'enrolledCourses', 'uploadedDocuments', 'learningObjects',
        'quizAttempts', 'learningEvents',
    ];

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', 'in:'.implode(',', User::ROLES)],
            'status' => ['nullable', 'in:active,suspended,pending'],
            'sort' => ['nullable', 'in:name,email,role,account_status,created_at'],
            'direction' => ['nullable', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $query = trim((string) ($data['q'] ?? ''));
        $sort = $data['sort'] ?? 'created_at';
        $direction = $data['direction'] ?? 'desc';
        $perPage = (int) ($data['per_page'] ?? 20);

        $users = User::query()
            ->select(['id', 'name', 'email', 'role', 'account_status', 'created_at', 'updated_at'])
            ->withCount(self::ACCOUNT_COUNTS)
            ->when($query !== '', fn ($builder) => $builder->where(function ($matching) use ($query) {
                $matching->where('name', 'like', "%{$query}%")->orWhere('email', 'like', "%{$query}%");
            }))
            ->when($data['role'] ?? null, fn ($builder, $role) => $builder->where('role', $role))
            ->when($data['status'] ?? null, fn ($builder, $status) => $builder->where('account_status', $status))
            ->orderBy($sort, $direction)
            ->orderBy('id')
            ->paginate($perPage);

        return response()->json([
            // Keep the top-level array for compatibility with the original Sprint 1 client.
            'users' => collect($users->items())->map(fn (User $user) => $this->accountRow($user))->values(),
            'pagination' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
            ],
            'filters' => [
                'roles' => User::ROLES,
                'statuses' => ['active', 'suspended', 'pending'],
            ],
        ]);
    }

    public function show(User $user): JsonResponse
    {
        $user->loadCount(self::ACCOUNT_COUNTS);
        $user->load([
            'courses:id,name,code,lecturer_id,created_at',
            'enrolledCourses:id,name,code',
        ]);
        $lastActivity = LearningEvent::query()->where('user_id', $user->id)->max('occurred_at');
        $auditLogs = AdminAuditLog::query()
            ->with('administrator:id,name,email')
            ->where('target_user_id', $user->id)
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (AdminAuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'before_values' => $log->before_values,
                'after_values' => $log->after_values,
                'administrator' => $log->administrator,
                'created_at' => $log->created_at?->toISOString(),
            ]);

        return response()->json([
            'user' => $this->accountRow($user),
            'impact' => $this->impact($user),
            'owned_courses' => $user->courses->map->only(['id', 'name', 'code', 'created_at'])->values(),
            'enrolled_courses' => $user->enrolledCourses->map->only(['id', 'name', 'code'])->values(),
            'last_learning_activity_at' => $lastActivity,
            'audit_logs' => $auditLogs,
        ]);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'role' => ['sometimes', 'required', 'in:'.implode(',', User::ROLES)],
            'account_status' => ['sometimes', 'required', 'in:active,suspended'],
        ]);

        abort_if($data === [], 422, 'Hãy chọn vai trò hoặc trạng thái tài khoản cần cập nhật.');
        $actor = $request->user();

        // Self-management is intentionally blocked so the acting Admin cannot remove their own access.
        abort_if($actor->id === $user->id, 422, 'Bạn không thể tự đổi vai trò hoặc trạng thái tài khoản của chính mình.');

        $nextRole = $data['role'] ?? $user->role;
        $nextStatus = $data['account_status'] ?? $user->account_status;
        if ($user->role === 'admin' && $user->account_status === 'active'
            && ($nextRole !== 'admin' || $nextStatus !== 'active')) {
            $otherActiveAdmins = User::query()->where('role', 'admin')->where('account_status', 'active')->whereKeyNot($user->id)->exists();
            abort_unless($otherActiveAdmins, 422, 'Hệ thống phải còn ít nhất một tài khoản Quản trị viên đang hoạt động.');
        }

        $before = ['role' => $user->role, 'account_status' => $user->account_status];
        $after = ['role' => $nextRole, 'account_status' => $nextStatus];
        $roleChanged = $before['role'] !== $after['role'];
        $statusChanged = $before['account_status'] !== $after['account_status'];

        $audit = DB::transaction(function () use ($request, $actor, $user, $data, $before, $after, $roleChanged, $statusChanged) {
            $user->update($data);

            // A role change or suspension ends the existing session so the next login receives current permissions.
            if ($roleChanged || $user->account_status !== 'active') {
                $user->forceFill(['api_token_hash' => null])->save();
            }

            if (!$roleChanged && !$statusChanged) {
                return null;
            }

            return AdminAuditLog::create([
                'admin_id' => $actor->id,
                'target_user_id' => $user->id,
                'action' => $roleChanged && $statusChanged
                    ? 'account_role_and_status_changed'
                    : ($roleChanged ? 'account_role_changed' : 'account_status_changed'),
                'before_values' => $before,
                'after_values' => $after,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            ]);
        });

        // After the commit, so a mail failure never rolls back the approval; the lecturer can still just log in.
        if ($before['account_status'] === 'pending' && $after['account_status'] === 'active') {
            try {
                Mail::to($user->email)->send(new LecturerApprovedMail($user));
            } catch (\Throwable $e) {
                Log::warning('Failed to send lecturer approval email: '.$e->getMessage());
            }
        }

        $user->refresh()->loadCount(self::ACCOUNT_COUNTS);

        return response()->json([
            'user' => $this->accountRow($user),
            'impact' => $this->impact($user),
            'audit_id' => $audit?->id,
        ]);
    }

    private function accountRow(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'account_status' => $user->account_status,
            'created_at' => $user->created_at?->toISOString(),
            'updated_at' => $user->updated_at?->toISOString(),
            'impact' => $this->impact($user),
        ];
    }

    private function impact(User $user): array
    {
        return [
            'owned_courses' => (int) ($user->courses_count ?? 0),
            'enrolled_courses' => (int) ($user->enrolled_courses_count ?? 0),
            'uploaded_documents' => (int) ($user->uploaded_documents_count ?? 0),
            'created_learning_objects' => (int) ($user->learning_objects_count ?? 0),
            'quiz_attempts' => (int) ($user->quiz_attempts_count ?? 0),
            'learning_events' => (int) ($user->learning_events_count ?? 0),
        ];
    }
}
