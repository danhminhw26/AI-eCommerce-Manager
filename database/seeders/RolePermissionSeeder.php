<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public const PERMISSIONS = [
        'products.view' => 'Xem sản phẩm', 'products.manage' => 'Quản lý sản phẩm',
        'orders.view' => 'Xem đơn hàng',
        'inventory.view' => 'Xem kho', 'inventory.manage' => 'Quản lý kho',
        'customers.view' => 'Xem khách hàng',
        'reports.view' => 'Xem báo cáo', 'finance.view' => 'Xem tài chính', 'finance.manage' => 'Quản lý chi phí',
        'integrations.manage' => 'Quản lý kết nối sàn',
        'ai.use' => 'Dùng trợ lý AI',
        'users.manage' => 'Quản lý người dùng',
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $name => $label) {
            Permission::updateOrCreate(['name' => $name], ['label' => $label]);
        }
        $all = array_keys(self::PERMISSIONS);
        $views = array_values(array_filter($all, fn ($p) => str_ends_with($p, '.view')));
        $roles = [
            'owner' => ['Chủ sở hữu', $all],
            'manager' => ['Quản lý', array_values(array_diff($all, ['users.manage', 'integrations.manage']))],
            'staff' => ['Nhân viên', ['products.view', 'orders.view', 'inventory.view', 'inventory.manage', 'customers.view']],
            'viewer' => ['Chỉ xem', $views],
        ];
        foreach ($roles as $name => [$label, $perms]) {
            $role = Role::updateOrCreate(['name' => $name], ['label' => $label]);
            $role->permissions()->sync(Permission::whereIn('name', $perms)->pluck('id'));
        }
    }
}
