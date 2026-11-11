<?php

use App\Http\Middleware\AuthenticateToken;
use App\Http\Middleware\EnsureRole;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\RateLimiter;

/**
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
    ->withMiddleware(function (Middleware $middleware) {
        // Route aliases keep the API's authentication and role boundary explicit in routes/api.php.
        $middleware->alias([
            'auth.token' => AuthenticateToken::class,
            'role' => EnsureRole::class,
        ]);
        // Laravel sorts ThrottleRequests ahead of unlisted middleware. Listing the token check before it
        // makes per-user limiters see the authenticated user instead of falling back to the shared IP.
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: AuthenticateToken::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*'));
    })
    ->booted(function () use ($tooManyRequests) {
        // Limits are sized for a classroom demo: a whole class may share one public IP (NAT),
        // so per-IP ceilings stay generous while per-account and per-email keys stay tight.
        RateLimiter::for('auth-login', fn (Request $request) => [
            Limit::perMinute(5)
                ->by('login:'.strtolower((string) $request->input('email')).'|'.$request->ip())
                ->response($tooManyRequests('Bạn đã đăng nhập sai quá nhiều lần.')),
            Limit::perMinute(30)->by('login-ip:'.$request->ip())
                ->response($tooManyRequests('Có quá nhiều lượt đăng nhập từ địa chỉ này.')),
        ]);

        RateLimiter::for('auth-register', fn (Request $request) => Limit::perHour(20)
            ->by('register:'.$request->ip())
            ->response($tooManyRequests('Có quá nhiều tài khoản được tạo từ địa chỉ này.')));

        RateLimiter::for('auth-password-reset-request', fn (Request $request) => [
            Limit::perMinute(3)
                ->by('reset:'.strtolower((string) $request->input('email')))
                ->response($tooManyRequests('Bạn đã yêu cầu đặt lại mật khẩu quá nhiều lần.')),
            Limit::perHour(30)->by('reset-ip:'.$request->ip())
                ->response($tooManyRequests('Có quá nhiều yêu cầu đặt lại mật khẩu từ địa chỉ này.')),
        ]);

        // Submitting the new password: the 64-character token is the real guard, this only stops brute force.
        RateLimiter::for('auth-password-reset', fn (Request $request) => Limit::perMinute(10)
            ->by('reset-submit:'.$request->ip())
            ->response($tooManyRequests('Bạn đã thử đặt lại mật khẩu quá nhiều lần.')));

        // Each generation call spends paid Gemini quota and occupies the generation queue.
        RateLimiter::for('ai-generation', fn (Request $request) => [
            Limit::perMinute(6)->by('generation:'.($request->user()?->id ?? $request->ip()))
                ->response($tooManyRequests('Bạn đang tạo học liệu quá nhanh.')),
            Limit::perHour(60)->by('generation-hour:'.($request->user()?->id ?? $request->ip()))
                ->response($tooManyRequests('Bạn đã dùng hết lượt tạo học liệu trong giờ này.')),
        ]);

        // Source preview is called while the lecturer edits the topic, so it allows more calls than generation.
        RateLimiter::for('ai-source-preview', fn (Request $request) => Limit::perMinute(20)
            ->by('source-preview:'.($request->user()?->id ?? $request->ip()))
            ->response($tooManyRequests('Bạn đang kiểm tra nguồn quá nhanh.')));
    })
    ->create();
