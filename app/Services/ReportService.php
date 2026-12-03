<?php

namespace App\Services;

use App\Models\Shop;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Báo cáo doanh thu và lợi nhuận, tính trực tiếp từ database (không ước lượng).
 *
 * Quy ước (xem docs/01-thiet-ke-he-thong.md mục 6):
 *  - Kỳ báo cáo theo NGÀY ĐẶT HÀNG (orders.ordered_at), múi giờ ứng dụng.
 *  - "Hợp lệ" = đơn không bị hủy. Doanh thu bán hàng = tổng tiền hàng (subtotal) của đơn hợp lệ.
 *  - Doanh thu sau hoàn = bán hàng − giảm giá người bán chịu − hoàn tiền (orders.refunded_amount là nguồn duy nhất cho hoàn tiền).
 *  - Giảm giá do sàn tài trợ chỉ hiển thị để tham khảo, KHÔNG trừ khỏi doanh thu.
 *  - Lợi nhuận chỉ tính trên đơn đã HOÀN TẤT (đã có phí và giá vốn chốt). Đơn đang xử lý/giao nằm ở "pipeline".
 *  - Phí vận chuyển người bán chịu lấy từ orders.shipping_fee_seller; dòng platform_fees loại 'shipping_seller' bị bỏ qua để không trừ hai lần.
 *  - Thiếu giá vốn (cost_price_snapshot NULL) hoặc đơn hoàn tất chưa có phí sàn => lợi nhuận = null kèm lý do, không ước lượng.
 */
class ReportService
{
    private const SUM_KEYS = [
        'orders_total', 'orders_cancelled', 'orders_returned', 'orders_valid', 'orders_completed',
        'qty_valid', 'gross_sales', 'seller_discount', 'platform_discount', 'refunds',
        'c_gross', 'c_seller_discount', 'c_refunds', 'c_shipping_seller', 'c_fees', 'c_cogs',
        'c_missing_cost_items', 'c_fee_missing_orders', 'returned_without_refund', 'expenses',
    ];

    public function daily(Carbon $from, Carbon $to, ?int $shopId = null, ?string $platform = null): array
    {
        $ids = $this->shopIds($shopId, $platform);
        $rows = [];

        $this->orderAggregates($from, $to, $ids, $rows);
        $this->itemAggregates($from, $to, $ids, $rows);
        $this->feeAggregates($from, $to, $ids, $rows);
        $this->expenseAggregates($from, $to, $ids, $rows, $shopId === null && $platform === null);

        ksort($rows);
        $shops = Shop::with('platform:id,code')->whereIn('id', $ids)->get()->keyBy('id');
        return array_values(array_map(function ($r) use ($shops) {
            $r = $this->finalize($r);
            $shop = $shops[$r['shop_id']] ?? null;
            $r['shop_name'] = $shop?->name ?? 'Chưa phân bổ';
            $r['platform'] = $shop?->platform?->code;
            return $r;
        }, $rows));
    }

    public function summary(Carbon $from, Carbon $to, ?int $shopId = null, ?string $platform = null): array
    {
        $sum = array_fill_keys(self::SUM_KEYS, 0);
        foreach ($this->daily($from, $to, $shopId, $platform) as $r) {
            foreach (self::SUM_KEYS as $k) {
                $sum[$k] += $r[$k];
            }
        }
        return ['from' => $from->toDateString(), 'to' => $to->toDateString()] + $this->finalize($sum);
    }

    /** Đối soát từng gian hàng + tổng. */
    public function byShop(Carbon $from, Carbon $to): array
    {
        $out = [];
        foreach (Shop::with('platform:id,code,name')->orderBy('id')->get() as $shop) {
            $out[] = ['shop_id' => $shop->id, 'shop_name' => $shop->name, 'platform' => $shop->platform->code]
                + $this->summary($from, $to, $shop->id);
        }
        return ['shops' => $out, 'total' => $this->summary($from, $to)];
    }

