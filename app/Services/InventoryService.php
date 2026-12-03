<?php

namespace App\Services;

use App\Models\Inventory;
use App\Models\InventoryTransaction;
use App\Models\Warehouse;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Mọi thay đổi tồn kho đi qua đây: có transaction, khóa dòng (lockForUpdate),
 * chặn tồn âm và ghi lịch sử biến động.
 */
class InventoryService
{
    public function receive(int $variantId, int $qty, ?int $warehouseId = null, ?string $note = null, ?int $userId = null): Inventory
    {
        $this->assertPositive($qty);
        return $this->apply($variantId, $warehouseId, $qty, 0, 'receipt', $note, $userId);
    }

    public function issue(int $variantId, int $qty, ?int $warehouseId = null, ?string $note = null, ?int $userId = null, ?array $ref = null): Inventory
    {
        $this->assertPositive($qty);
        return $this->apply($variantId, $warehouseId, -$qty, 0, 'issue', $note, $userId, $ref);
    }

    /** Kiểm kê: đặt tồn thực tế về một con số cụ thể. */
    public function adjustTo(int $variantId, int $newQty, ?int $warehouseId = null, ?string $note = null, ?int $userId = null): Inventory
    {
        if ($newQty < 0) {
            throw new DomainException('Tồn kho không được âm.');
        }
        return DB::transaction(function () use ($variantId, $newQty, $warehouseId, $note, $userId) {
            $inv = $this->lockRow($variantId, $warehouseId);
            return $this->apply($variantId, $warehouseId, $newQty - $inv->quantity, 0, 'adjustment', $note, $userId);
        });
    }

    /** Giữ hàng cho đơn chưa xuất; chỉ giữ được phần còn khả dụng (hạn chế bán vượt tồn). */
    public function reserve(int $variantId, int $qty, ?int $warehouseId = null, ?array $ref = null): Inventory
    {
        $this->assertPositive($qty);
        return $this->apply($variantId, $warehouseId, 0, $qty, 'reserve', null, null, $ref);
    }

    /** Xuất kho phần đã giữ: giảm cả tồn thực tế lẫn số giữ (đơn đã giao cho vận chuyển). */
    public function fulfillReserved(int $variantId, int $qty, ?int $warehouseId = null, ?array $ref = null): Inventory
    {
        $this->assertPositive($qty);
        return $this->apply($variantId, $warehouseId, -$qty, -$qty, 'issue', null, null, $ref);
    }

    public function release(int $variantId, int $qty, ?int $warehouseId = null, ?array $ref = null): Inventory
    {
        $this->assertPositive($qty);
        return $this->apply($variantId, $warehouseId, 0, -$qty, 'release', null, null, $ref);
    }

    public function setReorderLevel(int $variantId, int $level, ?int $warehouseId = null): Inventory
    {
        return DB::transaction(function () use ($variantId, $level, $warehouseId) {
            $inv = $this->lockRow($variantId, $warehouseId);
            $inv->update(['reorder_level' => max(0, $level)]);
            return $inv;
        });
    }

    private function apply(int $variantId, ?int $warehouseId, int $dQty, int $dReserved, string $type, ?string $note, ?int $userId, ?array $ref = null): Inventory
    {
        return DB::transaction(function () use ($variantId, $warehouseId, $dQty, $dReserved, $type, $note, $userId, $ref) {
            $inv = $this->lockRow($variantId, $warehouseId);
            $qty = $inv->quantity + $dQty;
            $reserved = $inv->reserved + $dReserved;

            if ($qty < 0) {
                throw new DomainException("Không đủ tồn kho (hiện có {$inv->quantity}).");
            }
            if ($reserved < 0 || $reserved > $qty) {
                throw new DomainException('Số lượng giữ hàng vượt tồn khả dụng hoặc nhỏ hơn 0.');
            }

            $inv->update(['quantity' => $qty, 'reserved' => $reserved]);
            InventoryTransaction::create([
                'inventory_id' => $inv->id,
                'type' => $type,
                'quantity_change' => $dQty !== 0 ? $dQty : $dReserved,
                'balance_after' => $qty,
                'ref_type' => $ref['type'] ?? null,
                'ref_id' => $ref['id'] ?? null,
                'note' => $note,
                'user_id' => $userId,
            ]);
            return $inv->refresh();
        });
    }

    /** Lấy (hoặc tạo) dòng tồn kho và khóa nó cho đến hết transaction. */
    private function lockRow(int $variantId, ?int $warehouseId): Inventory
    {
        $wid = $warehouseId ?? Warehouse::where('is_default', true)->value('id')
            ?? throw new DomainException('Chưa có kho mặc định.');
        Inventory::firstOrCreate(['warehouse_id' => $wid, 'variant_id' => $variantId]);
        return Inventory::where(['warehouse_id' => $wid, 'variant_id' => $variantId])->lockForUpdate()->firstOrFail();
    }

    private function assertPositive(int $qty): void
    {
        if ($qty <= 0) {
            throw new DomainException('Số lượng phải lớn hơn 0.');
        }
    }
}
