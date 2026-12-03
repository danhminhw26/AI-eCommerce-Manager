<?php

namespace App\Services\Integrations;

use App\Models\Shop;
use App\Models\ShopCredential;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TokenRefreshService
{
    public function __construct(private ConnectionService $connections)
    {
    }

    /** Làm mới token của mọi gian hàng đang kết nối mà access token sắp hết hạn. @return array<int,string> shop_id => kết quả */
    public function refreshDue(): array
    {
        $deadline = now()->addMinutes((int) config('ecommerce.sync.refresh_before_minutes', 60));
        $out = [];
        $shops = Shop::with('platform', 'credential')->where('status', 'connected')
            ->whereHas('credential', fn ($q) => $q->where('access_expires_at', '<=', $deadline))->get();
        foreach ($shops as $shop) {
            $out[$shop->id] = $this->refreshShop($shop) ? 'ok' : 'failed';
        }
        return $out;
    }

    public function refreshShop(Shop $shop): bool
    {
        try {
            DB::transaction(function () use ($shop) {
                // Khóa dòng để hai tiến trình không cùng làm mới (refresh token xoay vòng, dùng lại bản cũ sẽ hỏng).
                $cred = ShopCredential::where('shop_id', $shop->id)->lockForUpdate()->firstOrFail();
                if ($cred->refresh_expires_at && $cred->refresh_expires_at->isPast()) {
                    throw new IntegrationException('Refresh token đã hết hạn, cần ủy quyền lại.', true);
                }
                $set = ConnectorFactory::forShop($shop)->refresh($shop, $cred);
                $this->connections->saveTokens($shop, $set + ['refresh_expires_at' => null]);
            });
            return true;
        } catch (IntegrationException $e) {
            // Lỗi xác thực => cần người dùng ủy quyền lại; lỗi mạng/tạm thời => giữ nguyên, lần chạy sau thử lại.
            $shop->update($e->authFailure
                ? ['status' => 'expired', 'last_error' => Str::limit($e->getMessage(), 300, '')]
                : ['last_error' => Str::limit($e->getMessage(), 300, '')]);
            return false;
        }
    }
}
