<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\ReportService;
use App\Support\Csv;
use App\Support\XlsxExport;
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
        [$head, $rows, $name] = $this->dailyTable($r);
        return $this->csv($name, $head, $rows);
    }

    public function exportDailyXlsx(Request $r)
    {
        [$head, $rows, $name] = $this->dailyTable($r);
        return $this->xlsx($name, 'Báo cáo ngày', $head, $rows);
    }

    public function exportOrders(Request $r)
    {
        [$head, $rows, $name] = $this->ordersTable($r);
        return $this->csv($name, $head, $rows);
    }

    public function exportOrdersXlsx(Request $r)
    {
        [$head, $rows, $name] = $this->ordersTable($r);
        return $this->xlsx($name, 'Đơn hàng', $head, $rows);
    }

    public function reconciliationXlsx(Request $r)
    {
        [$from, $to] = $this->period($r);
        $res = $this->reports->byShop($from, $to);
        $cols = array_merge($res['shops'], [array_merge($res['total'], ['shop_name' => 'Tổng'])]);
        $na = 'Chưa đủ dữ liệu';
        $lines = [
            'Doanh thu bán hàng' => 'gross_sales', 'Giảm giá do người bán chịu' => 'seller_discount', 'Hoàn tiền' => 'refunds',
            'Doanh thu sau hoàn' => 'net_revenue', 'Giảm giá do sàn tài trợ (tham khảo)' => 'platform_discount',
            'Phí sàn (đơn hoàn tất)' => 'platform_fees', 'Phí vận chuyển người bán chịu (đơn hoàn tất)' => 'shipping_fee_seller',
            'Tiền thực nhận (đơn hoàn tất)' => 'realized_payout', 'Giá vốn (đơn hoàn tất)' => 'cogs', 'Chi phí khác' => 'expenses', 'Lợi nhuận tạm tính' => 'profit',
        ];
        $rows = [];
        foreach ($lines as $label => $key) {
            $rows[] = array_merge([$label], array_map(fn ($c) => $c[$key] ?? $na, $cols));
        }
        return $this->xlsx('doi-soat-' . $from->toDateString() . '_' . $to->toDateString(), 'Đối soát',
            array_merge(['Khoản mục'], array_column($cols, 'shop_name')), $rows);
    }

    /** @return array{0:array,1:iterable,2:string} tiêu đề, dòng dữ liệu, tên tệp (không đuôi) */
    private function dailyTable(Request $r): array
    {
        [$from, $to] = $this->period($r);
        $data = $this->reports->daily($from, $to, $r->integer('shop_id') ?: null, $r->query('platform'));
        $na = 'Chưa đủ dữ liệu';
        $head = ['Ngày', 'Gian hàng', 'Đơn hợp lệ', 'Sản phẩm bán', 'Doanh thu bán hàng', 'Giảm giá người bán', 'Hoàn tiền',
            'Doanh thu sau hoàn', 'Phí sàn (đơn hoàn tất)', 'Phí vận chuyển người bán chịu', 'Tiền thực nhận', 'Giá vốn', 'Chi phí khác', 'Lợi nhuận tạm tính'];
        $rows = array_map(fn ($x) => [$x['date'], $x['shop_name'], $x['orders_valid'], $x['qty_valid'], $x['gross_sales'], $x['seller_discount'],
            $x['refunds'], $x['net_revenue'], $x['platform_fees'], $x['shipping_fee_seller'], $x['realized_payout'], $x['cogs'], $x['expenses'], $x['profit'] ?? $na], $data);
        return [$head, $rows, 'bao-cao-ngay-' . $from->toDateString() . '_' . $to->toDateString()];
    }

    private function ordersTable(Request $r): array
    {
        [$from, $to] = $this->period($r);
        $q = Order::query()->with(['shop.platform:id,code', 'customer:id,name'])
            ->whereBetween('ordered_at', [$from, $to])
            ->when($r->integer('shop_id'), fn ($q, $v) => $q->where('shop_id', $v))
            ->when($r->query('platform'), fn ($q, $v) => $q->whereHas('shop.platform', fn ($p) => $p->where('code', $v)))
            ->when($r->query('status'), fn ($q, $v) => $q->where('status', $v));
        $head = ['Mã đơn', 'Sàn', 'Ngày đặt', 'Trạng thái', 'Khách hàng', 'Tiền hàng', 'Giảm giá người bán', 'Giảm giá sàn', 'Phí ship khách trả', 'Tổng khách trả', 'Hoàn tiền'];
        $rows = (function () use ($q) {
            foreach ($q->lazyById(500) as $o) {
                yield [$o->platform_order_id, $o->shop->platform->code, $o->ordered_at->toDateTimeString(), $o->status, $o->customer?->name,
                    $o->subtotal, $o->discount_seller, $o->discount_platform, $o->shipping_fee_buyer, $o->total_amount, $o->refunded_amount];
            }
        })();
        return [$head, $rows, 'don-hang-' . $from->toDateString() . '_' . $to->toDateString()];
    }

    private function csv(string $name, array $head, iterable $rows)
    {
        return response()->streamDownload(function () use ($head, $rows) {
            $h = fopen('php://output', 'w');
            Csv::bom($h);
            Csv::write($h, $head);
            foreach ($rows as $row) {
                Csv::write($h, $row);
            }
            fclose($h);
        }, $name . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function xlsx(string $name, string $sheet, array $head, iterable $rows)
    {
        return response()->streamDownload(
            fn () => XlsxExport::write('php://output', $sheet, $head, $rows),
            $name . '.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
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
