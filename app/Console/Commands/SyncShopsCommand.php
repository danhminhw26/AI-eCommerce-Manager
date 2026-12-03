<?php

namespace App\Console\Commands;

use App\Jobs\RunSyncJob;
use App\Models\Shop;
use App\Services\Integrations\SyncService;
use Illuminate\Console\Command;

class SyncShopsCommand extends Command
{
    protected $signature = 'integrations:sync {--mode=incremental : incremental|full}';
    protected $description = 'Đưa việc đồng bộ đơn hàng của các gian hàng đã kết nối (và đã hỗ trợ) vào hàng đợi';

    public function handle(SyncService $sync): int
    {
        $n = 0;
        foreach (Shop::with('platform')->where('status', 'connected')->get() as $shop) {
            if ($sync->supports($shop, 'orders')) {
                RunSyncJob::dispatch($shop->id, 'orders', $this->option('mode'));
                $n++;
            }
        }
        $this->info("Đã xếp hàng $n gian hàng.");
        return self::SUCCESS;
    }
}
