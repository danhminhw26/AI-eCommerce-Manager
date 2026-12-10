<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin()
    {
        // Cài mới, chưa có tài khoản nào: đưa người dùng tới bước thiết lập (chỉ khi được bật).
        if (config('ecommerce.setup.allow_web') && !\App\Models\User::query()->exists()) {
            return redirect('/setup');
        }
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $cred = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        // Chỉ tài khoản đang hoạt động mới đăng nhập được. Throttle đã áp ở route.
        if (!Auth::attempt($cred + ['is_active' => true], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'Email hoặc mật khẩu không đúng.']);
        }
        $request->session()->regenerate();          // chống session fixation
        $request->user()->forceFill(['last_login_at' => now()])->save();
        return redirect()->intended('/');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    public function me(Request $request)
    {
        $u = $request->user();
        return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'permissions' => $u->permissionNames()];
    }
}
