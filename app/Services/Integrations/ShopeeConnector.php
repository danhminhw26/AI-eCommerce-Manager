<?php

namespace App\Services\Integrations;

use App\Models\Shop;
use App\Models\ShopCredential;
use App\Services\Integrations\Contracts\OrderFetcher;
use App\Services\Integrations\Contracts\PlatformConnector;
use Carbon\Carbon;

/**
 * Shopee Open Platform v2.
 * TRẠNG THÁI XÁC MINH: endpoint, công thức chữ ký, thời hạn token được đối chiếu với các SDK cộng đồng
 * (go-shopee, shopee-php, shoapi) và hướng dẫn tích hợp công khai, CHƯA đối chiếu trực tiếp với tài liệu
 * chính thức và CHƯA gọi thử với tài khoản thật. Hãy kiểm tra bằng sandbox trước khi dùng thật.
 */
class ShopeeConnector implements PlatformConnector
{
    public function __construct(private ApiHttp $http)
    {
    }

    public function code(): string
    {
        return 'shopee';
    }

    public function isConfigured(): bool
    {
        return filled(config('ecommerce.shopee.partner_id')) && filled(config('ecommerce.shopee.partner_key'))
            && filled(config('ecommerce.shopee.redirect_url'));
    }

    private function host(): string
    {
        return config('ecommerce.shopee.hosts.' . (config('ecommerce.shopee.sandbox') ? 'sandbox' : 'production'));
    }

    /** sign = hex(HMAC-SHA256(partner_key, partner_id + path + timestamp [+ access_token + shop_id])). */
    public function sign(string $path, int $timestamp, string $accessToken = '', string $shopId = ''): string
    {
        return hash_hmac('sha256', config('ecommerce.shopee.partner_id') . $path . $timestamp . $accessToken . $shopId, (string) config('ecommerce.shopee.partner_key'));
    }

    public function authorizationUrl(string $state): string
    {
        $path = '/api/v2/shop/auth_partner';
        $ts = time();
        $redirect = config('ecommerce.shopee.redirect_url');
        $redirect .= (str_contains($redirect, '?') ? '&' : '?') . 'state=' . urlencode($state);
        return $this->host() . $path . '?' . http_build_query([
            'partner_id' => config('ecommerce.shopee.partner_id'), 'timestamp' => $ts,
            'sign' => $this->sign($path, $ts), 'redirect' => $redirect,
        ]);
    }

    public function completeAuthorization(Shop $shop, array $p): array
    {
        if (empty($p['code']) || empty($p['shop_id'])) {
            throw new IntegrationException('Shopee không trả về mã ủy quyền hoặc shop_id.');
        }
        $b = $this->tokenCall('/api/v2/auth/token/get', ['code' => $p['code'], 'shop_id' => (int) $p['shop_id'], 'partner_id' => (int) config('ecommerce.shopee.partner_id')], $shop);
        return $this->tokenSet($b) + ['platform_shop_id' => (string) $p['shop_id'], 'meta' => []];
    }

    public function refresh(Shop $shop, ShopCredential $c): array
    {
        $b = $this->tokenCall('/api/v2/auth/access_token/get', ['refresh_token' => $c->refresh_token, 'shop_id' => (int) $shop->platform_shop_id, 'partner_id' => (int) config('ecommerce.shopee.partner_id')], $shop);
        return $this->tokenSet($b);   // Shopee cấp refresh_token mới sau mỗi lần làm mới: phải lưu lại
    }

    public function testConnection(Shop $shop, ShopCredential $c): array
    {
        $path = '/api/v2/shop/get_shop_info';
        $ts = time();
        $r = $this->http->send($shop, 'GET', $this->host() . $path, [
            'partner_id' => config('ecommerce.shopee.partner_id'), 'timestamp' => $ts, 'access_token' => $c->access_token,
            'shop_id' => $shop->platform_shop_id, 'sign' => $this->sign($path, $ts, $c->access_token, (string) $shop->platform_shop_id),
        ]);
        $this->assertOk($r);
        return ['shop_name' => $r['body']['shop_name'] ?? null, 'region' => $r['body']['region'] ?? null];
    }

    /** Giả định (chưa kiểm chứng): header Authorization = hex(HMAC-SHA256(partner_key, url . '|' . body)). Sai/thiếu => từ chối. */
    public function verifyWebhook(string $rawBody, array $headers, string $url): bool
    {
        $given = $headers['authorization'] ?? '';
        $given = is_array($given) ? ($given[0] ?? '') : $given;
        $key = (string) config('ecommerce.shopee.partner_key');
        return $key !== '' && $given !== '' && hash_equals(hash_hmac('sha256', $url . '|' . $rawBody, $key), $given);
    }

    public function webhookShopRef(array $payload): ?string
    {
        return isset($payload['shop_id']) ? (string) $payload['shop_id'] : null;
    }

    public function orderFetcher(): ?OrderFetcher
    {
        return null;   // chưa viết: cần xác minh trường dữ liệu của get_order_list/get_order_detail
    }

    private function tokenCall(string $path, array $json, Shop $shop): array
    {
        $ts = time();
        $r = $this->http->send($shop, 'POST', $this->host() . $path, [
            'partner_id' => config('ecommerce.shopee.partner_id'), 'timestamp' => $ts, 'sign' => $this->sign($path, $ts),
        ], json_encode($json));
        $this->assertOk($r);
        if (empty($r['body']['access_token']) || empty($r['body']['refresh_token'])) {
            throw new IntegrationException('Shopee không trả về token hợp lệ.');
        }
        return $r['body'];
    }

    private function tokenSet(array $b): array
    {
        return [
            'access_token' => $b['access_token'], 'refresh_token' => $b['refresh_token'],
            'access_expires_at' => now()->addSeconds((int) ($b['expire_in'] ?? 14400)),
            'refresh_expires_at' => now()->addDays(30),   // refresh_token hiệu lực 30 ngày theo các nguồn đã đối chiếu
        ];
    }

    private function assertOk(array $r): void
    {
        $err = $r['body']['error'] ?? '';
        if ($r['status'] >= 400 || ($err !== '' && $err !== null)) {
            $auth = $r['status'] === 401 || $r['status'] === 403 || str_contains((string) $err, 'token') || str_contains((string) $err, 'auth');
            throw new IntegrationException('Shopee từ chối yêu cầu: ' . \Illuminate\Support\Str::limit((string) ($r['body']['message'] ?? $err ?: 'HTTP ' . $r['status']), 150), $auth);
        }
    }
}
