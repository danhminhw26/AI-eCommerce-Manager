<?php

namespace App\Console\Commands;

use App\Services\Integrations\TokenRefreshService;
use Illuminate\Console\Command;

class RefreshTokensCommand extends Command
{
    protected $signature = 'integrations:refresh-tokens';
    protected $description = 'Làm mới access token sắp hết hạn của các gian hàng đang kết nối';

    public function handle(TokenRefreshService $svc): int
    {
        $res = $svc->refreshDue();
        $this->info('Đã xử lý ' . count($res) . ' gian hàng, lỗi: ' . count(array_filter($res, fn ($r) => $r === 'failed')));
        return self::SUCCESS;
    }
}
