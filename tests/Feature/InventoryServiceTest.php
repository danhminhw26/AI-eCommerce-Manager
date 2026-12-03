<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Warehouse;
use App\Services\InventoryService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    private function variantId(): int
    {
        Warehouse::create(['code' => 'MAIN', 'name' => 'Kho chính', 'is_default' => true]);
        $p = Product::create(['name' => 'Áo']);
        return $p->variants()->create(['sku' => 'SKU-T1', 'price' => 100000])->id;
    }

    public function test_receive_and_issue_record_history_with_balance(): void
    {
        $v = $this->variantId();
        $svc = app(InventoryService::class);
        $svc->receive($v, 10);
        $inv = $svc->issue($v, 4);
        $this->assertSame(6, $inv->quantity);
        $this->assertSame([10, 6], $inv->transactions()->orderBy('id')->pluck('balance_after')->all());
    }

    public function test_cannot_issue_more_than_stock(): void
    {
        $v = $this->variantId();
        $svc = app(InventoryService::class);
        $svc->receive($v, 3);
        $this->expectException(DomainException::class);
        $svc->issue($v, 5);
    }

    public function test_cannot_reserve_more_than_available(): void
    {
        $v = $this->variantId();
        $svc = app(InventoryService::class);
        $svc->receive($v, 5);
        $svc->reserve($v, 4);
        $this->expectException(DomainException::class);
        $svc->reserve($v, 2);   // chỉ còn khả dụng 1
    }

    public function test_adjust_to_sets_exact_quantity(): void
    {
        $v = $this->variantId();
        $svc = app(InventoryService::class);
        $svc->receive($v, 10);
        $this->assertSame(7, $svc->adjustTo($v, 7)->quantity);
    }
}
