<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use Illuminate\Http\Request;

class ExpenseController extends Controller
{
    public function index(Request $r)
    {
        return Expense::query()->with('shop:id,name')
            ->when($r->query('from'), fn ($q, $v) => $q->whereDate('incurred_on', '>=', $v))
            ->when($r->query('to'), fn ($q, $v) => $q->whereDate('incurred_on', '<=', $v))
            ->when($r->query('shop_id'), fn ($q, $v) => $q->where('shop_id', $v))
            ->when($r->query('category'), fn ($q, $v) => $q->where('category', $v))
            ->orderByDesc('incurred_on')->paginate((int) $r->query('per_page', 20));
    }

    /** Chi phí quảng cáo nhập tay/CSV tạm thời ghi với category = advertising cho đến khi có module quảng cáo. */
    public function store(Request $r)
    {
        $d = $r->validate([
            'shop_id' => ['nullable', 'exists:shops,id'],
            'category' => ['required', 'string', 'max:60'],
            'amount' => ['required', 'integer', 'min:1'],
            'incurred_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        return response()->json(Expense::create($d + ['user_id' => $r->user()->id]), 201);
    }

    public function destroy(Expense $expense)
    {
        $expense->delete();
        return response()->noContent();
    }
}
