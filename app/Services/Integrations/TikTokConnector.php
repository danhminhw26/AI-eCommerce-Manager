<?php

namespace App\Services\Integrations;

use App\Models\Shop;
use App\Models\ShopCredential;
use App\Services\Integrations\Contracts\OrderFetcher;
use App\Services\Integrations\Contracts\PlatformConnector;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * TikTok Shop Partner / Open API (phiên bản 202309).
 * TRẠNG THÁI XÁC MINH: như ShopeeConnector, đối chiếu với SDK cộng đồng (tiktok-shop, TikTokShop.Api, tiktok-shop-api),
 * CHƯA đối chiếu trực tiếp tài liệu chính thức và CHƯA gọi thử với tài khoản thật.
 * Lưu ý: đây là Open API của gian hàng; KHÔNG bao gồm TikTok Marketing API (quảng cáo), vốn cấp quyền riêng.
 */
class TikTokConnector implements PlatformConnector
{
    public function __construct(private ApiHttp $http)
    {
    }

    public function code(): string
    {
        return 'tiktok_shop';
    }

    public function isConfigured(): bool
    {
        return filled(config('ecommerce.tiktok_shop.app_key')) && filled(config('ecommerce.tiktok_shop.app_secret'))
            && filled(config('ecommerce.tiktok_shop.service_id'));
    }

    /**
     * sign = hex(HMAC-SHA256(app_secret, app_secret + path + (key.value của query đã sắp xếp theo key, bỏ sign và access_token) + body + app_secret)).
     */
    public function sign(string $path, array $query, string $body = ''): string
    {
        unset($query['sign'], $query['access_token']);
        ksort($query);
        $s = '';
        foreach ($query as $k => $v) {
            $s .= $k . $v;
        }
        $secret = (string) config('ecommerce.tiktok_shop.app_secret');
        return hash_hmac('sha256', $secret . $path . $s . $body . $secret, $secret);
    }

    public function authorizationUrl(string $state): string
    {
        return config('ecommerce.tiktok_shop.authorize_url') . '?' . http_build_query([
            'service_id' => config('ecommerce.tiktok_shop.service_id'), 'state' => $state,
        ]);
    }

    public function completeAuthorization(Shop $shop, array $p): array
    {
        if (empty($p['code'])) {
            throw new IntegrationException('TikTok Shop không trả về mã ủy quyền (auth_code).');
        }
        $d = $this->tokenCall('/api/v2/token/get', ['auth_code' => $p['code'], 'grant_type' => 'authorized_code'], $shop);
        $tokens = $this->tokenSet($d);
        $cred = new ShopCredential(['access_token' => $tokens['access_token']]);
        $shops = $this->authorizedShops($shop, $cred);
        // Một ủy quyền có thể gồm nhiều gian hàng: chọn đúng gian hàng đã đăng ký, hoặc nếu chỉ có một thì dùng nó.
        $match = $shop->platform_shop_id ? collect($shops)->firstWhere('id', $shop->platform_shop_id) : (count($shops) === 1 ? $shops[0] : null);
        if (!$match) {
            throw new IntegrationException(count($shops) > 1 ? 'Tài khoản ủy quyền có nhiều gian hàng, hãy chọn gian hàng cần kết nối.' : 'Không tìm thấy gian hàng được ủy quyền.');
        }
        return $tokens + [
            'platform_shop_id' => (string) $match['id'],
            'meta' => ['shop_cipher' => $match['cipher'] ?? null, 'open_id' => $d['open_id'] ?? null,
                'seller_name' => $d['seller_name'] ?? null, 'region' => $match['region'] ?? ($d['seller_base_region'] ?? null)],
        ];
    }

    public function refresh(Shop $shop, ShopCredential $c): array
    {
        return $this->tokenSet($this->tokenCall('/api/v2/token/refresh', ['refresh_token' => $c->refresh_token, 'grant_type' => 'refresh_token'], $shop));
    }

    public function testConnection(Shop $shop, ShopCredential $c): array
    {
        $found = collect($this->authorizedShops($shop, $c))->firstWhere('id', $shop->platform_shop_id);
        if (!$found) {
            throw new IntegrationException('Gian hàng không còn nằm trong danh sách được ủy quyền.', true);
        }
        return ['shop_name' => $found['name'] ?? null, 'region' => $found['region'] ?? null];
    }

    /** Giả định (chưa kiểm chứng): header Authorization = hex(HMAC-SHA256(app_secret, app_key . body)). Sai/thiếu => từ chối. */
    public function verifyWebhook(string $rawBody, array $headers, string $url): bool
    {
        $given = $headers['authorization'] ?? '';
        $given = is_array($given) ? ($given[0] ?? '') : $given;
        $secret = (string) config('ecommerce.tiktok_shop.app_secret');
        return $secret !== '' && $given !== '' && hash_equals(hash_hmac('sha256', config('ecommerce.tiktok_shop.app_key') . $rawBody, $secret), $given);
    }

    public function webhookShopRef(array $payload): ?string
    {
        return isset($payload['shop_id']) ? (string) $payload['shop_id'] : null;
    }

    public function orderFetcher(): ?OrderFetcher
    {
        return null;   // chưa viết: cần xác minh trường dữ liệu của Get Order List / Get Order Detail
    }

    /** Token API nhận app_secret trong query: ApiHttp chỉ log đường dẫn nên không lộ. */
    private function tokenCall(string $path, array $params, Shop $shop): array
    {
        $r = $this->http->send($shop, 'GET', config('ecommerce.tiktok_shop.auth_host') . $path,
            ['app_key' => config('ecommerce.tiktok_shop.app_key'), 'app_secret' => config('ecommerce.tiktok_shop.app_secret')] + $params);
        $this->assertOk($r);
        $d = $r['body']['data'] ?? [];
        if (empty($d['access_token']) || empty($d['refresh_token'])) {
            throw new IntegrationException('TikTok Shop không trả về token hợp lệ.');
        }
        return $d;
    }

    private function tokenSet(array $d): array
    {
        return [
            'access_token' => $d['access_token'], 'refresh_token' => $d['refresh_token'],
            // *_expire_in là mốc thời gian epoch (giây), không phải số giây còn lại.
            'access_expires_at' => Carbon::createFromTimestamp((int) ($d['access_token_expire_in'] ?? time() + 3600)),
            'refresh_expires_at' => isset($d['refresh_token_expire_in']) ? Carbon::createFromTimestamp((int) $d['refresh_token_expire_in']) : null,
        ];
    }

    private function authorizedShops(Shop $shop, ShopCredential $c): array
    {
        $path = '/authorization/202309/shops';
        $q = ['app_key' => config('ecommerce.tiktok_shop.app_key'), 'timestamp' => time()];
        $q['sign'] = $this->sign($path, $q);
        $r = $this->http->send($shop, 'GET', config('ecommerce.tiktok_shop.api_host') . $path, $q,
            null, ['x-tts-access-token' => $c->access_token, 'content-type' => 'application/json']);
        $this->assertOk($r);
        return $r['body']['data']['shops'] ?? [];
    }

    private function assertOk(array $r): void
    {
        $code = $r['body']['code'] ?? 0;
        if ($r['status'] >= 400 || (int) $code !== 0) {
            $auth = in_array($r['status'], [401, 403], true) || in_array((int) $code, [105001, 105002, 105003, 105004, 105005, 36004004], true);
            throw new IntegrationException('TikTok Shop từ chối yêu cầu: ' . Str::limit((string) ($r['body']['message'] ?? 'HTTP ' . $r['status']), 150), $auth);
        }
    }
}
