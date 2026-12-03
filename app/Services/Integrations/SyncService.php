<?php

namespace App\Services\Integrations;

use App\Models\Shop;
use App\Models\ShopSyncState;
use App\Models\SyncLog;
use App\Services\OrderSyncService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Đồng bộ đơn hàng: chia khoảng thời gian thành các cửa sổ nhỏ, upsert idempotent từng đơn,
 * chỉ đẩy mốc last_synced_at khi cả cửa sổ không có lỗi (cửa sổ lỗi sẽ được lấy lại ở lần sau).
 */
class SyncService
{
    public function __construct(private OrderSyncService $orders)
    {
    }

    public function supports(Shop $shop, string $resource): bool
    {
        return $resource === 'orders' && ConnectorFactory::forShop($shop)->orderFetcher() !== null;
    }

    public function run(Shop $shop, string $resource = 'orders', string $mode = 'incremental'): SyncLog
    {
        if ($shop->status !== 'connected') {
            throw new IntegrationException('Gian hàng chưa kết nối thành công, không thể đồng bộ.');
        }
        if (!$this->supports($shop, $resource)) {
            throw new IntegrationException('Chưa hỗ trợ đồng bộ dữ liệu này cho sàn ' . $shop->platform->name . '.');
        }
        $lock = Cache::lock("sync:{$shop->id}:{$resource}", 3600);
        if (!$lock->get()) {
            throw new IntegrationException('Đang có một tiến trình đồng bộ khác chạy cho gian hàng này.');
        }
        try {
            return $this->execute($shop, $resource, $mode);
        } finally {
            $lock->release();
        }
    }

    private function execute(Shop $shop, string $resource, string $mode): SyncLog
    {
        $fetcher = ConnectorFactory::forShop($shop)->orderFetcher();
        $state = ShopSyncState::firstOrCreate(['shop_id' => $shop->id, 'resource' => $resource]);
        $initial = now()->subDays((int) config('ecommerce.sync.initial_days', 30));
        $from = ($mode === 'full' || !$state->last_synced_at)
            ? $initial : $state->last_synced_at->copy()->subMinutes((int) config('ecommerce.sync.overlap_minutes', 10));
        $to = now();

        $log = SyncLog::create(['shop_id' => $shop->id, 'resource' => $resource, 'mode' => $mode, 'status' => 'running',
            'started_at' => now(), 'cursor_from' => $from, 'cursor_to' => $to]);
        $fetched = $upserted = $errors = 0;
        $firstError = null;
        $cursorBlocked = false;   // sau cửa sổ lỗi, không đẩy mốc nữa để cửa sổ đó được lấy lại

        try {
            $step = max(1, (int) config('ecommerce.sync.window_days', 7));
            for ($start = $from->copy(); $start < $to; $start = $start->copy()->addDays($step)) {
                $end = $start->copy()->addDays($step)->min($to);
                $windowErrors = 0;
                foreach ($fetcher->fetch($shop, $start, $end) as $payload) {
                    $fetched++;
                    try {
                        $this->orders->upsert($shop, $payload, 'sync');
                        $upserted++;
                    } catch (Throwable $e) {
                        $errors++;
                        $windowErrors++;
                        $firstError ??= Str::limit(class_basename($e) . ': ' . $e->getMessage(), 250, '');
                    }
                }
                $cursorBlocked = $cursorBlocked || $windowErrors > 0;
                if (!$cursorBlocked) {
                    $state->update(['last_synced_at' => $end]);
                }
            }
            $status = $errors === 0 ? 'success' : ($upserted > 0 ? 'partial' : 'failed');
        } catch (IntegrationException $e) {
            $status = 'failed';
            $firstError = $e->getMessage();
            if ($e->authFailure) {
                $shop->update(['status' => 'expired', 'last_error' => Str::limit($e->getMessage(), 300, '')]);
            }
        }
        catch (Throwable $e) {
            $status = 'failed';
            $firstError = Str::limit(class_basename($e) . ': ' . $e->getMessage(), 250, '');
        }

        $log->update(['status' => $status, 'finished_at' => now(), 'records_fetched' => $fetched,
            'records_upserted' => $upserted, 'error' => $firstError ? ($errors ? "$errors đơn lỗi. Lỗi đầu tiên: $firstError" : $firstError) : null]);
        return $log;
    }
}
