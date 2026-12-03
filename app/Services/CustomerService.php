<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Shop;

class CustomerService
{
    /** Tìm hoặc tạo khách theo (shop, mã người mua trên sàn). Không ghi đè thông tin bằng giá trị rỗng. */
    public function upsertFromBuyer(Shop $shop, ?array $buyer): ?Customer
    {
        if (empty($buyer['id'])) {
            return null;   // sàn không cung cấp định danh người mua: không tạo khách ảo
        }
        $customer = Customer::firstOrCreate(
            ['shop_id' => $shop->id, 'platform_buyer_id' => (string) $buyer['id']],
            ['name' => $buyer['name'] ?? null],
        );
        $fill = array_filter([
            'name' => $buyer['name'] ?? null,
            'phone' => $buyer['phone'] ?? null,
            'email' => $buyer['email'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
        if ($fill) {
            $customer->update($fill);
        }
        return $customer;
    }

    /** Tính lại số đơn, tổng chi tiêu, phân loại từ các đơn chưa hủy/hoàn. */
    public function refreshStats(Customer $customer): void
    {
        $orders = $customer->orders()->whereNotIn('status', ['cancelled', 'returned']);
        $count = (clone $orders)->count();
        $loyal = (int) config('ecommerce.customer.loyal_orders', 5);
        $customer->update([
            'total_orders' => $count,
            'total_spent' => (int) (clone $orders)->sum('total_amount'),
            'first_order_at' => (clone $orders)->min('ordered_at'),
            'last_order_at' => (clone $orders)->max('ordered_at'),
            'segment' => $count >= $loyal ? 'loyal' : ($count >= 2 ? 'returning' : 'new'),
        ]);
    }
}
