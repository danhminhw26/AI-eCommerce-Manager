<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Shop;
use DomainException;

/**
 * Đưa tồn kho theo trạng thái đơn hàng (idempotent, chạy lại không giữ/trừ hai lần):
 *   pending, processing  -> giữ hàng (reserved)
 *   shipped, completed    -> xuất kho (issued) nếu ecommerce.inventory.issue_on_ship, ngược lại chỉ nhả phần đã giữ
 *   cancelled             -> nhả hàng (released)
 *   returned              -> nhả phần còn đang giữ; hàng đã xuất không tự nhập lại (nhập kho thủ công sau khi kiểm hàng hoàn)
 * Chỉ áp dụng cho đơn đặt từ shops.inventory_tracking_from trở đi. Thiếu tồn không chặn việc ghi đơn:
 * dòng hàng được đánh dấu 'shortage' và thử lại ở lần đồng bộ sau.
 */
class StockReservationService
{
    public function __construct(private InventoryService $inventory)
    {
    }

    public function apply(Order $order, Shop $shop): void
    {
        $from = $shop->inventory_tracking_from;
        if (!$from || $order->ordered_at->lt($from)) {
            return;
        }
        foreach ($order->items as $item) {
            if ($item->variant_id) {
                $this->applyItem($order, $item);
            }
        }
    }

    private function target(string $status): string
    {
        return match ($status) {
            'pending', 'processing' => 'reserved',
            'shipped', 'completed' => config('ecommerce.inventory.issue_on_ship', true) ? 'issued' : 'released',
            'cancelled' => 'released',
            default => 'keep',   // returned và trạng thái lạ
        };
    }

    private function applyItem(Order $order, OrderItem $item): void
    {
        $state = $item->stock_state;
        $target = $this->target($order->status);
        $qty = $item->stock_qty ?: $item->quantity;
        $ref = ['type' => 'order', 'id' => $order->id];
        $untouched = in_array($state, ['none', 'shortage'], true);

        try {
            if ($target === 'reserved' && $untouched) {
                $this->inventory->reserve($item->variant_id, $qty, null, $ref);
                $item->update(['stock_state' => 'reserved', 'stock_qty' => $qty]);
            } elseif ($target === 'issued' && ($state === 'reserved' || $untouched)) {
                $state === 'reserved'
                    ? $this->inventory->fulfillReserved($item->variant_id, $qty, null, $ref)
                    : $this->inventory->issue($item->variant_id, $qty, null, null, null, $ref);
                $item->update(['stock_state' => 'issued', 'stock_qty' => $qty]);
            } elseif (in_array($target, ['released', 'keep'], true)) {
                if ($state === 'reserved') {
                    $this->inventory->release($item->variant_id, $qty, null, $ref);
                    $item->update(['stock_state' => 'released']);
                } elseif ($untouched && $target === 'released') {
                    $item->update(['stock_state' => 'released']);   // chưa từng giữ: không có gì để nhả
                }
            }
        } catch (DomainException) {
            // Thiếu tồn hoặc chưa có kho mặc định: giữ đơn, đánh dấu để xử lý và thử lại.
            $item->update(['stock_state' => 'shortage']);
        }
    }
}
