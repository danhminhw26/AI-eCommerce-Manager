<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PlatformSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Thiết lập lần đầu: tạo chủ sở hữu khi database còn trống. Chỉ hoạt động nếu ALLOW_WEB_SETUP=true. */
class SetupController extends Controller
{
    public function show()
    {
        $this->guardOpen();
        return view('auth.setup');
    }

    public function store(Request $r)
    {
        $this->guardOpen();
        $d = $r->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'min:10', 'max:100', 'confirmed'],
        ]);
        DB::transaction(function () use ($d) {
            // Các seeder đều idempotent (updateOrCreate/firstOrCreate).
            app(RolePermissionSeeder::class)->run();
            app(PlatformSeeder::class)->run();
            app(WarehouseSeeder::class)->run();
            $u = User::create(['name' => $d['name'], 'email' => $d['email'], 'password' => $d['password'], 'is_active' => true]);
            $u->roles()->attach(Role::where('name', 'owner')->value('id'));
        });
        return redirect('/login')->with('setup_done', true);
    }

    private function guardOpen(): void
    {
        abort_unless(config('ecommerce.setup.allow_web'), 404);
        if (User::query()->exists()) {
            abort(redirect('/login'));
        }
    }
}
