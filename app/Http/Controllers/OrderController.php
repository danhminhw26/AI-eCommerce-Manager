<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $r)
    {
        $r->validate(['from' => 'nullable|date', 'to' => 'nullable|date', 'per_page' => 'nullable|integer|min:1|max:100']);
        return Order::query()
            ->with(['shop:id,name,platform_id', 'shop.platform:id,code', 'customer:id,name'])
            ->withCount('items')
            ->when($r->query('q'), function ($q, $s) {
                $like = '%' . addcslashes($s, '%_\\') . '%';
                $q->where(fn ($w) => $w->where('platform_order_id', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like)));
            })
            ->when($r->query('shop_id'), fn ($q, $v) => $q->where('shop_id', $v))
            ->when($r->query('platform'), fn ($q, $v) => $q->whereHas('shop.platform', fn ($p) => $p->where('code', $v)))
            ->when($r->query('status'), fn ($q, $v) => $q->where('status', $v))
            // Mốc ngày theo múi giờ ứng dụng (đặt APP_TIMEZONE=Asia/Ho_Chi_Minh).
            ->when($r->query('from'), fn ($q, $v) => $q->where('ordered_at', '>=', \Carbon\Carbon::parse($v)->startOfDay()))
            ->when($r->query('to'), fn ($q, $v) => $q->where('ordered_at', '<=', \Carbon\Carbon::parse($v)->endOfDay()))
            ->orderByDesc('ordered_at')
            ->paginate((int) $r->query('per_page', 20));
    }

    public function show(Order $order)
    {
        return $order->load(['shop.platform', 'customer', 'items.variant:id,sku', 'statusHistories' => fn ($q) => $q->orderBy('changed_at'), 'payments', 'refunds']);
    }
}
