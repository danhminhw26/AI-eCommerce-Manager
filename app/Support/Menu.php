<?php

namespace App\Support;

use App\Models\User;

/** Danh mục trang và quyền cần có. Dùng chung cho menu, route và trang chủ. */
class Menu
{
    public const ITEMS = [
        'dashboard' => ['label' => 'Tổng quan', 'path' => 'dashboard', 'perms' => ['reports.view'], 'range' => true],
        'orders' => ['label' => 'Đơn hàng', 'path' => 'orders', 'perms' => ['orders.view'], 'range' => true],
        'products' => ['label' => 'Sản phẩm', 'path' => 'products', 'perms' => ['products.view', 'products.manage'], 'range' => true],
        'inventory' => ['label' => 'Kho hàng', 'path' => 'inventory', 'perms' => ['inventory.view', 'inventory.manage'], 'range' => false],
        'customers' => ['label' => 'Khách hàng', 'path' => 'customers', 'perms' => ['customers.view'], 'range' => true],
        'ads' => ['label' => 'Quảng cáo', 'path' => 'ads', 'perms' => ['reports.view'], 'range' => true],
        'finance' => ['label' => 'Tài chính', 'path' => 'finance', 'perms' => ['finance.view'], 'range' => true],
        'daily' => ['label' => 'Báo cáo ngày', 'path' => 'daily', 'perms' => ['reports.view'], 'range' => true],
        'alerts' => ['label' => 'Cảnh báo', 'path' => 'alerts', 'perms' => ['reports.view'], 'range' => false],
        'users' => ['label' => 'Người dùng', 'path' => 'users', 'perms' => ['users.manage'], 'range' => false],
        'integrations' => ['label' => 'Kết nối sàn', 'path' => 'integrations', 'perms' => ['integrations.manage'], 'range' => false],
    ];

    /** @return array<string,array> các trang người dùng được phép xem */
    public static function for(User $user): array
    {
        return array_filter(self::ITEMS, function ($i) use ($user) {
            foreach ($i['perms'] as $p) {
                if ($user->hasPermission($p)) {
                    return true;
                }
            }
            return false;
        });
    }
}
