<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Quản lý người dùng (quyền users.manage). Không xóa cứng: khóa tài khoản để giữ lịch sử thao tác. */
class UserController extends Controller
{
    public function index()
    {
        return User::with('roles:id,name,label')->orderBy('id')
            ->paginate(30, ['id', 'name', 'email', 'is_active', 'last_login_at', 'created_at']);
    }

    public function roles()
    {
        return Role::orderBy('id')->get(['id', 'name', 'label']);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10', 'max:100'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $user = DB::transaction(function () use ($d) {
            $u = User::create(['name' => $d['name'], 'email' => $d['email'], 'password' => $d['password'], 'is_active' => $d['is_active'] ?? true]);
            $u->roles()->sync([$d['role_id']]);
            return $u;
        });
        return response()->json($user->load('roles:id,name,label'), 201);
    }

    public function update(Request $r, User $user)
    {
        $d = $r->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'email' => ['sometimes', 'required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:10', 'max:100'],
            'role_id' => ['sometimes', 'required', 'integer', 'exists:roles,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $newRole = isset($d['role_id']) ? (int) $d['role_id'] : null;
        $newActive = array_key_exists('is_active', $d) ? filter_var($d['is_active'], FILTER_VALIDATE_BOOLEAN) : null;

        // Không tự khóa hoặc tự đổi vai trò của chính mình (tránh mất quyền quản trị).
        if ($user->id === $r->user()->id) {
            if ($newActive === false) {
                return $this->deny('Bạn không thể tự khóa tài khoản của mình.');
            }
            if ($newRole !== null && !$user->roles()->where('roles.id', $newRole)->exists()) {
                return $this->deny('Bạn không thể tự đổi vai trò của mình.');
            }
        }
        if ($this->removesLastOwner($user, $newRole, $newActive)) {
            return $this->deny('Phải còn ít nhất một chủ sở hữu đang hoạt động.');
        }

        DB::transaction(function () use ($user, $d, $newRole, $newActive) {
            $fill = array_intersect_key($d, array_flip(['name', 'email']));
            if ($newActive !== null) {
                $fill['is_active'] = $newActive;
            }
            if (!empty($d['password'])) {
                $fill['password'] = $d['password'];
            }
            $user->fill($fill)->save();
            if ($newRole !== null) {
                $user->roles()->sync([$newRole]);
            }
        });

        // Khóa, đổi mật khẩu hoặc đổi vai trò: buộc đăng nhập lại ngay trên mọi thiết bị.
        if ($newActive === false || !empty($d['password']) || $newRole !== null) {
            $this->revokeSessions($user);
        }
        return $user->fresh()->load('roles:id,name,label');
    }

    private function removesLastOwner(User $target, ?int $newRole, ?bool $newActive): bool
    {
        $ownerId = Role::where('name', 'owner')->value('id');
        $isActiveOwner = $target->is_active && $target->roles()->where('roles.id', $ownerId)->exists();
        if (!$isActiveOwner) {
            return false;
        }
        $stillOwner = $newRole === null || $newRole === $ownerId;
        $stillActive = $newActive ?? true;
        if ($stillOwner && $stillActive) {
            return false;
        }
        $others = User::where('id', '!=', $target->id)->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('roles.id', $ownerId))->count();
        return $others === 0;
    }

    private function revokeSessions(User $user): void
    {
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    private function deny(string $msg)
    {
        return response()->json(['message' => $msg], 422);
    }
}
