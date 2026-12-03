<?php

namespace App\Http\Controllers;

use App\Jobs\RunSyncJob;
use App\Models\Shop;
use App\Services\Integrations\ConnectionService;
use App\Services\Integrations\ConnectorFactory;
use App\Services\Integrations\IntegrationException;
use App\Services\Integrations\SyncService;
use Illuminate\Http\Request;

class IntegrationController extends Controller
{
    public function __construct(private ConnectionService $connections, private SyncService $sync)
    {
    }

    /** Trạng thái từng gian hàng. Tuyệt đối không trả token hay khóa ứng dụng. */
    public function index()
    {
        return Shop::with(['platform:id,code,name', 'credential:id,shop_id,access_expires_at,refresh_expires_at,last_refreshed_at', 'syncStates'])
            ->orderBy('id')->get()->map(function (Shop $s) {
                $c = ConnectorFactory::forShop($s);
                $cred = $s->credential;
                return [
                    'id' => $s->id, 'name' => $s->name, 'platform' => $s->platform->code, 'platform_name' => $s->platform->name,
                    'status' => $s->status,                           // chỉ 'connected' sau khi xác thực thành công
                    'platform_shop_id' => $s->platform_shop_id, 'connected_at' => $s->connected_at, 'last_error' => $s->last_error,
                    'app_configured' => $c->isConfigured(),           // đã có khóa trong .env hay chưa (không lộ giá trị)
                    'orders_sync_supported' => $c->orderFetcher() !== null,
                    'access_expires_at' => $cred?->access_expires_at, 'refresh_expires_at' => $cred?->refresh_expires_at,
                    'refresh_expires_soon' => (bool) ($cred?->refresh_expires_at && $cred->refresh_expires_at->lt(now()->addDays(3))),
                    'inventory_tracking_from' => $s->inventory_tracking_from,
                    'last_synced' => $s->syncStates->pluck('last_synced_at', 'resource'),
                ];
            });
    }

    public function connect(Request $r, Shop $shop)
    {
        return $this->guard(fn () => ['authorization_url' => $this->connections->begin($shop->load('platform'), $r->user())]);
    }

    /** Sàn chuyển hướng trình duyệt về đây (cần đang đăng nhập và có quyền integrations.manage). */
    public function callback(Request $r, string $platform)
    {
        try {
            $this->connections->complete($platform, $r->query('state'), $r->query(), $r->user());
        } catch (IntegrationException $e) {
            return redirect('/integrations')->with('integration_error', $e->getMessage());
        }
        return redirect('/integrations')->with('integration_status', 'connected');
    }

    public function test(Shop $shop)
    {
        return $this->guard(fn () => $this->connections->test($shop->load('platform')));
    }

    public function disconnect(Shop $shop)
    {
        $this->connections->disconnect($shop);
        return ['status' => $shop->status];
    }

    public function syncNow(Request $r, Shop $shop)
    {
        $d = $r->validate(['resource' => ['required', 'in:orders'], 'mode' => ['nullable', 'in:incremental,full']]);
        $shop->load('platform');
        if ($shop->status !== 'connected') {
            return response()->json(['message' => 'Gian hàng chưa kết nối thành công.'], 422);
        }
        if (!$this->sync->supports($shop, $d['resource'])) {
            return response()->json(['message' => 'Chưa hỗ trợ đồng bộ dữ liệu này cho sàn ' . $shop->platform->name . '.'], 422);
        }
        RunSyncJob::dispatch($shop->id, $d['resource'], $d['mode'] ?? 'incremental');
        return response()->json(['message' => 'Đã xếp hàng đồng bộ.'], 202);
    }

    public function syncLogs(Shop $shop)
    {
        return $shop->syncLogs()->latest('id')->paginate(20);
    }

    /** Bật theo dõi tồn kho theo đơn từ một mốc thời gian (mặc định: bây giờ). Hãy kiểm kê tồn trước khi bật. */
    public function inventoryTracking(Request $r, Shop $shop)
    {
        $d = $r->validate(['from' => ['nullable', 'date'], 'enabled' => ['required', 'boolean']]);
        $shop->update(['inventory_tracking_from' => $d['enabled'] ? ($d['from'] ?? now()) : null]);
        return ['inventory_tracking_from' => $shop->inventory_tracking_from];
    }

    private function guard(callable $fn)
    {
        try {
            return $fn();
        } catch (IntegrationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
