<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportApiTest extends TestCase
{
    use RefreshDatabase;

    private function as(string $role): User
    {
        $this->seed(RolePermissionSeeder::class);
        $u = User::create(['name' => 'T', 'email' => "$role@example.test", 'password' => 'secret-pass-123']);
        $u->roles()->attach(Role::where('name', $role)->value('id'));
        return $u;
    }

    public function test_staff_cannot_view_reports_or_finance(): void
    {
        $u = $this->as('staff');
        $this->actingAs($u)->getJson('/api/v1/reports/summary')->assertForbidden();
        $this->actingAs($u)->getJson('/api/v1/finance/reconciliation')->assertForbidden();
    }

    public function test_manager_gets_summary_and_csv(): void
    {
        $u = $this->as('manager');
        $this->actingAs($u)->getJson('/api/v1/reports/summary')->assertOk()->assertJsonStructure(['gross_sales', 'profit', 'profit_status']);
        $res = $this->actingAs($u)->get('/api/v1/reports/export/daily.csv');
        $res->assertOk();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $res->streamedContent());
    }

    public function test_range_over_366_days_is_rejected(): void
    {
        $this->actingAs($this->as('owner'))->getJson('/api/v1/reports/summary?from=2024-01-01&to=2026-01-01')->assertStatus(422);
    }

    public function test_only_finance_manage_can_add_expense(): void
    {
        $body = ['category' => 'advertising', 'amount' => 100000, 'incurred_on' => '2026-11-10'];
        $this->actingAs($this->as('viewer'))->postJson('/api/v1/expenses', $body)->assertForbidden();
        $this->actingAs($this->as('manager'))->postJson('/api/v1/expenses', $body)->assertCreated();
    }
}
