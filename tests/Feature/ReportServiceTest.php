<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Order;
use App\Models\Platform;
use App\Models\PlatformFee;
use App\Models\Shop;
use App\Services\ReportService;
use App\Support\Csv;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportServiceTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $p = Platform::create(['code' => 'shopee', 'name' => 'Shopee']);
        $this->shop = Shop::create(['platform_id' => $p->id, 'name' => 'S1', 'status' => 'pending']);
    }

    private function order(array $o = [], ?int $cost = 60000, bool $fees = true, ?Shop $shop = null): Order
    {
        $order = Order::create(array_merge([
            'shop_id' => ($shop ?? $this->shop)->id, 'platform_order_id' => 'O' . ++$this->n, 'status' => 'completed',
            'subtotal' => 300000, 'discount_seller' => 20000, 'shipping_fee_seller' => 10000, 'total_amount' => 280000,
            'ordered_at' => '2026-11-10 10:00:00',
        ], $o));
        $order->items()->create(['platform_line_id' => 'L1', 'sku' => 'S', 'name' => 'Áo', 'quantity' => 2, 'unit_price' => 150000, 'cost_price_snapshot' => $cost]);
        if ($fees) {
            PlatformFee::create(['shop_id' => $order->shop_id, 'order_id' => $order->id, 'fee_type' => 'commission', 'amount' => 30000]);
            PlatformFee::create(['shop_id' => $order->shop_id, 'order_id' => $order->id, 'fee_type' => 'service', 'amount' => 5000]);
        }
        return $order;
    }

    private function sum(?Shop $shop = null, ?string $platform = null): array
    {
        return app(ReportService::class)->summary(Carbon::parse('2026-11-01')->startOfDay(), Carbon::parse('2026-11-30')->endOfDay(), $shop?->id, $platform);
    }

    public function test_profit_is_computed_exactly_when_data_is_complete(): void
    {
        $this->order();
        Expense::create(['shop_id' => $this->shop->id, 'category' => 'advertising', 'amount' => 15000, 'incurred_on' => '2026-11-10']);
        $s = $this->sum();
        $this->assertSame(300000, $s['gross_sales']);
        $this->assertSame(280000, $s['net_revenue']);          // 300000 - 20000 - 0 hoàn
        $this->assertSame(35000, $s['platform_fees']);
        $this->assertSame(235000, $s['realized_payout']);      // 280000 - 35000 - 10000 ship
        $this->assertSame(120000, $s['cogs']);                 // 2 x 60000
        $this->assertSame(100000, $s['profit']);               // 235000 - 120000 - 15000
        $this->assertSame('complete', $s['profit_status']);
    }

    public function test_missing_cost_makes_profit_null_with_reason(): void
    {
        $this->order(cost: null);
        $s = $this->sum();
        $this->assertNull($s['profit']);
        $this->assertSame('insufficient_data', $s['profit_status']);
        $this->assertSame(1, $s['profit_blockers']['missing_cost_items']);
        $this->assertSame(280000, $s['net_revenue']);          // doanh thu vẫn hiển thị
    }

    public function test_completed_order_without_fees_blocks_profit(): void
    {
        $this->order(fees: false);
        $s = $this->sum();
        $this->assertNull($s['profit']);
        $this->assertSame(1, $s['profit_blockers']['orders_missing_fees']);
    }

    public function test_shipping_seller_fee_row_is_not_double_counted(): void
    {
        $o = $this->order();
        PlatformFee::create(['shop_id' => $o->shop_id, 'order_id' => $o->id, 'fee_type' => 'shipping_seller', 'amount' => 10000]);
        $s = $this->sum();
        $this->assertSame(35000, $s['platform_fees']);
        $this->assertSame(235000, $s['realized_payout']);
    }

    public function test_cancelled_orders_are_excluded_from_revenue_but_counted_in_rate(): void
    {
        $this->order();
        $this->order(['status' => 'cancelled'], fees: false);
        $s = $this->sum();
        $this->assertSame(300000, $s['gross_sales']);
        $this->assertSame(0.5, $s['cancel_rate']);
        $this->assertSame('complete', $s['profit_status']);    // đơn hủy không chặn lợi nhuận
    }

    public function test_refund_reduces_net_revenue(): void
    {
        $this->order(['refunded_amount' => 50000]);
        $s = $this->sum();
        $this->assertSame(230000, $s['net_revenue']);
        $this->assertSame(185000, $s['realized_payout']);
    }

    public function test_returned_order_without_refund_amount_raises_warning(): void
    {
        $this->order(['status' => 'returned'], fees: false);
        $s = $this->sum();
        $this->assertNotEmpty($s['warnings']);
        $this->assertSame(1.0, $s['return_rate']);
    }

    public function test_platform_filter_and_daily_rows(): void
    {
        $tt = Platform::create(['code' => 'tiktok_shop', 'name' => 'TikTok']);
        $shop2 = Shop::create(['platform_id' => $tt->id, 'name' => 'S2', 'status' => 'pending']);
        $this->order();
        $this->order(['ordered_at' => '2026-11-11 09:00:00'], shop: $shop2);
        $this->assertSame(300000, $this->sum(platform: 'shopee')['gross_sales']);
        $this->assertSame(600000, $this->sum()['gross_sales']);
        $rows = app(ReportService::class)->daily(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')->endOfDay());
        $this->assertCount(2, $rows);
        $this->assertSame(['2026-11-10', '2026-11-11'], array_column($rows, 'date'));
    }

    public function test_csv_cell_blocks_formula_injection(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", Csv::cell('=HYPERLINK("x")'));
        $this->assertSame("'@cmd", Csv::cell('@cmd'));
        $this->assertSame(-5, Csv::cell(-5));
        $this->assertSame('Áo thun', Csv::cell('Áo thun'));
    }
}
