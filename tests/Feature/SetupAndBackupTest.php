<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

class SetupAndBackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_setup_is_hidden_unless_enabled(): void
    {
        config(['ecommerce.setup.allow_web' => false]);
        $this->get('/setup')->assertNotFound();
        $this->post('/setup', ['name' => 'A', 'email' => 'a@example.test', 'password' => 'mat-khau-dai-123', 'password_confirmation' => 'mat-khau-dai-123'])->assertNotFound();
        $this->assertSame(0, User::count());
    }

    public function test_first_run_creates_owner_with_roles_and_warehouse(): void
    {
        config(['ecommerce.setup.allow_web' => true]);
        $this->get('/login')->assertRedirect('/setup');
        $this->get('/setup')->assertOk()->assertSee('Thiết lập lần đầu');

        $this->post('/setup', ['name' => 'Chủ shop', 'email' => 'owner@example.test', 'password' => 'mat-khau-dai-123', 'password_confirmation' => 'mat-khau-dai-123'])
            ->assertRedirect('/login');
        $u = User::first();
        $this->assertTrue($u->hasPermission('users.manage'));
        $this->assertSame('owner', $u->roles()->first()->name);
        $this->assertSame(1, Warehouse::where('is_default', true)->count());

        // Đã có tài khoản: trang setup đóng lại, đăng nhập hoạt động.
        $this->get('/setup')->assertRedirect('/login');
        $this->post('/setup', ['name' => 'Kẻ lạ', 'email' => 'x@example.test', 'password' => 'mat-khau-dai-123', 'password_confirmation' => 'mat-khau-dai-123'])->assertRedirect('/login');
        $this->assertSame(1, User::count());
        $this->get('/login')->assertOk();
        $this->post('/login', ['email' => 'owner@example.test', 'password' => 'mat-khau-dai-123'])->assertRedirect('/');
    }

    public function test_setup_validates_password(): void
    {
        config(['ecommerce.setup.allow_web' => true]);
        $this->post('/setup', ['name' => 'A', 'email' => 'a@example.test', 'password' => 'ngan', 'password_confirmation' => 'ngan'])->assertSessionHasErrors('password');
        $this->post('/setup', ['name' => 'A', 'email' => 'a@example.test', 'password' => 'mat-khau-dai-123', 'password_confirmation' => 'khac-nhau-123456'])->assertSessionHasErrors('password');
        $this->assertSame(0, User::count());
    }

    public function test_bootstrap_command_is_idempotent(): void
    {
        $this->artisan('app:bootstrap')->assertSuccessful();
        $roles = Role::count();
        $this->artisan('app:bootstrap')->assertSuccessful();
        $this->assertSame($roles, Role::count());
        $this->assertSame(4, $roles);
        $this->assertSame(0, User::count());   // không tự tạo người dùng
    }
}
