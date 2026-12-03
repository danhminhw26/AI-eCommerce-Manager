<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $r)
    {
        return Customer::query()
            ->when($r->query('q'), function ($q, $s) {
                $like = '%' . addcslashes($s, '%_\\') . '%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($r->query('segment'), fn ($q, $v) => $q->where('segment', $v))
            ->when($r->query('shop_id'), fn ($q, $v) => $q->where('shop_id', $v))
            ->orderByDesc('total_spent')->paginate((int) $r->query('per_page', 20));
    }

    public function show(Customer $customer)
    {
        return $customer->load(['addresses', 'orders' => fn ($q) => $q->latest('ordered_at')->limit(20)]);
    }

    /** Khách mới trong kỳ và khách quay lại (từ 2 đơn trở lên). */
    public function stats(Request $r)
    {
        $from = $r->query('from') ? \Carbon\Carbon::parse($r->query('from'))->startOfDay() : now()->subDays(29)->startOfDay();
        $to = $r->query('to') ? \Carbon\Carbon::parse($r->query('to'))->endOfDay() : now()->endOfDay();
        return [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'new_customers' => Customer::whereBetween('first_order_at', [$from, $to])->count(),
            'returning_customers' => Customer::where('total_orders', '>=', 2)->whereBetween('last_order_at', [$from, $to])->count(),
            'total_customers' => Customer::count(),
        ];
    }
}
