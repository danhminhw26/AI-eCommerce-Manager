<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageTest extends TestCase
{
    use RefreshDatabase;

    private function as(?string $role, string $name = 'Tester'): User
    {
        $this->seed(RolePermissionSeeder::class);
        $u = User::create(['name' => $name, 'email' => ($role ?? 'none') . '@example.test', 'password' => 'secret-pass-123']);
        if ($role) {
            $u->roles()->attach(Role::where('name', $role)->value('id'));
        }
        return $u;
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_owner_sees_dashboard_with_full_menu_and_bot(): void
    {
        $this->actingAs($this->as('owner'))->get('/dashboard')->assertOk()
            ->assertSee('Tổng quan')->assertSee('Kết nối sàn')->assertSee('assets/js/pages/dashboard.js', false)
            ->assertSee('id="bot"', false);
    }

    public function test_staff_is_limited_by_permissions(): void
    {
        $u = $this->as('staff');
        $this->actingAs($u)->get('/dashboard')->assertForbidden();
        $this->actingAs($u)->get('/integrations')->assertForbidden();
        $this->actingAs($u)->get('/orders')->assertOk()->assertDontSee('Kết nối sàn')->assertDontSee('id="bot"', false);
    }

    public function test_home_redirects_to_first_allowed_page(): void
    {
        $this->actingAs($this->as('owner'))->get('/')->assertRedirect('/dashboard');
        $staff = User::create(['name' => 'S', 'email' => 's@example.test', 'password' => 'secret-pass-123']);
        $staff->roles()->attach(Role::where('name', 'staff')->value('id'));
        $this->actingAs($staff)->get('/')->assertRedirect('/orders');
    }

    public function test_user_without_any_permission_gets_explanation_page(): void
    {
        $this->actingAs($this->as(null))->get('/')->assertForbidden()->assertSee('Chưa được cấp quyền');
    }

    public function test_user_name_cannot_break_out_of_inline_script(): void
    {
        $res = $this->actingAs($this->as('owner', '</script><img src=x onerror=alert(1)>'))->get('/dashboard')->assertOk();
        $this->assertStringNotContainsString('</script><img', $res->getContent());
    }

    public function test_integrations_page_shows_callback_error_flash(): void
    {
        $this->actingAs($this->as('owner'))->withSession(['integration_error' => 'Phiên ủy quyền không hợp lệ'])
            ->get('/integrations')->assertOk()->assertSee('Phiên ủy quyền không hợp lệ');
    }
}
