<?php

use App\Http\Middleware\AuthenticateToken;
use App\Http\Middleware\EnsureRole;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Tạo phản hồi JSON 429 chuẩn hóa bằng tiếng Việt cho các bộ giới hạn tần suất.
 * Builds the 429 body every named limiter returns, so the SPA can show one Vietnamese message.
 */
$tooManyRequests = fn (string $message) => function (Request $request, array $headers) use ($message) {
    $retryAfter = (int) ($headers['Retry-After'] ?? 60);

    return response()->json([
        'message' => $message.' Vui lòng thử lại sau '.$retryAfter.' giây.',
        'code' => 'RATE_LIMITED',
        'retry_after' => $retryAfter,
    ], 429, $headers);
};

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(api: __DIR__.'/../routes/api.php', health: '/up')
    // Cấu hình middleware xác thực token, phân quyền vai trò và proxy tin cậy
    ->withMiddleware(function (Middleware $middleware) {
        // Route aliases keep the API's authentication and role boundary explicit in routes/api.php.
        $middleware->alias([
            'auth.token' => AuthenticateToken::class,
            'role' => EnsureRole::class,
        ]);
        // Laravel sorts ThrottleRequests ahead of unlisted middleware. Listing the token check before it
        // makes per-user limiters see the authenticated user instead of falling back to the shared IP.
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: AuthenticateToken::class);
        // Behind Caddy and the web Nginx every request comes from a proxy, so per-IP limits would be shared
        // by all users. Production lists the Docker networks here; unset (local) trusts no proxy.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies);
        }
    })
    // Chuẩn hóa thông báo lỗi JSON tiếng Việt cho các ngoại lệ HTTP trên API
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*'));

        // HTTP errors raised without a message (abort(404), missing route-bound models, Laravel's own
        // "This action is unauthorized.") would reach the SPA in English, and with APP_DEBUG they can
        // name internal model classes. Messages written by the controllers are kept as they are.
        $vietnamese = [
            401 => 'Vui lòng đăng nhập để tiếp tục.',
            403 => 'Bạn không có quyền thực hiện thao tác này.',
            404 => 'Không tìm thấy dữ liệu được yêu cầu.',
            405 => 'Thao tác này không được hỗ trợ.',
            409 => 'Dữ liệu vừa thay đổi. Vui lòng tải lại trang rồi thử lại.',
            419 => 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang.',
            500 => 'Hệ thống đang gặp sự cố. Vui lòng thử lại sau.',
            503 => 'Hệ thống tạm thời không khả dụng. Vui lòng thử lại sau.',
        ];
        $isFrameworkDefault = fn (string $message) => $message === ''
            || in_array($message, ['This action is unauthorized.', 'Unauthenticated.', 'Not Found', 'Forbidden', 'Server Error', 'Method Not Allowed', 'Service Unavailable'], true)
            || str_starts_with($message, 'No query results for model')
            || str_starts_with($message, 'The route ');
        $exceptions->render(function (Throwable $exception, Request $request) use ($vietnamese, $isFrameworkDefault) {
            if (!$request->is('api/*')) {
                return null;
            }
            if ($exception instanceof ModelNotFoundException) {
                return response()->json(['message' => $vietnamese[404]], 404);
            }
            if ($exception instanceof AuthorizationException) {
                return response()->json(['message' => $vietnamese[403]], 403);
            }
            if ($exception instanceof HttpExceptionInterface) {
                $status = $exception->getStatusCode();
                if (isset($vietnamese[$status]) && $isFrameworkDefault($exception->getMessage())) {
                    return response()->json(['message' => $vietnamese[$status]], $status, $exception->getHeaders());
                }
            }
            return null;
        });
    })
    // Đăng ký các bộ giới hạn tần suất (rate limiter) cho xác thực và tác vụ AI
    ->booted(function () use ($tooManyRequests) {
        // Giới hạn đăng nhập theo cặp email+IP và theo IP tổng để chống dò mật khẩu
        // Limits are sized for a classroom demo: a whole class may share one public IP (NAT),
        // so per-IP ceilings stay generous while per-account and per-email keys stay tight.
        RateLimiter::for('auth-login', fn (Request $request) => [
            Limit::perMinute(5)
                ->by('login:'.strtolower((string) $request->input('email')).'|'.$request->ip())
                ->response($tooManyRequests('Bạn đã đăng nhập sai quá nhiều lần.')),
            Limit::perMinute(30)->by('login-ip:'.$request->ip())
                ->response($tooManyRequests('Có quá nhiều lượt đăng nhập từ địa chỉ này.')),
        ]);

        // Giới hạn đổi mật khẩu theo tài khoản để tránh lạm dụng token bị lộ
        // Changing the password checks the current one, so it is a password-guessing surface for a stolen token.
        RateLimiter::for('auth-password-change', fn (Request $request) => Limit::perMinute(5)
            ->by('password-change:'.($request->user()?->id ?? $request->ip()))
            ->response($tooManyRequests('Bạn đã thử đổi mật khẩu quá nhiều lần.')));
        // Giới hạn tải lên ảnh đại diện/ảnh bìa do xử lý giải mã/nén ảnh bằng GD tốn tài nguyên
        // Each avatar upload is decoded and re-encoded with GD, so it is rate limited per account.
        RateLimiter::for('avatar-upload', fn (Request $request) => Limit::perMinute(10)
            ->by('avatar-upload:'.($request->user()?->id ?? $request->ip()))
            ->response($tooManyRequests('Bạn đã đổi ảnh đại diện quá nhiều lần.')));

        // Giới hạn đăng ký tài khoản mới theo địa chỉ IP
        RateLimiter::for('auth-register', fn (Request $request) => Limit::perHour(20)
            ->by('register:'.$request->ip())
            ->response($tooManyRequests('Có quá nhiều tài khoản được tạo từ địa chỉ này.')));

        // Giới hạn gửi yêu cầu đặt lại mật khẩu theo email và theo IP
        RateLimiter::for('auth-password-reset-request', fn (Request $request) => [
            Limit::perMinute(3)
                ->by('reset:'.strtolower((string) $request->input('email')))
                ->response($tooManyRequests('Bạn đã yêu cầu đặt lại mật khẩu quá nhiều lần.')),
            Limit::perHour(30)->by('reset-ip:'.$request->ip())
                ->response($tooManyRequests('Có quá nhiều yêu cầu đặt lại mật khẩu từ địa chỉ này.')),
        ]);

        // Giới hạn gửi lại email xác thực tài khoản theo email và theo IP
        RateLimiter::for('auth-verify-resend', fn (Request $request) => [
            Limit::perMinute(2)->by('verify-resend:'.strtolower((string) $request->input('email')))
                ->response($tooManyRequests('Bạn đã yêu cầu gửi lại thư kích hoạt quá nhiều lần.')),
            Limit::perHour(30)->by('verify-resend-ip:'.$request->ip())
                ->response($tooManyRequests('Có quá nhiều yêu cầu gửi thư kích hoạt từ địa chỉ này.')),
        ]);

        // Giới hạn gửi mật khẩu mới để tránh thử sai token đặt lại mật khẩu
        // Submitting the new password: the 64-character token is the real guard, this only stops brute force.
        RateLimiter::for('auth-password-reset', fn (Request $request) => Limit::perMinute(10)
            ->by('reset-submit:'.$request->ip())
            ->response($tooManyRequests('Bạn đã thử đặt lại mật khẩu quá nhiều lần.')));

        // Giới hạn tạo học liệu AI theo phút và theo giờ để bảo vệ hạn mức Gemini
        // Each generation call spends paid Gemini quota and occupies the generation queue.
        RateLimiter::for('ai-generation', fn (Request $request) => [
            Limit::perMinute(6)->by('generation:'.($request->user()?->id ?? $request->ip()))
                ->response($tooManyRequests('Bạn đang tạo học liệu quá nhanh.')),
            Limit::perHour(60)->by('generation-hour:'.($request->user()?->id ?? $request->ip()))
                ->response($tooManyRequests('Bạn đã dùng hết lượt tạo học liệu trong giờ này.')),
        ]);

        // Giới hạn xem trước nguồn tài liệu khi giảng viên nhập chủ đề
        // Source preview is called while the lecturer edits the topic, so it allows more calls than generation.
        RateLimiter::for('ai-source-preview', fn (Request $request) => Limit::perMinute(20)
            ->by('source-preview:'.($request->user()?->id ?? $request->ip()))
            ->response($tooManyRequests('Bạn đang kiểm tra nguồn quá nhanh.')));

        // Giới hạn tần suất hỏi đáp trợ lý học tập theo tài khoản
        RateLimiter::for('study-qa', fn (Request $request) => Limit::perMinute(20)
            ->by('study-qa:'.($request->user()?->id ?? $request->ip()))
            ->response($tooManyRequests('Bạn đang hỏi trợ lý giáo trình quá nhanh.')));
    })
    ->create();
