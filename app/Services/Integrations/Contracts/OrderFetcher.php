<?php

namespace App\Services\Integrations\Contracts;

use App\Models\Shop;
use Carbon\Carbon;

interface OrderFetcher
{
    /**
     * Lấy đơn hàng đã tạo hoặc cập nhật trong [from, to], tự xử lý phân trang.
     * Mỗi phần tử là mảng đã chuẩn hóa theo định dạng của OrderSyncService::upsert().
     *
     * @return iterable<array>
     */
    public function fetch(Shop $shop, Carbon $from, Carbon $to): iterable;
}
