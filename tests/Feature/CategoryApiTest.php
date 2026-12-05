<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryApiTest extends TestCase
{
    use RefreshDatabase;

    private function as(string $role): User
    {
        $this->seed(RolePermissionSeeder::class);
        $u = User::create(['name' => $role, 'email' => "$role@example.test", 'password' => 'secret-pass-123']);
        $u->roles()->attach(Role::where('name', $role)->value('id'));
        return $u;
    }

    public function test_viewer_can_list_but_not_change_categories(): void
    {
        $viewer = $this->as('viewer');
        $this->actingAs($viewer)->getJson('/api/v1/categories')->assertOk();
        $this->actingAs($viewer)->postJson('/api/v1/categories', ['name' => 'Áo'])->assertForbidden();
    }

    public function test_create_generates_ascii_slug_and_resolves_collisions(): void
    {
        $m = $this->as('manager');
        $this->actingAs($m)->postJson('/api/v1/categories', ['name' => 'Áo thun'])->assertCreated()->assertJsonPath('slug', 'ao-thun');
        $this->actingAs($m)->postJson('/api/v1/categories', ['name' => 'Ao thun'])->assertCreated()->assertJsonPath('slug', 'ao-thun-2');
    }

    public function test_name_must_be_unique(): void
    {
        $m = $this->as('manager');
        $this->actingAs($m)->postJson('/api/v1/categories', ['name' => 'Giày'])->assertCreated();
        $this->actingAs($m)->postJson('/api/v1/categories', ['name' => 'Giày'])->assertUnprocessable();
    }

    public function test_parent_cannot_create_a_cycle(): void
    {
        $m = $this->as('manager');
        $a = $this->actingAs($m)->postJson('/api/v1/categories', ['name' => 'A'])->json('id');
        $b = $this->actingAs($m)->postJson('/api/v1/categories', ['name' => 'B', 'parent_id' => $a])->json('id');
        $this->actingAs($m)->putJson("/api/v1/categories/$a", ['name' => 'A', 'parent_id' => $b])->assertUnprocessable();
        $this->actingAs($m)->putJson("/api/v1/categories/$a", ['name' => 'A', 'parent_id' => $a])->assertUnprocessable();
    }

    public function test_rename_updates_slug(): void
    {
        $m = $this->as('manager');
        $id = $this->actingAs($m)->postJson('/api/v1/categories', ['name' => 'Túi'])->json('id');
        $this->actingAs($m)->putJson("/api/v1/categories/$id", ['name' => 'Túi xách'])->assertOk()->assertJsonPath('slug', 'tui-xach');
    }

    public function test_product_uses_category_and_survives_its_deletion(): void
    {
        $m = $this->as('manager');
        $cid = $this->actingAs($m)->postJson('/api/v1/categories', ['name' => 'Phụ kiện'])->json('id');
        $pid = $this->actingAs($m)->postJson('/api/v1/products', ['name' => 'Nón', 'category_id' => $cid, 'variants' => [['sku' => 'N1', 'price' => 99000]]])->assertCreated()->json('id');
        $this->actingAs($m)->getJson("/api/v1/products?category_id=$cid")->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($m)->getJson('/api/v1/categories')->assertJsonPath('0.products_count', 1);

        $this->actingAs($m)->deleteJson("/api/v1/categories/$cid")->assertNoContent();
        $this->assertNull(Product::find($pid)->category_id);
        $this->assertSame(0, Category::count());
    }

    public function test_product_with_unknown_category_is_rejected(): void
    {
        $this->actingAs($this->as('manager'))->postJson('/api/v1/products', ['name' => 'X', 'category_id' => 999, 'variants' => [['sku' => 'X1', 'price' => 1]]])->assertUnprocessable();
    }
}
