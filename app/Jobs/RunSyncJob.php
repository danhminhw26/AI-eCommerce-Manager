<?php

namespace App\Jobs;

use App\Models\Shop;
use App\Services\Integrations\IntegrationException;
use App\Services\Integrations\SyncService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunSyncJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 3;
    public int $uniqueFor = 900;

    public function __construct(public int $shopId, public string $resource = 'orders', public string $mode = 'incremental')
    {
    }

    public function uniqueId(): string
    {
        return "sync-{$this->shopId}-{$this->resource}";
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(SyncService $sync): void
    {
        $shop = Shop::with('platform')->find($this->shopId);
        if (!$shop) {
            return;
        }
        try {
            $sync->run($shop, $this->resource, $this->mode);
        } catch (IntegrationException) {
            // Lý do đã nằm trong sync_logs/shops.last_error; lỗi nghiệp vụ không retry vô ích.
        }
    }
}
