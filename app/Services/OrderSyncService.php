<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\ProductVariant;
use App\Models\PlatformProduct;
use App\Models\Shop;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Ghi đơn hàng đã chuẩn hóa từ sàn vào database, idempotent:
 * gọi nhiều lần với cùng dữ liệu không tạo đơn hay lịch sử trùng.
 * Lớp này không biết gì về Shopee/TikTok; các *OrderService của từng sàn
 * chuyển dữ liệu gốc về mảng chuẩn hóa rồi gọi upsert().
 */
class OrderSyncService
{
    public function __construct(private CustomerService $customers, private StockReservationService $stock)
    {
    }

    public function upsert(Shop $shop, array $d, string $source = 'sync'): Order
    {
        try {
            return $this->doUpsert($shop, $d, $source);
        } catch (QueryException $e) {
            // Hai tiến trình cùng tạo một đơn: thử lại một lần, lần này đơn đã tồn tại.
            if ($e->getCode() === '23000') {
                return $this->doUpsert($shop, $d, $source);
            }
            throw $e;
        }
    }

    private function doUpsert(Shop $shop, array $d, string $source): Order
    {
        return DB::transaction(function () use ($shop, $d, $source) {
            $order = Order::where(['shop_id' => $shop->id, 'platform_order_id' => $d['platform_order_id']])
                ->lockForUpdate()->first();

            // Bỏ qua dữ liệu cũ hơn hoặc bằng bản đã lưu.
            if ($order && $order->platform_updated_at && !empty($d['platform_updated_at'])
                && $order->platform_updated_at->gte($d['platform_updated_at'])) {
                return $order;
            }

            $customer = $this->customers->upsertFromBuyer($shop, $d['buyer'] ?? null);
            $fields = [
                'customer_id' => $customer?->id,
                'status' => $d['status'],
                'platform_status' => $d['platform_status'] ?? null,
                'payment_status' => $d['payment_status'] ?? 'unpaid',
                'shipping_status' => $d['shipping_status'] ?? 'not_shipped',
                'subtotal' => $d['subtotal'] ?? 0,
                'discount_seller' => $d['discount_seller'] ?? 0,
                'discount_platform' => $d['discount_platform'] ?? 0,
                'shipping_fee_buyer' => $d['shipping_fee_buyer'] ?? 0,
                'shipping_fee_seller' => $d['shipping_fee_seller'] ?? 0,
                'total_amount' => $d['total_amount'] ?? 0,
                'refunded_amount' => $d['refunded_amount'] ?? 0,
                'ordered_at' => $d['ordered_at'],
                'paid_at' => $d['paid_at'] ?? null,
                'shipped_at' => $d['shipped_at'] ?? null,
                'completed_at' => $d['completed_at'] ?? null,
                'cancelled_at' => $d['cancelled_at'] ?? null,
                'platform_updated_at' => $d['platform_updated_at'] ?? null,
                'raw_payload' => $d['raw'] ?? null,
            ];

            $previous = $order?->status;
            if ($order) {
                $order->update($fields);
            } else {
                $order = Order::create($fields + ['shop_id' => $shop->id, 'platform_order_id' => $d['platform_order_id']]);
            }

            if ($previous !== $order->status) {
                OrderStatusHistory::create([
                    'order_id' => $order->id,
                    'from_status' => $previous,
                    'to_status' => $order->status,
                    'platform_status' => $order->platform_status,
                    'source' => $source,
                ]);
            }

            $this->syncItems($shop, $order, $d['items'] ?? []);
            $order->load('items');
            $this->stock->apply($order, $shop);   // giữ/xuất/nhả hàng theo trạng thái đơn
            if ($customer) {
                $this->customers->refreshStats($customer);
            }
            return $order->load('items');
        });
    }

    private function syncItems(Shop $shop, Order $order, array $items): void
    {
        foreach ($items as $i => $it) {
            $lineId = (string) ($it['platform_line_id'] ?? ('idx-' . $i));
            $variant = $this->resolveVariant($shop, $it);
            $row = $order->items()->firstOrNew(['platform_line_id' => $lineId]);
            $row->fill([
                'variant_id' => $variant?->id,
                'sku' => $it['sku'] ?? null,
                'name' => $it['name'],
                'quantity' => $it['quantity'],
                'unit_price' => $it['unit_price'],
                'discount_seller' => $it['discount_seller'] ?? 0,
                'discount_platform' => $it['discount_platform'] ?? 0,
            ]);
            // Giá vốn chốt tại thời điểm tạo dòng; không đổi khi giá vốn sản phẩm đổi về sau.
            // NULL nghĩa là chưa có giá vốn: báo cáo phải ghi "chưa đủ dữ liệu".
            if (!$row->exists || $row->cost_price_snapshot === null) {
                $row->cost_price_snapshot = $variant?->cost_price;
            }
            $row->save();
        }
    }

    /** Ghép dòng hàng với SKU nội bộ: theo mapping của sàn trước, rồi theo SKU trùng tên. */
    private function resolveVariant(Shop $shop, array $it): ?ProductVariant
    {
        $sku = $it['sku'] ?? null;
        if (!empty($it['platform_product_id'])) {
            $pp = PlatformProduct::where([
                'shop_id' => $shop->id,
                'platform_product_id' => $it['platform_product_id'],
                'platform_variant_id' => $it['platform_variant_id'] ?? '',
            ])->first();
            if ($pp?->variant_id) {
                return ProductVariant::find($pp->variant_id);
            }
        }
        return $sku ? ProductVariant::where('sku', $sku)->first() : null;
    }
}