    /**
     * Xếp hạng SKU. "Lãi gộp" = doanh thu SKU − giá vốn, KHÔNG gồm phí sàn/vận chuyển/quảng cáo,
     * và là null nếu có dòng hàng chưa có giá vốn. Doanh thu SKU tính theo dòng hàng, trước voucher cấp đơn.
     */
    public function topProducts(Carbon $from, Carbon $to, ?int $shopId = null, ?string $platform = null, string $sort = 'quantity', int $limit = 10): array
    {
        $ids = $this->shopIds($shopId, $platform);
        $order = $sort === 'revenue' ? 'revenue' : 'quantity';
        $rows = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')
            ->whereBetween('o.ordered_at', [$from, $to])->whereIn('o.shop_id', $ids)
            ->whereNotIn('o.status', ['cancelled', 'returned'])
            ->selectRaw('COALESCE(i.sku, i.name) as item_key, MAX(i.sku) as sku, MAX(i.name) as name,
                SUM(i.quantity) as quantity,
                SUM(i.quantity * i.unit_price - i.discount_seller) as revenue,
                SUM(CASE WHEN i.cost_price_snapshot IS NOT NULL THEN i.quantity * i.cost_price_snapshot ELSE 0 END) as cogs,
                SUM(CASE WHEN i.cost_price_snapshot IS NULL THEN 1 ELSE 0 END) as missing_cost_lines')
            ->groupByRaw('COALESCE(i.sku, i.name)')->orderByDesc($order)->limit($limit)->get();
        $total = max(1, (int) $rows->sum('revenue'));
        return $rows->map(fn ($r) => [
            'sku' => $r->sku, 'name' => $r->name, 'quantity' => (int) $r->quantity,
            'revenue' => (int) $r->revenue, 'revenue_share_in_list' => round($r->revenue / $total, 4),
            'cogs' => (int) $r->cogs,
            'gross_margin' => $r->missing_cost_lines > 0 ? null : (int) $r->revenue - (int) $r->cogs,
            'cost_missing' => $r->missing_cost_lines > 0,
        ])->all();
    }

    // ---------- truy vấn gộp ----------

    private function orderAggregates(Carbon $from, Carbon $to, array $ids, array &$rows): void
    {
        $q = DB::table('orders')->whereBetween('ordered_at', [$from, $to])->whereIn('shop_id', $ids)
            ->selectRaw("DATE(ordered_at) as d, shop_id, COUNT(*) as orders_total,
                SUM(CASE WHEN status='cancelled' THEN 1 ELSE 0 END) as orders_cancelled,
                SUM(CASE WHEN status='returned' THEN 1 ELSE 0 END) as orders_returned,
                SUM(CASE WHEN status<>'cancelled' THEN 1 ELSE 0 END) as orders_valid,
                SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as orders_completed,
                SUM(CASE WHEN status<>'cancelled' THEN subtotal ELSE 0 END) as gross_sales,
                SUM(CASE WHEN status<>'cancelled' THEN discount_seller ELSE 0 END) as seller_discount,
                SUM(CASE WHEN status<>'cancelled' THEN discount_platform ELSE 0 END) as platform_discount,
                SUM(CASE WHEN status<>'cancelled' THEN refunded_amount ELSE 0 END) as refunds,
                SUM(CASE WHEN status='completed' THEN subtotal ELSE 0 END) as c_gross,
                SUM(CASE WHEN status='completed' THEN discount_seller ELSE 0 END) as c_seller_discount,
                SUM(CASE WHEN status='completed' THEN refunded_amount ELSE 0 END) as c_refunds,
                SUM(CASE WHEN status='completed' THEN shipping_fee_seller ELSE 0 END) as c_shipping_seller,
                SUM(CASE WHEN status='returned' AND refunded_amount=0 THEN 1 ELSE 0 END) as returned_without_refund")
            ->groupByRaw('DATE(ordered_at), shop_id')->get();
        $this->merge($rows, $q, ['orders_total', 'orders_cancelled', 'orders_returned', 'orders_valid', 'orders_completed',
            'gross_sales', 'seller_discount', 'platform_discount', 'refunds', 'c_gross', 'c_seller_discount', 'c_refunds',
            'c_shipping_seller', 'returned_without_refund']);
    }

    private function itemAggregates(Carbon $from, Carbon $to, array $ids, array &$rows): void
    {
        $q = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')
            ->whereBetween('o.ordered_at', [$from, $to])->whereIn('o.shop_id', $ids)
            ->selectRaw("DATE(o.ordered_at) as d, o.shop_id,
                SUM(CASE WHEN o.status<>'cancelled' THEN i.quantity ELSE 0 END) as qty_valid,
                SUM(CASE WHEN o.status='completed' AND i.cost_price_snapshot IS NOT NULL THEN i.quantity * i.cost_price_snapshot ELSE 0 END) as c_cogs,
                SUM(CASE WHEN o.status='completed' AND i.cost_price_snapshot IS NULL THEN 1 ELSE 0 END) as c_missing_cost_items")
            ->groupByRaw('DATE(o.ordered_at), o.shop_id')->get();
        $this->merge($rows, $q, ['qty_valid', 'c_cogs', 'c_missing_cost_items']);
    }

    private function feeAggregates(Carbon $from, Carbon $to, array $ids, array &$rows): void
    {
        $fees = DB::table('platform_fees as f')->join('orders as o', 'o.id', '=', 'f.order_id')
            ->whereBetween('o.ordered_at', [$from, $to])->whereIn('o.shop_id', $ids)
            ->where('o.status', 'completed')->where('f.fee_type', '<>', 'shipping_seller')
            ->selectRaw('DATE(o.ordered_at) as d, o.shop_id, SUM(f.amount) as c_fees')
            ->groupByRaw('DATE(o.ordered_at), o.shop_id')->get();
        $this->merge($rows, $fees, ['c_fees']);

        // Đơn hoàn tất chưa có bất kỳ khoản phí sàn nào => chưa đủ dữ liệu để tính lợi nhuận.
        $missing = DB::table('orders as o')->whereBetween('o.ordered_at', [$from, $to])->whereIn('o.shop_id', $ids)
            ->where('o.status', 'completed')
            ->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('platform_fees as f')
                ->whereColumn('f.order_id', 'o.id')->where('f.fee_type', '<>', 'shipping_seller'))
            ->selectRaw('DATE(o.ordered_at) as d, o.shop_id, COUNT(*) as c_fee_missing_orders')
            ->groupByRaw('DATE(o.ordered_at), o.shop_id')->get();
        $this->merge($rows, $missing, ['c_fee_missing_orders']);
    }

    private function expenseAggregates(Carbon $from, Carbon $to, array $ids, array &$rows, bool $includeUnallocated): void
    {
        $q = DB::table('expenses')->whereBetween('incurred_on', [$from->toDateString(), $to->toDateString()])
            ->where(function ($w) use ($ids, $includeUnallocated) {
                $w->whereIn('shop_id', $ids);
                if ($includeUnallocated) {
                    $w->orWhereNull('shop_id');
                }
            })
            ->selectRaw('incurred_on as d, shop_id, SUM(amount) as expenses')->groupBy('incurred_on', 'shop_id')->get();
        $this->merge($rows, $q, ['expenses']);
    }

    private function merge(array &$rows, $result, array $keys): void
    {
        foreach ($result as $r) {
            $day = substr((string) $r->d, 0, 10);
            $k = $day . '|' . str_pad((string) ($r->shop_id ?? 0), 10, '0', STR_PAD_LEFT);
            $rows[$k] ??= ['date' => $day, 'shop_id' => $r->shop_id] + array_fill_keys(self::SUM_KEYS, 0);
            foreach ($keys as $key) {
                $rows[$k][$key] = (int) $r->$key;
            }
        }
    }

    /** Tính các chỉ số dẫn xuất từ số liệu cơ sở (dùng chung cho dòng ngày và tổng kỳ). */
    private function finalize(array $r): array
    {
        $r['net_revenue'] = $r['gross_sales'] - $r['seller_discount'] - $r['refunds'];
        $c_net = $r['c_gross'] - $r['c_seller_discount'] - $r['c_refunds'];
        $r['realized_net_revenue'] = $c_net;
        $r['realized_payout'] = $c_net - $r['c_fees'] - $r['c_shipping_seller'];   // tiền thực nhận (đơn hoàn tất)
        $r['platform_fees'] = $r['c_fees'];
        $r['shipping_fee_seller'] = $r['c_shipping_seller'];
        $r['cogs'] = $r['c_cogs'];

        $blockers = array_filter([
            'missing_cost_items' => $r['c_missing_cost_items'],
            'orders_missing_fees' => $r['c_fee_missing_orders'],
        ]);
        $r['profit_blockers'] = $blockers;
        $r['profit_status'] = $blockers ? 'insufficient_data' : 'complete';
        $r['profit'] = $blockers ? null : $r['realized_payout'] - $r['c_cogs'] - $r['expenses'];

        $r['cancel_rate'] = $r['orders_total'] ? round($r['orders_cancelled'] / $r['orders_total'], 4) : null;
        $r['return_rate'] = $r['orders_total'] ? round($r['orders_returned'] / $r['orders_total'], 4) : null;
        $r['warnings'] = $r['returned_without_refund'] > 0
            ? ["{$r['returned_without_refund']} đơn hoàn hàng chưa có số tiền hoàn: doanh thu sau hoàn có thể bị cao hơn thực tế."] : [];
        return $r;
    }

    private function shopIds(?int $shopId, ?string $platform): array
    {
        return Shop::query()
            ->when($shopId, fn ($q) => $q->where('id', $shopId))
            ->when($platform, fn ($q) => $q->whereHas('platform', fn ($p) => $p->where('code', $platform)))
            ->pluck('id')->all();
    }
}
