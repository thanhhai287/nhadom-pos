<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Đăng xuất ngay những phiên đăng nhập của tài khoản đã bị chuyển sang "Ngừng hoạt động"
 * (users.is_active khác 1), kể cả khi phiên được tạo trước lúc tài khoản bị khóa.
 */
class EnsureUserIsActive
{
    public const MESSAGE = 'Tài khoản của bạn đã bị ngừng hoạt động. Vui lòng liên hệ quản trị viên.';

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $user = $guard->user();

        if ($user !== null && (int) $user->is_active !== 1) {
            $guard->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => self::MESSAGE], 401);
            }

            return redirect()->route('login')->with('account_deactivated', self::MESSAGE);
        }

        return $next($request);
    }
}
