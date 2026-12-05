<?php

namespace App\Services\Ai;

use App\Models\Inventory;
use App\Models\OrderItem;
use App\Models\Shop;
use App\Models\User;
use App\Services\ReportService;
use Carbon\Carbon;
use InvalidArgumentException;
use Throwable;

/**
 * Công cụ chỉ-đọc mà mô hình được phép gọi. Mọi con số đều đến từ ReportService/database,
 * mô hình không tự tính. Công cụ chỉ hiện với người dùng có đúng quyền như các API tương ứng.
 */
class AiToolbox
{
    public function __construct(private ReportService $reports)
    {
    }

    /** @return array<int,array> định nghĩa công cụ theo định dạng của Anthropic API */
    public function definitions(User $user): array
    {
        $out = [];
        foreach ($this->tools() as $name => $t) {
            if ($this->allowed($user, $t['perms'])) {
                $out[] = ['name' => $name, 'description' => $t['description'], 'input_schema' => $t['schema']];
            }
        }
        return $out;
    }

    public function execute(User $user, string $name, array $input): array
    {
        $t = $this->tools()[$name] ?? null;
        if (!$t || !$this->allowed($user, $t['perms'])) {
            return ['error' => "Công cụ không khả dụng: $name"];
        }
        try {
            return $t['run']($input);
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];   // lỗi tham số: để mô hình tự sửa và gọi lại
        }
    }

    private function allowed(User $user, array $perms): bool
    {
        foreach ($perms as $p) {
            if ($user->hasPermission($p)) {
                return true;
            }
        }
        return false;
    }

    private function tools(): array
    {
        $period = [
            'from' => ['type' => 'string', 'description' => 'Ngày bắt đầu YYYY-MM-DD (mặc định: 29 ngày trước ngày kết thúc)'],
            'to' => ['type' => 'string', 'description' => 'Ngày kết thúc YYYY-MM-DD (mặc định: hôm nay)'],
            'platform' => ['type' => 'string', 'enum' => ['shopee', 'tiktok_shop'], 'description' => 'Lọc theo sàn (bỏ trống = cả hai)'],
        ];
        $obj = fn (array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new \stdClass(), 'required' => $req];

        return [
            'get_business_summary' => [
                'perms' => ['reports.view'],
                'description' => 'Tổng hợp kinh doanh trong một khoảng ngày theo NGÀY ĐẶT HÀNG: số đơn, doanh thu bán hàng, hoàn tiền, doanh thu sau hoàn, tỷ lệ hủy/hoàn. Phí sàn, giá vốn, tiền thực nhận và lợi nhuận chỉ tính trên đơn đã hoàn tất; profit = null nghĩa là CHƯA ĐỦ DỮ LIỆU (xem profit_blockers), tuyệt đối không tự ước lượng. Gọi nhiều lần với các khoảng khác nhau để so sánh kỳ.',
                'schema' => $obj($period),
                'run' => function (array $in) {
                    [$from, $to] = $this->period($in);
                    $s = $this->reports->summary($from, $to, null, $this->platform($in));
                    return array_intersect_key($s, array_flip([
                        'from', 'to', 'orders_total', 'orders_valid', 'orders_completed', 'orders_cancelled', 'orders_returned', 'qty_valid',
                        'gross_sales', 'seller_discount', 'platform_discount', 'refunds', 'net_revenue', 'platform_fees', 'shipping_fee_seller',
                        'realized_payout', 'cogs', 'expenses', 'profit', 'profit_status', 'profit_blockers', 'cancel_rate', 'return_rate', 'warnings',
                    ]));
                },
            ],
            'get_daily_metrics' => [
                'perms' => ['reports.view'],
                'description' => 'Số liệu theo từng ngày và từng gian hàng (tối đa 62 dòng) để phát hiện xu hướng tăng/giảm.',
                'schema' => $obj($period),
                'run' => function (array $in) {
                    [$from, $to] = $this->period($in);
                    $rows = $this->reports->daily($from, $to, null, $this->platform($in));
                    $keep = array_flip(['date', 'platform', 'shop_name', 'orders_valid', 'qty_valid', 'gross_sales', 'refunds', 'net_revenue', 'expenses', 'profit']);
                    return [
                        'truncated' => count($rows) > 62,
                        'rows' => array_map(fn ($r) => array_intersect_key($r, $keep), array_slice($rows, -62)),
                    ];
                },
            ],
            'get_top_products' => [
                'perms' => ['reports.view'],
                'description' => 'Xếp hạng SKU theo số lượng hoặc doanh thu (không tính đơn hủy/hoàn hàng). gross_margin = doanh thu − giá vốn, chưa gồm phí sàn/vận chuyển/quảng cáo; null và cost_missing = true nếu thiếu giá vốn.',
                'schema' => $obj($period + [
                    'sort' => ['type' => 'string', 'enum' => ['revenue', 'quantity']],
                    'limit' => ['type' => 'integer', 'description' => 'Tối đa 20'],
                ]),
                'run' => function (array $in) {
                    [$from, $to] = $this->period($in);
                    $sort = ($in['sort'] ?? 'revenue') === 'quantity' ? 'quantity' : 'revenue';
                    return ['rows' => $this->reports->topProducts($from, $to, null, $this->platform($in), $sort, max(1, min((int) ($in['limit'] ?? 10), 20)))];
                },
            ],
            'project_month_end_revenue' => [
                'perms' => ['reports.view'],
                'description' => 'Dự báo doanh thu bán hàng cuối tháng hiện tại bằng phép tính tuyến tính đơn giản (trung bình mỗi ngày đã qua × số ngày trong tháng), đã được tính sẵn trên máy chủ. Không tính mùa vụ hay khuyến mãi; hãy nói rõ giới hạn này khi trả lời.',
                'schema' => $obj(['platform' => $period['platform']]),
                'run' => function (array $in) {
                    $now = now();
                    $s = $this->reports->summary($now->copy()->startOfMonth(), $now->copy()->endOfDay(), null, $this->platform($in));
                    $elapsed = max(1, $now->day);
                    $avg = $s['gross_sales'] / $elapsed;
                    return [
                        'month' => $now->format('Y-m'), 'elapsed_days' => $elapsed, 'days_in_month' => $now->daysInMonth,
                        'revenue_so_far' => $s['gross_sales'], 'avg_per_day' => (int) round($avg),
                        'projected_gross_sales' => (int) round($avg * $now->daysInMonth),
                        'method' => 'tuyến tính: trung bình mỗi ngày × số ngày trong tháng',
                        'caution' => 'Không tính mùa vụ, khuyến mãi hay đơn chưa chốt; chỉ mang tính tham khảo.',
                    ];
                },
            ],
            'get_inventory_status' => [
                'perms' => ['inventory.view', 'inventory.manage'],
                'description' => 'Tình trạng tồn kho: SKU sắp hết (khả dụng ≤ ngưỡng cảnh báo) và số dòng hàng của đơn không đủ tồn để giữ/xuất.',
                'schema' => $obj(['limit' => ['type' => 'integer', 'description' => 'Tối đa 20 SKU']]),
                'run' => function (array $in) {
                    $low = Inventory::query()->with('variant:id,sku,product_id', 'variant.product:id,name')
                        ->where('reorder_level', '>', 0)->whereRaw('quantity - reserved <= reorder_level')
                        ->orderByRaw('quantity - reserved')->limit(max(1, min((int) ($in['limit'] ?? 10), 20)))->get();
                    return [
                        'low_stock_total' => Inventory::where('reorder_level', '>', 0)->whereRaw('quantity - reserved <= reorder_level')->count(),
                        'low_stock' => $low->map(fn ($i) => ['sku' => $i->variant?->sku, 'product' => $i->variant?->product?->name,
                            'quantity' => $i->quantity, 'reserved' => $i->reserved, 'available' => $i->quantity - $i->reserved, 'reorder_level' => $i->reorder_level])->all(),
                        'order_lines_short_of_stock' => OrderItem::where('stock_state', 'shortage')->count(),
                    ];
                },
            ],
            'get_connection_status' => [
                'perms' => ['integrations.manage'],
                'description' => 'Trạng thái kết nối từng gian hàng với Shopee/TikTok Shop (không có token) và thời điểm đồng bộ gần nhất. Dùng để biết dữ liệu có thể chưa đầy đủ vì chưa kết nối hoặc đồng bộ lỗi.',
                'schema' => $obj([]),
                'run' => fn (array $in) => ['shops' => Shop::with('platform:id,code', 'syncStates')->orderBy('id')->get()->map(fn ($s) => [
                    'name' => $s->name, 'platform' => $s->platform->code, 'status' => $s->status,
                    'last_error' => $s->last_error ? mb_substr($s->last_error, 0, 200) : null,
                    'last_synced' => $s->syncStates->pluck('last_synced_at', 'resource'),
                ])->all()],
            ],
        ];
    }

    private function period(array $in): array
    {
        $to = isset($in['to']) ? $this->date($in['to'])->endOfDay() : now()->endOfDay();
        $from = isset($in['from']) ? $this->date($in['from'])->startOfDay() : $to->copy()->subDays(29)->startOfDay();
        if ($from->gt($to)) {
            throw new InvalidArgumentException('Ngày bắt đầu phải trước hoặc bằng ngày kết thúc.');
        }
        if ($from->diffInDays($to) > 366) {
            throw new InvalidArgumentException('Khoảng thời gian tối đa 366 ngày.');
        }
        return [$from, $to];
    }

    private function date(mixed $s): Carbon
    {
        try {
            $d = Carbon::createFromFormat('!Y-m-d', (string) $s);
        } catch (Throwable) {
            $d = null;
        }
        if (!$d || $d->format('Y-m-d') !== (string) $s) {
            throw new InvalidArgumentException("Ngày không hợp lệ: \"$s\". Dùng định dạng YYYY-MM-DD.");
        }
        return $d;
    }

    private function platform(array $in): ?string
    {
        $p = $in['platform'] ?? null;
        if ($p !== null && !in_array($p, ['shopee', 'tiktok_shop'], true)) {
            throw new InvalidArgumentException('platform chỉ nhận shopee hoặc tiktok_shop.');
        }
        return $p;
    }
}
