<?php

namespace App\Services\Integrations;

use App\Models\Shop;
use App\Models\ShopCredential;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Vòng đời kết nối một gian hàng. Quy tắc cốt lõi: trạng thái 'connected' CHỈ được đặt sau khi
 * (1) đổi mã lấy token thành công VÀ (2) gọi thử một API chỉ-đọc bằng token đó thành công.
 */
class ConnectionService
{
    private const STATE_TTL_MINUTES = 10;

    public function begin(Shop $shop, User $user): string
    {
        $connector = ConnectorFactory::forShop($shop);
        if (!$connector->isConfigured()) {
            throw new IntegrationException('Chưa cấu hình khóa ứng dụng của sàn trong file .env.');
        }
        $state = Str::random(40);
        Cache::put($this->key($state), ['shop_id' => $shop->id, 'user_id' => $user->id], now()->addMinutes(self::STATE_TTL_MINUTES));
        return $connector->authorizationUrl($state);
    }

    /** Xử lý redirect từ sàn. State dùng một lần, gắn với người dùng và gian hàng đã bấm "Kết nối". */
    public function complete(string $platformCode, ?string $state, array $params, User $user): Shop
    {
        $data = $state ? Cache::pull($this->key($state)) : null;
        if (!$data || (int) $data['user_id'] !== $user->id) {
            throw new IntegrationException('Phiên ủy quyền không hợp lệ hoặc đã hết hạn, hãy bấm Kết nối lại.');
        }
        $shop = Shop::with('platform')->findOrFail($data['shop_id']);
        if ($shop->platform->code !== $platformCode) {
            throw new IntegrationException('Sàn trả về không khớp với gian hàng đang kết nối.');
        }
        $connector = ConnectorFactory::forShop($shop);

        try {
            $set = $connector->completeAuthorization($shop, $params);
            $this->saveTokens($shop, $set, $set['platform_shop_id'], $set['meta'] ?? []);
            $connector->testConnection($shop->refresh(), $shop->credential);   // bước xác thực thực tế
        } catch (IntegrationException $e) {
            $this->fail($shop, $e->getMessage());
            throw $e;
        } catch (QueryException $e) {
            $this->fail($shop, 'Gian hàng của sàn này đã được kết nối ở một gian hàng khác.');
            throw new IntegrationException('Gian hàng của sàn này đã được kết nối ở một gian hàng khác.');
        }
        $shop->update(['status' => 'connected', 'connected_at' => now(), 'last_error' => null]);
        return $shop;
    }

    public function test(Shop $shop): array
    {
        $cred = $shop->credential ?? throw new IntegrationException('Gian hàng chưa có token, hãy kết nối trước.');
        try {
            $info = ConnectorFactory::forShop($shop)->testConnection($shop, $cred);
        } catch (IntegrationException $e) {
            $shop->update(['status' => $e->authFailure ? 'expired' : 'error', 'last_error' => $e->getMessage()]);
            throw $e;
        }
        $shop->update(['status' => 'connected', 'last_error' => null]);
        return $info;
    }

    /** Thu hồi kết nối ở phía hệ thống: xóa token. Bạn cũng nên gỡ ủy quyền trong Seller Center/Partner Center. */
    public function disconnect(Shop $shop): void
    {
        DB::transaction(function () use ($shop) {
            ShopCredential::where('shop_id', $shop->id)->delete();
            $shop->update(['status' => 'revoked', 'last_error' => null]);
        });
    }

    public function saveTokens(Shop $shop, array $set, ?string $platformShopId = null, array $meta = []): void
    {
        DB::transaction(function () use ($shop, $set, $platformShopId, $meta) {
            ShopCredential::updateOrCreate(['shop_id' => $shop->id], [
                'access_token' => $set['access_token'], 'refresh_token' => $set['refresh_token'],
                'access_expires_at' => $set['access_expires_at'], 'refresh_expires_at' => $set['refresh_expires_at'] ?? null,
                'last_refreshed_at' => now(),
            ]);
            $update = ['meta' => array_merge($shop->meta ?? [], array_filter($meta, fn ($v) => $v !== null))];
            if ($platformShopId) {
                $update['platform_shop_id'] = $platformShopId;
            }
            $shop->update($update);
        });
    }

    private function fail(Shop $shop, string $message): void
    {
        // Không để lại token của lần ủy quyền hỏng.
        ShopCredential::where('shop_id', $shop->id)->delete();
        $shop->update(['status' => 'error', 'last_error' => Str::limit($message, 300, '')]);
    }

    private function key(string $state): string
    {
        return 'oauth_state:' . hash('sha256', $state);
    }
}
