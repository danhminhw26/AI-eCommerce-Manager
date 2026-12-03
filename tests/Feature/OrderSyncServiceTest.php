<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Platform;
use App\Models\Product;
use App\Models\Shop;
use App\Services\OrderSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    private function shop(): Shop
    {
        $p = Platform::create(['code' => 'shopee', 'name' => 'Shopee']);
        return Shop::create(['platform_id' => $p->id, 'name' => 'S', 'status' => 'pending']);
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'platform_order_id' => 'SP1001', 'status' => 'pending', 'platform_status' => 'UNPAID',
            'ordered_at' => '2026-11-10 09:00:00', 'platform_updated_at' => '2026-11-10 09:00:00',
            'total_amount' => 300000, 'subtotal' => 300000,
            'buyer' => ['id' => 'B1', 'name' => 'Khách A'],
            'items' => [['platform_line_id' => 'L1', 'sku' => 'SKU-1', 'name' => 'Áo', 'quantity' => 2, 'unit_price' => 150000]],
        ], $over);
    }

    public function test_syncing_same_payload_twice_creates_no_duplicates(): void
    {
        $shop = $this->shop();
        $svc = app(OrderSyncService::class);
        $svc->upsert($shop, $this->payload());
        $svc->upsert($shop, $this->payload());
        $this->assertSame(1, Order::count());
        $this->assertSame(1, Order::first()->items()->count());
        $this->assertSame(1, Order::first()->statusHistories()->count());
    }

    public function test_status_change_adds_history_and_updates_customer_stats(): void
    {
        $shop = $this->shop();
        $svc = app(OrderSyncService::class);
        $svc->upsert($shop, $this->payload());
        $o = $svc->upsert($shop, $this->payload(['status' => 'completed', 'platform_updated_at' => '2026-11-11 10:00:00']));
        $this->assertSame(['pending', 'completed'], $o->statusHistories()->orderBy('id')->pluck('to_status')->all());
        $this->assertSame(1, $o->customer->fresh()->total_orders);
        $this->assertSame(300000, $o->customer->fresh()->total_spent);
    }

    public function test_stale_update_is_ignored(): void
    {
        $shop = $this->shop();
        $svc = app(OrderSyncService::class);
        $svc->upsert($shop, $this->payload(['status' => 'completed', 'platform_updated_at' => '2026-11-12 10:00:00']));
        $svc->upsert($shop, $this->payload(['status' => 'pending', 'platform_updated_at' => '2026-11-10 09:00:00']));
        $this->assertSame('completed', Order::first()->status);
    }

    public function test_cancelled_order_is_not_counted_for_customer(): void
    {
        $shop = $this->shop();
        $svc = app(OrderSyncService::class);
        $o = $svc->upsert($shop, $this->payload(['status' => 'cancelled']));
        $this->assertSame(0, $o->customer->fresh()->total_orders);
    }

    public function test_unknown_sku_has_null_variant_and_cost(): void
    {
        $shop = $this->shop();
        $o = app(OrderSyncService::class)->upsert($shop, $this->payload());
        $this->assertNull($o->items->first()->variant_id);
        $this->assertNull($o->items->first()->cost_price_snapshot);
    }

    public function test_known_sku_snapshots_cost_and_keeps_it_when_cost_changes(): void
    {
        $shop = $this->shop();
        $v = Product::create(['name' => 'Áo'])->variants()->create(['sku' => 'SKU-1', 'price' => 150000, 'cost_price' => 60000]);
        $svc = app(OrderSyncService::class);
        $svc->upsert($shop, $this->payload());
        $v->update(['cost_price' => 99000]);
        $o = $svc->upsert($shop, $this->payload(['status' => 'processing', 'platform_updated_at' => '2026-11-10 12:00:00']));
        $this->assertSame(60000, (int) $o->items->first()->cost_price_snapshot);
    }
}
