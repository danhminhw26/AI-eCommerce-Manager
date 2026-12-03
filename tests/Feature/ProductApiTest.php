<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $this->seed(RolePermissionSeeder::class);
        Warehouse::create(['code' => 'MAIN', 'name' => 'Kho chính', 'is_default' => true]);
        $u = User::create(['name' => 'O', 'email' => 'o@example.test', 'password' => 'secret-pass-123']);
        $u->roles()->attach(Role::where('name', 'owner')->value('id'));
        return $u;
    }

    private function body(string $sku = 'SKU-A'): array
    {
        return ['name' => 'Áo thun', 'variants' => [['sku' => $sku, 'price' => 159000, 'cost_price' => 62000]]];
    }

    public function test_create_product_with_variant(): void
    {
        $this->actingAs($this->owner())->postJson('/api/v1/products', $this->body())
            ->assertCreated()->assertJsonPath('variants.0.sku', 'SKU-A');
    }

    public function test_duplicate_sku_is_rejected(): void
    {
        $u = $this->owner();
        $this->actingAs($u)->postJson('/api/v1/products', $this->body())->assertCreated();
        $this->actingAs($u)->postJson('/api/v1/products', $this->body())->assertUnprocessable();
    }

    public function test_cost_price_can_be_left_empty(): void
    {
        $b = $this->body();
        unset($b['variants'][0]['cost_price']);
        $this->actingAs($this->owner())->postJson('/api/v1/products', $b)->assertCreated()->assertJsonPath('variants.0.cost_price', null);
    }

    public function test_product_with_stock_cannot_be_deleted(): void
    {
        $u = $this->owner();
        $res = $this->actingAs($u)->postJson('/api/v1/products', $this->body())->json();
        app(InventoryService::class)->receive($res['variants'][0]['id'], 5);
        $this->actingAs($u)->deleteJson('/api/v1/products/' . $res['id'])->assertUnprocessable();
    }
}
