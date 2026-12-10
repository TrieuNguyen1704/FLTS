<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateToken
{
    /**
     * Xác thực bearer token của request, kiểm tra trạng thái tài khoản hoạt động và gán user vào request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (!$token) {
            return response()->json(['message' => 'Vui lòng đăng nhập để tiếp tục.'], 401);
        }

        // Compare a derived value because the raw bearer token is deliberately never persisted.
        $user = User::where('api_token_hash', hash('sha256', $token))->first();
        // A suspended account loses access immediately even when a browser still holds its prior bearer token.
        if ($user && $user->account_status !== 'active') {
            $user->forceFill(['api_token_hash' => null])->save();
            $user = null;
        }
        if (!$user) {
            return response()->json(['message' => 'Phiên đăng nhập đã hết hoặc tài khoản vừa đăng nhập ở nơi khác. Vui lòng đăng nhập lại.'], 401);
        }

        $request->setUserResolver(fn () => $user);
        return $next($request);
    }
}
