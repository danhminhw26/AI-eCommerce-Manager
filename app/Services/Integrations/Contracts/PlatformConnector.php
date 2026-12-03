<?php

namespace App\Services\Integrations\Contracts;

use App\Models\Shop;
use App\Models\ShopCredential;

interface PlatformConnector
{
    public function code(): string;

    /** Đã có đủ khóa ứng dụng trong .env chưa. */
    public function isConfigured(): bool;

    public function authorizationUrl(string $state): string;

    /**
     * Đổi mã ủy quyền lấy token.
     * @return array{access_token:string,refresh_token:string,access_expires_at:\Carbon\Carbon,refresh_expires_at:?\Carbon\Carbon,platform_shop_id:string,meta:array}
     */
    public function completeAuthorization(Shop $shop, array $callbackParams): array;

    /** @return array{access_token:string,refresh_token:string,access_expires_at:\Carbon\Carbon,refresh_expires_at:?\Carbon\Carbon} */
    public function refresh(Shop $shop, ShopCredential $credential): array;

    /** Gọi một API chỉ-đọc để chứng minh token dùng được. Ném IntegrationException nếu thất bại. */
    public function testConnection(Shop $shop, ShopCredential $credential): array;

    public function verifyWebhook(string $rawBody, array $headers, string $url): bool;

    public function webhookShopRef(array $payload): ?string;

    /** null = chưa hỗ trợ đồng bộ đơn hàng cho sàn này. */
    public function orderFetcher(): ?OrderFetcher;
}
