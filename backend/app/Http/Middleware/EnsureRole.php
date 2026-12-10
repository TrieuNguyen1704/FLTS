<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * Kiểm tra người dùng đã đăng nhập có thuộc một trong các vai trò được phép thực hiện request hay không.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // This is a backend gate; hiding a Vue navigation link is only a usability measure.
        if (!$request->user() || !in_array($request->user()->role, $roles, true)) {
            return response()->json(['message' => 'Bạn không có quyền thực hiện thao tác này.'], 403);
        }

        return $next($request);
    }
}
