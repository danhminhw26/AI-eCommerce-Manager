<?php

namespace App\Services\Integrations;

use App\Models\Shop;
use App\Services\Integrations\Contracts\PlatformConnector;
use InvalidArgumentException;

/** Thêm sàn mới: viết một PlatformConnector và đăng ký vào bảng dưới đây. */
class ConnectorFactory
{
    private const MAP = ['shopee' => ShopeeConnector::class, 'tiktok_shop' => TikTokConnector::class];

    public static function code(string $code): PlatformConnector
    {
        $class = self::MAP[$code] ?? throw new InvalidArgumentException("Sàn không được hỗ trợ: $code");
        return app($class);
    }

    public static function forShop(Shop $shop): PlatformConnector
    {
        return self::code($shop->platform->code);
    }
}
