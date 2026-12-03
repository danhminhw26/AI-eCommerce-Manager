<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\InventoryTransaction;
use App\Services\InventoryService;
use DomainException;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function __construct(private InventoryService $inventory)
    {
    }

    public function index(Request $r)
    {
        return Inventory::query()
            ->with(['variant:id,product_id,sku,name', 'variant.product:id,name', 'warehouse:id,name'])
            ->when($r->boolean('low_stock'), fn ($q) => $q->where('reorder_level', '>', 0)->whereRaw('quantity - reserved <= reorder_level'))
            ->when($r->query('q'), fn ($q, $s) => $q->whereHas('variant', fn ($v) => $v->where('sku', 'like', '%' . addcslashes($s, '%_\\') . '%')))
            ->orderBy('id')->paginate((int) $r->query('per_page', 20));
    }

    /** Dòng hàng của đơn đã ghi nhận nhưng không đủ tồn để giữ/xuất: cần nhập kho hoặc kiểm kê. */
    public function shortages()
    {
        return \App\Models\OrderItem::query()->where('stock_state', 'shortage')
            ->with(['order:id,platform_order_id,shop_id,status,ordered_at', 'variant:id,sku'])
            ->orderBy('id')->paginate(30);
    }

    public function history(Inventory $inventory)
    {
        return InventoryTransaction::where('inventory_id', $inventory->id)->latest('id')->paginate(30);
    }

    /** action: receipt (nhập), issue (xuất), set (kiểm kê về số lượng chỉ định), reorder_level. */
    public function adjust(Request $r)
    {
        $d = $r->validate([
            'variant_id' => ['required', 'exists:product_variants,id'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'action' => ['required', 'in:receipt,issue,set,reorder_level'],
            'quantity' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        try {
            $svc = $this->inventory;
            $v = (int) $d['variant_id'];
            $w = $d['warehouse_id'] ?? null;
            $uid = $r->user()->id;
            $inv = match ($d['action']) {
                'receipt' => $svc->receive($v, $d['quantity'], $w, $d['note'] ?? null, $uid),
                'issue' => $svc->issue($v, $d['quantity'], $w, $d['note'] ?? null, $uid),
                'set' => $svc->adjustTo($v, $d['quantity'], $w, $d['note'] ?? null, $uid),
                'reorder_level' => $svc->setReorderLevel($v, $d['quantity'], $w),
            };
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return $inv;
    }
}
