<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\Order;
use App\Models\Platform;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Services\OrderSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockReservationTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;
    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        Warehouse::create(['code' => 'MAIN', 'name' => 'Kho', 'is_default' => true]);
        $p = Platform::create(['code' => 'shopee', 'name' => 'Shopee']);
        $this->shop = Shop::create(['platform_id' => $p->id, 'name' => 'S', 'status' => 'pending', 'inventory_tracking_from' => now()->subDay()]);
        $this->variant = Product::create(['name' => 'Áo'])->variants()->create(['sku' => 'SKU-1', 'price' => 100000, 'cost_price' => 40000]);
        app(InventoryService::class)->receive($this->variant->id, 10);
    }

    private function sync(string $status, int $minute = 0, array $over = [], ?Shop $shop = null): Order
    {
        return app(OrderSyncService::class)->upsert($shop ?? $this->shop, array_merge([
            'platform_order_id' => 'A1', 'status' => $status, 'ordered_at' => now(),
            'platform_updated_at' => now()->addMinutes($minute), 'subtotal' => 200000, 'total_amount' => 200000,
            'items' => [['platform_line_id' => 'L1', 'sku' => 'SKU-1', 'name' => 'Áo', 'quantity' => 2, 'unit_price' => 100000]],
        ], $over));
    }

    private function inv(): Inventory
    {
        return Inventory::where('variant_id', $this->variant->id)->firstOrFail();
    }

    public function test_new_order_reserves_stock(): void
    {
        $o = $this->sync('pending');
        $this->assertSame([10, 2], [$this->inv()->quantity, $this->inv()->reserved]);
        $this->assertSame('reserved', $o->items->first()->stock_state);
    }

    public function test_cancel_releases_reservation_without_touching_quantity(): void
    {
        $this->sync('pending');
        $o = $this->sync('cancelled', 1);
        $this->assertSame([10, 0], [$this->inv()->quantity, $this->inv()->reserved]);
        $this->assertSame('released', $o->items->first()->stock_state);
    }

    public function test_shipping_issues_reserved_stock_once(): void
    {
        $this->sync('pending');
        $this->sync('completed', 1);
        $this->sync('completed', 2);   // cập nhật lặp lại: không trừ lần hai
        $this->assertSame([8, 0], [$this->inv()->quantity, $this->inv()->reserved]);
    }

    public function test_issue_on_ship_can_be_disabled(): void
    {
        config(['ecommerce.inventory.issue_on_ship' => false]);
        $this->sync('pending');
        $this->sync('completed', 1);
        $this->assertSame([10, 0], [$this->inv()->quantity, $this->inv()->reserved]);
    }

    public function test_orders_before_tracking_start_do_not_touch_stock(): void
    {
        $this->sync('pending', 0, ['ordered_at' => now()->subDays(3)]);
        $this->assertSame([10, 0], [$this->inv()->quantity, $this->inv()->reserved]);
    }

    public function test_tracking_disabled_by_default_leaves_stock_alone(): void
    {
        $shop = Shop::create(['platform_id' => $this->shop->platform_id, 'name' => 'S2', 'status' => 'pending']);
        $this->sync('pending', 0, ['platform_order_id' => 'B1'], $shop);
        $this->assertSame([10, 0], [$this->inv()->quantity, $this->inv()->reserved]);
    }

    public function test_shortage_does_not_block_order_and_retries_later(): void
    {
        $this->sync('cancelled', 0, ['platform_order_id' => 'X']);   // không liên quan, chỉ để có dữ liệu
        app(InventoryService::class)->adjustTo($this->variant->id, 1);
        $o = $this->sync('pending', 1, ['platform_order_id' => 'S1']);
        $this->assertSame('shortage', $o->items->first()->stock_state);
        $this->assertSame(0, $this->inv()->reserved);
        $this->assertNotNull(Order::where('platform_order_id', 'S1')->first());

        app(InventoryService::class)->receive($this->variant->id, 5);
        $o = $this->sync('pending', 2, ['platform_order_id' => 'S1']);
        $this->assertSame('reserved', $o->items->first()->stock_state);
        $this->assertSame(2, $this->inv()->reserved);
    }

    public function test_unmapped_sku_is_ignored(): void
    {
        $o = $this->sync('pending', 0, ['items' => [['platform_line_id' => 'L1', 'sku' => 'UNKNOWN', 'name' => 'X', 'quantity' => 1, 'unit_price' => 1]]]);
        $this->assertSame('none', $o->items->first()->stock_state);
        $this->assertSame(0, $this->inv()->reserved);
    }

    public function test_returned_order_releases_held_stock(): void
    {
        $this->sync('pending');
        $this->sync('returned', 1);
        $this->assertSame([10, 0], [$this->inv()->quantity, $this->inv()->reserved]);
    }
}
