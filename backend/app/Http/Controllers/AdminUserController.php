<?php

namespace App\Http\Controllers;

use App\Mail\LecturerApprovedMail;
use App\Mail\LecturerRejectedMail;
use App\Mail\WelcomeMail;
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

    /** Lấy danh sách người dùng có lọc, sắp xếp và phân trang cho quản trị viên. */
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
            ->select(['id', 'name', 'email', 'role', 'account_status', 'email_verified_at', 'created_at', 'updated_at'])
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

    /** Xem chi tiết thông tin tài khoản, khóa học liên quan và nhật ký kiểm toán của người dùng. */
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

    /** Cập nhật vai trò hoặc trạng thái tài khoản người dùng và ghi nhận nhật ký kiểm toán. */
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

    /** Thu hồi phiên đăng nhập hiện tại của một tài khoản người dùng. */
    public function revokeSession(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();
        abort_if($actor->id === $user->id, 422, 'Bạn không thể tự thu hồi phiên đăng nhập của chính mình.');

        $hadToken = $user->api_token_hash !== null;
        $audit = DB::transaction(function () use ($request, $actor, $user, $hadToken) {
            $user->forceFill(['api_token_hash' => null])->save();

            return AdminAuditLog::create([
                'admin_id' => $actor->id,
                'target_user_id' => $user->id,
                'action' => 'account_session_revoked',
                'before_values' => ['has_active_session' => $hadToken],
                'after_values' => ['has_active_session' => false],
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            ]);
        });

        return response()->json([
            'message' => 'Đã thu hồi phiên đăng nhập của tài khoản.',
            'audit_id' => $audit->id,
        ]);
    }

    /** Gửi lại email xác minh cho tài khoản chưa kích hoạt email. */
    public function resendVerification(Request $request, User $user): JsonResponse
    {
        abort_if($user->email_verified_at !== null, 422, 'Tài khoản này đã xác minh email rồi.');

        try {
            Mail::to($user->email)->send(new WelcomeMail($user));
        } catch (\Throwable $e) {
            Log::warning('Failed to resend verification email: '.$e->getMessage());
        }

        $audit = AdminAuditLog::create([
            'admin_id' => $request->user()->id,
            'target_user_id' => $user->id,
            'action' => 'account_verification_resent',
            'before_values' => ['email_verified_at' => null],
            'after_values' => ['email' => $user->email],
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
        ]);

        return response()->json([
            'message' => 'Đã gửi lại email xác minh cho tài khoản.',
            'audit_id' => $audit->id,
        ]);
    }

    /** Từ chối tài khoản giảng viên đang chờ duyệt, chuyển sang tạm khóa và gửi email thông báo. */
    public function reject(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        abort_if($user->account_status !== 'pending', 422, 'Chỉ có thể từ chối tài khoản đang ở trạng thái chờ duyệt.');

        $reason = trim($data['reason']);
        $before = ['account_status' => $user->account_status];
        $after = ['account_status' => 'suspended', 'reason' => $reason];

        $audit = DB::transaction(function () use ($request, $user, $before, $after) {
            $user->forceFill([
                'account_status' => 'suspended',
                'api_token_hash' => null,
            ])->save();

            return AdminAuditLog::create([
                'admin_id' => $request->user()->id,
                'target_user_id' => $user->id,
                'action' => 'lecturer_rejected',
                'before_values' => $before,
                'after_values' => $after,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            ]);
        });

        try {
            Mail::to($user->email)->send(new LecturerRejectedMail($user, $reason));
        } catch (\Throwable $e) {
            Log::warning('Failed to send lecturer rejection email: '.$e->getMessage());
        }

        $user->refresh()->loadCount(self::ACCOUNT_COUNTS);

        return response()->json([
            'user' => $this->accountRow($user),
            'impact' => $this->impact($user),
            'audit_id' => $audit->id,
            'message' => 'Đã từ chối tài khoản giảng viên.',
        ]);
    }

    /** Chuẩn hóa thông tin tài khoản người dùng kèm số liệu tác động để trả về API. */
    private function accountRow(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'account_status' => $user->account_status,
            'email_verified_at' => $user->email_verified_at?->toISOString(),
            'created_at' => $user->created_at?->toISOString(),
            'updated_at' => $user->updated_at?->toISOString(),
            'impact' => $this->impact($user),
        ];
    }

    /** Tổng hợp số liệu dữ liệu liên quan của một tài khoản người dùng. */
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
