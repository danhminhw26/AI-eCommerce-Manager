<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\ReportService;
use App\Support\Csv;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports)
    {
    }

    public function summary(Request $r)
    {
        [$from, $to] = $this->period($r);
        return $this->reports->summary($from, $to, $r->integer('shop_id') ?: null, $r->query('platform'));
    }

    public function daily(Request $r)
    {
        [$from, $to] = $this->period($r);
        return ['from' => $from->toDateString(), 'to' => $to->toDateString(),
            'rows' => $this->reports->daily($from, $to, $r->integer('shop_id') ?: null, $r->query('platform'))];
    }

    public function products(Request $r)
    {
        [$from, $to] = $this->period($r);
        $sort = $r->query('sort') === 'revenue' ? 'revenue' : 'quantity';
        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'sort' => $sort,
            'rows' => $this->reports->topProducts($from, $to, $r->integer('shop_id') ?: null, $r->query('platform'), $sort, min($r->integer('limit') ?: 10, 100))];
    }

    public function reconciliation(Request $r)
    {
        [$from, $to] = $this->period($r);
        return $this->reports->byShop($from, $to);
    }

    public function exportDaily(Request $r)
    {
        [$from, $to] = $this->period($r);
        $rows = $this->reports->daily($from, $to, $r->integer('shop_id') ?: null, $r->query('platform'));
        $na = 'Chưa đủ dữ liệu';
        return response()->streamDownload(function () use ($rows, $na) {
            $h = fopen('php://output', 'w');
            Csv::bom($h);
            Csv::write($h, ['Ngày', 'Gian hàng', 'Đơn hợp lệ', 'Sản phẩm bán', 'Doanh thu bán hàng', 'Giảm giá người bán', 'Hoàn tiền',
                'Doanh thu sau hoàn', 'Phí sàn (đơn hoàn tất)', 'Phí vận chuyển người bán chịu', 'Tiền thực nhận', 'Giá vốn', 'Chi phí khác', 'Lợi nhuận tạm tính']);
            foreach ($rows as $x) {
                Csv::write($h, [$x['date'], $x['shop_name'], $x['orders_valid'], $x['qty_valid'], $x['gross_sales'], $x['seller_discount'],
                    $x['refunds'], $x['net_revenue'], $x['platform_fees'], $x['shipping_fee_seller'], $x['realized_payout'], $x['cogs'],
                    $x['expenses'], $x['profit'] ?? $na]);
            }
            fclose($h);
        }, 'bao-cao-ngay-' . $from->toDateString() . '_' . $to->toDateString() . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportOrders(Request $r)
    {
        [$from, $to] = $this->period($r);
        $q = Order::query()->with(['shop.platform:id,code', 'customer:id,name'])
            ->whereBetween('ordered_at', [$from, $to])
            ->when($r->integer('shop_id'), fn ($q, $v) => $q->where('shop_id', $v))
            ->when($r->query('platform'), fn ($q, $v) => $q->whereHas('shop.platform', fn ($p) => $p->where('code', $v)))
            ->when($r->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->orderBy('ordered_at');
        return response()->streamDownload(function () use ($q) {
            $h = fopen('php://output', 'w');
            Csv::bom($h);
            Csv::write($h, ['Mã đơn', 'Sàn', 'Ngày đặt', 'Trạng thái', 'Khách hàng', 'Tiền hàng', 'Giảm giá người bán', 'Giảm giá sàn', 'Phí ship khách trả', 'Tổng khách trả', 'Hoàn tiền']);
            $q->chunkById(500, function ($orders) use ($h) {
                foreach ($orders as $o) {
                    Csv::write($h, [$o->platform_order_id, $o->shop->platform->code, $o->ordered_at, $o->status, $o->customer?->name,
                        $o->subtotal, $o->discount_seller, $o->discount_platform, $o->shipping_fee_buyer, $o->total_amount, $o->refunded_amount]);
                }
            });
            fclose($h);
        }, 'don-hang-' . $from->toDateString() . '_' . $to->toDateString() . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Mặc định 30 ngày gần nhất; tối đa 366 ngày mỗi lần truy vấn. */
    private function period(Request $r): array
    {
        $r->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from',
            'shop_id' => 'nullable|integer', 'platform' => 'nullable|in:shopee,tiktok_shop']);
        $to = $r->query('to') ? Carbon::parse($r->query('to'))->endOfDay() : now()->endOfDay();
        $from = $r->query('from') ? Carbon::parse($r->query('from'))->startOfDay() : $to->copy()->subDays(29)->startOfDay();
        abort_if($from->diffInDays($to) > 366, 422, 'Khoảng thời gian tối đa 366 ngày.');
        return [$from, $to];
    }
}
