<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->owner = $this->make('owner@example.test', 'owner');
    }

    private function make(string $email, string $role, bool $active = true): User
    {
        $u = User::create(['name' => $email, 'email' => $email, 'password' => 'secret-pass-123', 'is_active' => $active]);
        $u->roles()->attach(Role::where('name', $role)->value('id'));
        return $u;
    }

    private function roleId(string $name): int
    {
        return Role::where('name', $name)->value('id');
    }

    public function test_only_users_manage_can_use_user_api_and_hash_is_never_returned(): void
    {
        $this->actingAs($this->make('m@example.test', 'manager'))->getJson('/api/v1/users')->assertForbidden();
        $res = $this->actingAs($this->owner)->getJson('/api/v1/users')->assertOk();
        $this->assertStringNotContainsString('password', $res->getContent());
        $this->assertStringNotContainsString('remember_token', $res->getContent());
    }

    public function test_create_user_hashes_password_and_assigns_role(): void
    {
        $res = $this->actingAs($this->owner)->postJson('/api/v1/users', ['name' => 'Nhân viên', 'email' => 'staff@example.test', 'password' => 'mat-khau-dai-123', 'role_id' => $this->roleId('staff')])
            ->assertCreated()->assertJsonPath('roles.0.name', 'staff');
        $u = User::find($res->json('id'));
        $this->assertTrue(Hash::check('mat-khau-dai-123', $u->password));
        $this->assertNotSame('mat-khau-dai-123', $u->password);
        $this->assertTrue($u->is_active);
    }

    public function test_create_validates_password_length_and_unique_email(): void
    {
        $base = ['name' => 'A', 'email' => 'a@example.test', 'role_id' => $this->roleId('staff')];
        $this->actingAs($this->owner)->postJson('/api/v1/users', $base + ['password' => 'ngan'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->actingAs($this->owner)->postJson('/api/v1/users', ['email' => 'owner@example.test', 'password' => 'mat-khau-dai-123'] + $base)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->actingAs($this->owner)->postJson('/api/v1/users', array_merge($base, ['password' => 'mat-khau-dai-123', 'role_id' => 99999]))->assertUnprocessable()->assertJsonValidationErrors('role_id');
    }

    public function test_new_user_can_log_in(): void
    {
        $this->actingAs($this->owner)->postJson('/api/v1/users', ['name' => 'N', 'email' => 'n@example.test', 'password' => 'mat-khau-dai-123', 'role_id' => $this->roleId('viewer')])->assertCreated();
        auth()->logout();
        $this->post('/login', ['email' => 'n@example.test', 'password' => 'mat-khau-dai-123'])->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_password_reset_replaces_old_password(): void
    {
        $u = $this->make('s@example.test', 'staff');
        $this->actingAs($this->owner)->putJson("/api/v1/users/{$u->id}", ['password' => 'mat-khau-moi-456'])->assertOk();
        $this->assertTrue(Hash::check('mat-khau-moi-456', $u->fresh()->password));
        $this->assertFalse(Hash::check('secret-pass-123', $u->fresh()->password));
    }

    public function test_update_without_password_keeps_existing_password(): void
    {
        $u = $this->make('s@example.test', 'staff');
        $this->actingAs($this->owner)->putJson("/api/v1/users/{$u->id}", ['name' => 'Tên mới', 'password' => null])->assertOk()->assertJsonPath('name', 'Tên mới');
        $this->assertTrue(Hash::check('secret-pass-123', $u->fresh()->password));
    }

    public function test_deactivating_revokes_sessions_and_blocks_login(): void
    {
        $u = $this->make('s@example.test', 'staff');
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $u->id, 'payload' => 'x', 'last_activity' => time()]);
        $this->actingAs($this->owner)->putJson("/api/v1/users/{$u->id}", ['is_active' => false])->assertOk()->assertJsonPath('is_active', false);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $u->id)->count());
        auth()->logout();
        $this->post('/login', ['email' => 's@example.test', 'password' => 'secret-pass-123'])->assertSessionHasErrors('email');
    }

    public function test_changing_role_changes_permissions_and_revokes_sessions(): void
    {
        $u = $this->make('s@example.test', 'staff');
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $u->id, 'payload' => 'x', 'last_activity' => time()]);
        $this->actingAs($this->owner)->putJson("/api/v1/users/{$u->id}", ['role_id' => $this->roleId('manager')])->assertOk()->assertJsonPath('roles.0.name', 'manager');
        $this->assertTrue($u->fresh()->hasPermission('reports.view'));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $u->id)->count());
    }

    public function test_cannot_lock_or_demote_yourself(): void
    {
        $this->actingAs($this->owner)->putJson("/api/v1/users/{$this->owner->id}", ['is_active' => false])->assertUnprocessable();
        $this->actingAs($this->owner)->putJson("/api/v1/users/{$this->owner->id}", ['role_id' => $this->roleId('viewer')])->assertUnprocessable();
        $this->assertTrue($this->owner->fresh()->is_active);
        $this->assertTrue($this->owner->fresh()->hasPermission('users.manage'));
    }

    public function test_last_active_owner_cannot_be_removed_by_a_non_owner_user_admin(): void
    {
        $role = Role::create(['name' => 'useradmin', 'label' => 'Quản lý người dùng']);
        $role->permissions()->attach(Permission::where('name', 'users.manage')->value('id'));
        $admin = $this->make('ua@example.test', 'useradmin');
        $this->actingAs($admin)->putJson("/api/v1/users/{$this->owner->id}", ['is_active' => false])->assertUnprocessable()
            ->assertJsonPath('message', 'Phải còn ít nhất một chủ sở hữu đang hoạt động.');
        $this->actingAs($admin)->putJson("/api/v1/users/{$this->owner->id}", ['role_id' => $this->roleId('viewer')])->assertUnprocessable();
        // Có chủ sở hữu thứ hai đang hoạt động thì được phép.
        $this->make('owner2@example.test', 'owner');
        $this->actingAs($admin)->putJson("/api/v1/users/{$this->owner->id}", ['is_active' => false])->assertOk();
    }

    public function test_users_page_is_owner_only(): void
    {
        $this->actingAs($this->owner)->get('/users')->assertOk()->assertSee('Người dùng')->assertSee('assets/js/pages/users.js', false);
        $this->actingAs($this->make('m@example.test', 'manager'))->get('/users')->assertForbidden();
    }
}
