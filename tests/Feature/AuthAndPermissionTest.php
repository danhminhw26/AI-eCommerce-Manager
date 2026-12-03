<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndPermissionTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role, bool $active = true): User
    {
        $this->seed(RolePermissionSeeder::class);
        $u = User::create(['name' => 'T', 'email' => "$role@example.test", 'password' => 'secret-pass-123', 'is_active' => $active]);
        $u->roles()->attach(Role::where('name', $role)->value('id'));
        return $u;
    }

    public function test_guest_is_rejected_from_api(): void
    {
        $this->getJson('/api/v1/products')->assertUnauthorized();
    }

    public function test_login_with_valid_credentials(): void
    {
        $u = $this->userWithRole('owner');
        $this->post('/login', ['email' => $u->email, 'password' => 'secret-pass-123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($u);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $u = $this->userWithRole('owner', active: false);
        $this->post('/login', ['email' => $u->email, 'password' => 'secret-pass-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_viewer_can_read_but_not_write_products(): void
    {
        $u = $this->userWithRole('viewer');
        $this->actingAs($u)->getJson('/api/v1/products')->assertOk();
        $this->actingAs($u)->postJson('/api/v1/products', [])->assertForbidden();
    }

    public function test_staff_cannot_see_integrations_or_manage_products(): void
    {
        $u = $this->userWithRole('staff');
        $this->assertFalse($u->hasPermission('integrations.manage'));
        $this->actingAs($u)->postJson('/api/v1/products', [])->assertForbidden();
    }
}
