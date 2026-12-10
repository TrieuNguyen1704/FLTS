<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Mail\PasswordResetMail;
use App\Mail\WelcomeMail;
use App\Services\AdminAlertService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class AuthController
{
    /** Đăng ký tài khoản mới cho sinh viên hoặc giảng viên và gửi email xác minh. */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(8)->letters()->numbers()],
            'role' => ['required', 'in:lecturer,student'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
            // Anyone can pick "lecturer" here, so lecturer accounts wait for an Admin to approve them.
            'account_status' => $data['role'] === 'lecturer' ? 'pending' : 'active',
            'email_verified_at' => null,
        ]);
        $this->sendVerificationMail($user);

        $message = 'Đã tạo tài khoản. Vui lòng mở email để kích hoạt trước khi đăng nhập.';
        if ($user->account_status === 'pending') {
            $message .= ' Tài khoản giảng viên cần quản trị viên duyệt thêm trước khi sử dụng.';
            try {
                app(AdminAlertService::class)->notifyPendingLecturer($user);
            } catch (\Throwable $e) {
                Log::warning('Failed to send pending lecturer alert: '.$e->getMessage());
            }
        }

        return response()->json(['user' => $user, 'message' => $message], 201);
    }

    /** Xác minh email từ liên kết trong thư chào mừng và chuyển hướng về trang đăng nhập. */
    public function verifyEmail(Request $request, User $user): RedirectResponse
    {
        $login = rtrim((string) env('FRONTEND_URL', 'http://localhost:8080'), '/').'/login?';
        // Relative signature: the link goes through the frontend proxy, so the host differs from APP_URL.
        if (! $request->hasValidSignature(false)) {
            return redirect($login.http_build_query(['verified' => 'invalid']));
        }
        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return redirect($login.http_build_query(['verified' => '1', 'email' => $user->email]));
    }

    /** Gửi lại email kích hoạt nếu tài khoản tồn tại, chưa xác minh và chưa bị khóa. */
    public function resendVerification(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $user = User::where('email', strtolower($data['email']))->first();
        // Neutral response, like password reset, so the endpoint cannot list registered emails.
        if ($user && ! $user->email_verified_at && $user->account_status !== 'suspended') {
            $this->sendVerificationMail($user);
        }

        return response()->json(['message' => 'Nếu email thuộc một tài khoản chưa kích hoạt, thư kích hoạt mới đã được gửi.']);
    }

    /** Gửi email chào mừng kèm liên kết xác minh tới người dùng mới đăng ký. */
    private function sendVerificationMail(User $user): void
    {
        try {
            Mail::to($user->email)->send(new WelcomeMail($user));
        } catch (\Throwable $e) {
            // The account stays usable later: the user can ask for the email again from the login page.
            Log::warning('Failed to send verification email: ' . $e->getMessage());
        }
    }

    /** Xác thực thông tin đăng nhập, kiểm tra trạng thái tài khoản và cấp API token. */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $user = User::where('email', strtolower($data['email']))->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Email hoặc mật khẩu không đúng.'], 422);
        }
        if ($user->account_status === 'suspended') {
            return response()->json(['message' => 'Tài khoản này đang bị tạm khóa.'], 403);
        }
        // Email first: an Admin should only spend time on lecturers whose mailbox is real.
        if (! $user->email_verified_at) {
            return response()->json([
                'message' => 'Tài khoản chưa được kích hoạt. Vui lòng mở email đăng ký và bấm vào liên kết kích hoạt.',
                'code' => 'email_unverified',
            ], 403);
        }
        if ($user->account_status !== 'active') {
            return response()->json([
                'message' => 'Tài khoản giảng viên đang chờ quản trị viên duyệt. Vui lòng thử lại sau.',
                'code' => 'account_pending',
            ], 403);
        }

        $token = Str::random(64);
        // Keep only a hash in MySQL so an accidental database export cannot replay an active bearer token.
        $user->forceFill(['api_token_hash' => hash('sha256', $token)])->save();

        return response()->json(['token' => $token, 'user' => $user]);
    }

    /** Trả về thông tin tài khoản của người dùng đang đăng nhập. */
    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user()]);
    }

    /** Cập nhật tên hiển thị, hồ sơ cá nhân và các tùy chọn riêng tư của người dùng. */
    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:300'],
            'links' => ['nullable', 'array', 'max:5'],
            'links.*.label' => ['nullable', 'string', 'max:40'],
            'links.*.url' => ['required', 'string', 'max:255', 'url:https'],
            'ranking_anonymous' => ['nullable', 'boolean'],
            'profile_visible' => ['nullable', 'boolean'],
            'show_email' => ['nullable', 'boolean'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 .()-]{8,20}$/'],
            'office_hours' => ['nullable', 'string', 'max:200'],
        ]);
        $user = $request->user();
        $profile = $user->profile ?? [];
        // Fields left out of the request keep their value, so the leaderboard can toggle anonymity alone.
        if ($request->has('bio')) {
            $profile['bio'] = trim((string) ($data['bio'] ?? '')) ?: null;
        }
        if ($request->has('links')) {
            $profile['links'] = array_values(array_map(fn ($link) => [
                'label' => trim((string) ($link['label'] ?? '')) ?: null,
                'url' => trim($link['url']),
            ], $data['links'] ?? []));
        }
        foreach (['phone', 'office_hours'] as $field) {
            if ($request->has($field)) {
                $profile[$field] = trim((string) ($data[$field] ?? '')) ?: null;
            }
        }
        foreach (['ranking_anonymous', 'profile_visible', 'show_email'] as $flag) {
            if ($request->has($flag)) {
                $profile[$flag] = (bool) $data[$flag];
            }
        }
        $user->update(['name' => trim($data['name']), 'profile' => $profile]);

        return response()->json(['user' => $user, 'message' => 'Đã cập nhật thông tin tài khoản.']);
    }

    /** Đổi mật khẩu tài khoản hiện tại và thu hồi phiên đăng nhập đang hoạt động. */
    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'max:72', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ]);
        $user = $request->user();
        if (!Hash::check($data['current_password'], $user->password)) {
            return response()->json([
                'message' => 'Mật khẩu hiện tại không đúng.',
                'errors' => ['current_password' => ['Mật khẩu hiện tại không đúng.']],
            ], 422);
        }

        // One token per account: clearing it signs the account out everywhere, this device included.
        $user->forceFill(['password' => Hash::make($data['password']), 'api_token_hash' => null])->save();

        return response()->json(['message' => 'Đã đổi mật khẩu. Vui lòng đăng nhập lại.']);
    }

    /** Đăng xuất người dùng bằng cách xóa token xác thực hiện tại. */
    public function logout(Request $request): JsonResponse
    {
        // This demo supports one active token per account; clearing it revokes the current session.
        $request->user()->forceFill(['api_token_hash' => null])->save();
        return response()->json(['message' => 'Đã đăng xuất.']);
    }

    /** Tạo mã đặt lại mật khẩu và gửi liên kết qua email cho tài khoản đang hoạt động. */
    public function requestPasswordReset(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $email = strtolower($data['email']);
        $user = User::where('email', $email)->first();

        // Keep this response neutral so callers cannot use the endpoint to enumerate registered accounts.
        if ($user && $user->account_status !== 'suspended') {
            $token = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $email],
                ['token' => hash('sha256', $token), 'expires_at' => CarbonImmutable::now()->addHour(), 'created_at' => CarbonImmutable::now()]
            );
            Mail::to($user->email)->send(new PasswordResetMail($user->email, $token));
        }

        return response()->json(['message' => 'Nếu email thuộc một tài khoản đang hoạt động, liên kết đặt lại mật khẩu đã được gửi.']);
    }

    /** Đặt lại mật khẩu mới bằng token hợp lệ và thu hồi toàn bộ phiên đăng nhập cũ. */
    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);
        $email = strtolower($data['email']);
        $record = DB::table('password_reset_tokens')->where('email', $email)->first();

        if (!$record || $record->expires_at < CarbonImmutable::now() || !hash_equals($record->token, hash('sha256', $data['token']))) {
            return response()->json(['message' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.'], 422);
        }

        DB::transaction(function () use ($email, $data) {
            User::where('email', $email)->update([
                'password' => Hash::make($data['password']),
                'api_token_hash' => null,
                'updated_at' => now(),
            ]);
            DB::table('password_reset_tokens')->where('email', $email)->delete();
        });

        return response()->json(['message' => 'Mật khẩu đã được đặt lại. Vui lòng đăng nhập.']);
    }
}
