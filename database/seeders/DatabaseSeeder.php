<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

// Chỉ seed dữ liệu cấu hình hệ thống. KHÔNG tạo đơn hàng, doanh thu hay sản phẩm giả.
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RolePermissionSeeder::class, PlatformSeeder::class, WarehouseSeeder::class, AdminUserSeeder::class]);
    }
}
