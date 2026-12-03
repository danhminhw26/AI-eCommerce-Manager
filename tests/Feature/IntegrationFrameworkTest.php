<?php

namespace Tests\Feature;

use App\Models\ApiLog;
use App\Models\Order;
use App\Models\Platform;
use App\Models\Role;
use App\Models\Shop;
use App\Models\ShopCredential;
use App\Models\ShopSyncState;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Integrations\ApiHttp;
use App\Services\Integrations\ConnectionService;
use App\Services\Integrations\Contracts\OrderFetcher;
use App\Services\Integrations\IntegrationException;
use App\Services\Integrations\ShopeeConnector;
use App\Services\Integrations\SyncService;
use App\Services\Integrations\TikTokConnector;
use App\Services\Integrations\TokenRefreshService;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IntegrationFrameworkTest extends TestCase
{
    use RefreshDatabase;

    private Platform $shopee;
    private Platform $tiktok;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ecommerce.shopee.partner_id' => '123', 'ecommerce.shopee.partner_key' => 'key',
            'ecommerce.shopee.redirect_url' => 'https://app.test/integrations/callback/shopee', 'ecommerce.shopee.sandbox' => true,
            'ecommerce.tiktok_shop.app_key' => 'ak', 'ecommerce.tiktok_shop.app_secret' => 'sec', 'ecommerce.tiktok_shop.service_id' => 'svc',
            'ecommerce.sync.retry_sleep_ms' => 0,
        ]);
        $this->shopee = Platform::create(['code' => 'shopee', 'name' => 'Shopee']);
        $this->tiktok = Platform::create(['code' => 'tiktok_shop', 'name' => 'TikTok Shop']);
        $this->seed(RolePermissionSeeder::class);
        $this->user = $this->userWithRole('owner');
    }

    private function userWithRole(string $role): User
    {
        $u = User::create(['name' => $role, 'email' => "$role@example.test", 'password' => 'secret-pass-123']);
        $u->roles()->attach(Role::where('name', $role)->value('id'));
        return $u;
    }

    private function shop(Platform $p, string $status = 'pending', ?string $ref = null): Shop
    {
        return Shop::create(['platform_id' => $p->id, 'name' => 'Shop ' . $p->code, 'status' => $status, 'platform_shop_id' => $ref]);
    }

    private function connectedShopee(string $ref = '555', string $refreshToken = 'RT1', $accessExpires = null): Shop
    {
        $s = $this->shop($this->shopee, 'connected', $ref);
        ShopCredential::create(['shop_id' => $s->id, 'access_token' => 'AT1', 'refresh_token' => $refreshToken,
            'access_expires_at' => $accessExpires ?? now()->addHours(4), 'refresh_expires_at' => now()->addDays(20)]);
        return $s->load('platform');
    }

    private function stateFromUrl(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        parse_str((string) parse_url($q['redirect'], PHP_URL_QUERY), $r);
        return $r['state'];
    }

    // ---- chữ ký ----
    public function test_shopee_signature_formula(): void
    {
        $got = app(ShopeeConnector::class)->sign('/api/v2/shop/get_shop_info', 1700000000, 'tok', '456');
        $this->assertSame(hash_hmac('sha256', '123/api/v2/shop/get_shop_info1700000000tok456', 'key'), $got);
    }

    public function test_tiktok_signature_sorts_params_and_excludes_sign_and_token(): void
    {
        $got = app(TikTokConnector::class)->sign('/p', ['b' => '2', 'a' => '1', 'sign' => 'x', 'access_token' => 't'], '{"z":1}');
        $this->assertSame(hash_hmac('sha256', 'sec/pa1b2{"z":1}sec', 'sec'), $got);
    }

    // ---- kết nối ----
    public function test_begin_requires_app_configuration(): void
    {
        config(['ecommerce.shopee.partner_key' => null]);
        $this->expectException(IntegrationException::class);
        app(ConnectionService::class)->begin($this->shop($this->shopee)->load('platform'), $this->user);
    }

    public function test_shopee_connection_flow_marks_connected_only_after_verification(): void
    {
        Http::fake([
            '*/api/v2/auth/token/get*' => Http::response(['access_token' => 'AT1', 'refresh_token' => 'RT1', 'expire_in' => 14400, 'error' => '']),
            '*/api/v2/shop/get_shop_info*' => Http::response(['error' => '', 'shop_name' => 'Shop X', 'region' => 'VN']),
        ]);
        $shop = $this->shop($this->shopee)->load('platform');
        $svc = app(ConnectionService::class);
        $url = $svc->begin($shop, $this->user);
        $this->assertStringContainsString('auth_partner', $url);
        $this->assertSame('pending', $shop->fresh()->status);

        $done = $svc->complete('shopee', $this->stateFromUrl($url), ['code' => 'c', 'shop_id' => '555'], $this->user);
        $this->assertSame('connected', $done->status);
        $this->assertSame('555', $done->platform_shop_id);
        $this->assertSame('AT1', $done->credential->access_token);
        $this->assertNotSame('AT1', \DB::table('shop_credentials')->value('access_token'));   // mã hóa khi lưu
    }

    public function test_oauth_state_is_single_use_and_bound_to_user(): void
    {
        Http::fake(['*' => Http::response(['access_token' => 'A', 'refresh_token' => 'R', 'error' => ''])]);
        $svc = app(ConnectionService::class);
        $state = $this->stateFromUrl($svc->begin($this->shop($this->shopee)->load('platform'), $this->user));
        try {
            $svc->complete('shopee', $state, ['code' => 'c', 'shop_id' => '1'], $this->userWithRole('manager'));
            $this->fail('Phải từ chối người dùng khác.');
        } catch (IntegrationException) {
        }
        $this->expectException(IntegrationException::class);   // state đã bị dùng/xóa
        $svc->complete('shopee', $state, ['code' => 'c', 'shop_id' => '1'], $this->user);
    }

    public function test_failed_verification_leaves_shop_not_connected_and_drops_tokens(): void
    {
        Http::fake([
            '*/api/v2/auth/token/get*' => Http::response(['access_token' => 'AT1', 'refresh_token' => 'RT1', 'expire_in' => 14400, 'error' => '']),
            '*/api/v2/shop/get_shop_info*' => Http::response(['error' => 'error_auth', 'message' => 'invalid access token']),
        ]);
        $shop = $this->shop($this->shopee)->load('platform');
        $svc = app(ConnectionService::class);
        $state = $this->stateFromUrl($svc->begin($shop, $this->user));
        try {
            $svc->complete('shopee', $state, ['code' => 'c', 'shop_id' => '555'], $this->user);
            $this->fail('Phải ném lỗi.');
        } catch (IntegrationException) {
        }
        $this->assertSame('error', $shop->fresh()->status);
        $this->assertSame(0, ShopCredential::count());
    }

    public function test_tiktok_connection_flow_and_logs_never_contain_secrets(): void
    {
        Http::fake([
            'auth.tiktok-shops.com/api/v2/token/get*' => Http::response(['code' => 0, 'data' => [
                'access_token' => 'T1', 'refresh_token' => 'R1', 'access_token_expire_in' => time() + 3600,
                'refresh_token_expire_in' => time() + 86400 * 30, 'open_id' => 'o', 'seller_name' => 'S', 'seller_base_region' => 'VN']]),
            'open-api.tiktokglobalshop.com/authorization/202309/shops*' => Http::response(['code' => 0, 'data' => ['shops' => [
                ['id' => '777', 'cipher' => 'CIPH', 'name' => 'N', 'region' => 'VN']]]]),
        ]);
        $shop = $this->shop($this->tiktok)->load('platform');
        $svc = app(ConnectionService::class);
        $url = $svc->begin($shop, $this->user);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $done = $svc->complete('tiktok_shop', $q['state'], ['code' => 'authcode'], $this->user);
        $this->assertSame('connected', $done->status);
        $this->assertSame('777', $done->platform_shop_id);
        $this->assertSame('CIPH', $done->meta['shop_cipher']);
        foreach (ApiLog::pluck('endpoint') as $e) {
            $this->assertStringStartsWith('/', $e);
            $this->assertStringNotContainsString('=', $e);   // không có query string (nơi chứa app_secret)
        }
    }

    public function test_disconnect_revokes_and_removes_tokens(): void
    {
        $shop = $this->connectedShopee();
        app(ConnectionService::class)->disconnect($shop);
        $this->assertSame('revoked', $shop->fresh()->status);
        $this->assertSame(0, ShopCredential::count());
    }

    // ---- làm mới token ----
    public function test_refresh_rotates_refresh_token(): void
    {
        Http::fake(['*/api/v2/auth/access_token/get*' => Http::response(['access_token' => 'AT2', 'refresh_token' => 'RT2', 'expire_in' => 14400, 'error' => ''])]);
        $shop = $this->connectedShopee();
        $this->assertTrue(app(TokenRefreshService::class)->refreshShop($shop));
        $c = $shop->fresh()->credential;
        $this->assertSame(['AT2', 'RT2'], [$c->access_token, $c->refresh_token]);
    }

    public function test_refresh_auth_failure_marks_shop_expired(): void
    {
        Http::fake(['*/api/v2/auth/access_token/get*' => Http::response(['error' => 'error_auth', 'message' => 'refresh token invalid'])]);
        $shop = $this->connectedShopee();
        $this->assertFalse(app(TokenRefreshService::class)->refreshShop($shop));
        $this->assertSame('expired', $shop->fresh()->status);
    }

    public function test_refresh_due_only_touches_expiring_tokens(): void
    {
        Http::fake(['*/api/v2/auth/access_token/get*' => Http::response(['access_token' => 'AT2', 'refresh_token' => 'RT2', 'expire_in' => 14400, 'error' => ''])]);
        $soon = $this->connectedShopee('1', accessExpires: now()->addMinutes(10));
        $later = $this->connectedShopee('2', accessExpires: now()->addHours(5));
        $res = app(TokenRefreshService::class)->refreshDue();
        $this->assertSame([$soon->id => 'ok'], $res);
        $this->assertSame('AT1', $later->fresh()->credential->access_token);
    }

    public function test_http_client_retries_on_server_error(): void
    {
        Http::fakeSequence()->push([], 500)->push(['ok' => true], 200);
        $r = app(ApiHttp::class)->send(null, 'GET', 'https://x.test/a?secret=1');
        $this->assertSame(200, $r['status']);
        $this->assertSame(2, ApiLog::count());
        $this->assertSame('/a', ApiLog::first()->endpoint);
    }

    // ---- đồng bộ ----
    private function fakeFetcher(array $payloads): void
    {
        $fetcher = new class($payloads) implements OrderFetcher {
            public function __construct(private array $payloads)
            {
            }

            public function fetch(Shop $shop, Carbon $from, Carbon $to): iterable
            {
                foreach ($this->payloads as $p) {
                    $at = Carbon::parse($p['ordered_at'] ?? now()->subDays(2));
                    if ($at >= $from && $at < $to) {
                        yield $p;
                    }
                }
            }
        };
        $this->app->bind(ShopeeConnector::class, fn () => new class(app(ApiHttp::class), $fetcher) extends ShopeeConnector {
            public function __construct(ApiHttp $http, private OrderFetcher $f)
            {
                parent::__construct($http);
            }

            public function orderFetcher(): ?OrderFetcher
            {
                return $this->f;
            }
        });
    }

    private function orderPayload(string $id, array $over = []): array
    {
        return array_merge(['platform_order_id' => $id, 'status' => 'pending', 'ordered_at' => now()->subDays(2)->toDateTimeString(),
            'platform_updated_at' => now()->subDays(2)->toDateTimeString(), 'subtotal' => 100000, 'total_amount' => 100000,
            'items' => [['platform_line_id' => 'L1', 'sku' => 'S', 'name' => 'Áo', 'quantity' => 1, 'unit_price' => 100000]]], $over);
    }

    public function test_sync_is_idempotent_and_records_progress(): void
    {
        $this->fakeFetcher([$this->orderPayload('O1'), $this->orderPayload('O2')]);
        $shop = $this->connectedShopee();
        $sync = app(SyncService::class);
        $log = $sync->run($shop);
        $this->assertSame(['success', 2, 2], [$log->status, $log->records_fetched, $log->records_upserted]);
        $this->assertNotNull(ShopSyncState::where('shop_id', $shop->id)->value('last_synced_at'));
        $sync->run($shop);
        $this->assertSame(2, Order::count());
    }

    public function test_failed_window_blocks_cursor_and_does_not_lose_valid_orders(): void
    {
        $bad = ['platform_order_id' => 'BAD', 'ordered_at' => now()->subDays(2)->toDateTimeString()];   // thiếu trường bắt buộc
        $this->fakeFetcher([$this->orderPayload('OK'), $bad]);
        $shop = $this->connectedShopee();
        $log = app(SyncService::class)->run($shop);
        $this->assertSame('partial', $log->status);
        $this->assertSame(1, Order::count());
        $state = ShopSyncState::where('shop_id', $shop->id)->first();
        $this->assertTrue($state->last_synced_at === null || $state->last_synced_at->lt($log->cursor_to->copy()->subDays(1)));
    }

    public function test_sync_refuses_unconnected_or_unsupported(): void
    {
        $this->expectException(IntegrationException::class);
        app(SyncService::class)->run($this->shop($this->shopee)->load('platform'));
    }

    public function test_sync_unsupported_platform_is_reported_not_faked(): void
    {
        $tt = $this->shop($this->tiktok, 'connected', '9')->load('platform');
        $this->assertFalse(app(SyncService::class)->supports($tt, 'orders'));
        $this->expectException(IntegrationException::class);
        app(SyncService::class)->run($tt);
    }

    // ---- webhook ----
    private function postWebhook(string $body, string $signature)
    {
        return $this->call('POST', '/webhooks/shopee', [], [], [], ['HTTP_AUTHORIZATION' => $signature, 'CONTENT_TYPE' => 'application/json'], $body);
    }

    public function test_webhook_with_valid_signature_is_accepted_and_deduplicated(): void
    {
        $this->connectedShopee('555');
        $body = '{"shop_id":555,"code":3}';
        $sig = hash_hmac('sha256', 'http://localhost/webhooks/shopee|' . $body, 'key');
        $this->postWebhook($body, $sig)->assertOk();
        $this->postWebhook($body, $sig)->assertOk();
        $this->assertSame(1, WebhookEvent::count());
        $this->assertTrue((bool) WebhookEvent::first()->signature_valid);
    }

    public function test_webhook_with_bad_signature_is_rejected_and_not_trusted(): void
    {
        $this->postWebhook('{"shop_id":555}', 'sai-chu-ky')->assertStatus(401);
        $e = WebhookEvent::first();
        $this->assertSame('ignored', $e->status);
        $this->assertSame([], $e->payload);   // không lưu nội dung chưa xác thực
    }

    // ---- API và phân quyền ----
    public function test_only_integrations_managers_can_use_api_and_tokens_never_leak(): void
    {
        $shop = $this->connectedShopee();
        $this->actingAs($this->userWithRole('staff'))->postJson("/api/v1/integrations/{$shop->id}/connect")->assertForbidden();
        $this->actingAs($this->userWithRole('manager'))->getJson('/api/v1/integrations')->assertForbidden();
        $res = $this->actingAs($this->user)->getJson('/api/v1/integrations')->assertOk();
        $this->assertStringNotContainsString('AT1', $res->getContent());
        $this->assertStringNotContainsString('RT1', $res->getContent());
        $res->assertJsonPath('0.status', 'connected');
        $res->assertJsonPath('0.orders_sync_supported', false);
    }

    public function test_connect_without_app_keys_returns_clear_error(): void
    {
        config(['ecommerce.shopee.partner_id' => null]);
        $shop = $this->shop($this->shopee);
        $this->actingAs($this->user)->postJson("/api/v1/integrations/{$shop->id}/connect")->assertStatus(422);
        $this->assertSame('pending', $shop->fresh()->status);
    }
}
