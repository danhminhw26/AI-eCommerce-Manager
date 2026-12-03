<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Dùng: ->middleware('permission:products.view') hoặc nhiều quyền (chỉ cần một quyền là đủ). */
class CheckPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions)
    {
        $user = $request->user();
        if (!$user || !$user->is_active) {
            abort(403, 'Tài khoản không có quyền truy cập.');
        }
        foreach ($permissions as $p) {
            if ($user->hasPermission($p)) {
                return $next($request);
            }
        }
        abort(403, 'Bạn không có quyền thực hiện thao tác này.');
    }
}
