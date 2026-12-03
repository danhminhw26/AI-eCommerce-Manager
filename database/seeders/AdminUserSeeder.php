<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

// Tài khoản quản trị lấy từ .env, không có mật khẩu mặc định trong mã nguồn.
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');
        if (!$email || !$password || strlen($password) < 10) {
            throw new RuntimeException('Hãy đặt ADMIN_EMAIL và ADMIN_PASSWORD (tối thiểu 10 ký tự) trong .env trước khi seed.');
        }
        $user = User::firstOrNew(['email' => $email]);
        if (!$user->exists) {
            $user->fill(['name' => env('ADMIN_NAME', 'Quản trị viên'), 'password' => $password, 'is_active' => true])->save();
        }
        $user->roles()->syncWithoutDetaching([Role::where('name', 'owner')->value('id')]);
    }
}
