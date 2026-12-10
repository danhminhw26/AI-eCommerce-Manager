<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Chạy mỗi lần khởi động bản cài đặt: nâng cấp database và nạp dữ liệu cấu hình (idempotent, không tạo người dùng). */
class BootstrapCommand extends Command
{
    protected $signature = 'app:bootstrap';
    protected $description = 'Chạy migration và nạp vai trò, quyền, nền tảng, kho mặc định (an toàn khi chạy lại)';

    public function handle(): int
    {
        $this->call('migrate', ['--force' => true]);
        foreach (['RolePermissionSeeder', 'PlatformSeeder', 'WarehouseSeeder'] as $seeder) {
            $this->call('db:seed', ['--class' => "Database\\Seeders\\$seeder", '--force' => true]);
        }
        return self::SUCCESS;
    }
}
