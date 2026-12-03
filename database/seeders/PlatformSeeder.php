<?php

namespace Database\Seeders;

use App\Models\Platform;
use App\Models\Shop;
use Illuminate\Database\Seeder;

class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        $shopee = Platform::updateOrCreate(['code' => 'shopee'], ['name' => 'Shopee Việt Nam']);
        $tiktok = Platform::updateOrCreate(['code' => 'tiktok_shop'], ['name' => 'TikTok Shop Việt Nam']);
        // Gian hàng ở trạng thái 'pending' (CHƯA KẾT NỐI) cho đến khi OAuth thành công.
        Shop::firstOrCreate(['platform_id' => $shopee->id, 'name' => 'Gian hàng Shopee'], ['status' => 'pending']);
        Shop::firstOrCreate(['platform_id' => $tiktok->id, 'name' => 'Gian hàng TikTok Shop'], ['status' => 'pending']);
    }
}
