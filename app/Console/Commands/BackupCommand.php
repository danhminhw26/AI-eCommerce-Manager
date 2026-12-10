<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Sao lưu database SQLite bằng VACUUM INTO (bản chụp nhất quán, an toàn khi ứng dụng đang chạy). */
class BackupCommand extends Command
{
    protected $signature = 'app:backup {--dir= : Thư mục lưu (mặc định storage/app/backups)} {--keep=14 : Số bản giữ lại}';
    protected $description = 'Sao lưu database SQLite và xóa các bản cũ';

    public function handle(): int
    {
        $conn = config('database.default');
        if (config("database.connections.$conn.driver") !== 'sqlite') {
            $this->warn('Lệnh này chỉ hỗ trợ SQLite. Với MySQL hãy dùng mysqldump theo lịch của máy chủ.');
            return self::SUCCESS;
        }
        $dir = $this->option('dir') ?: storage_path('app/backups');
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            $this->error("Không tạo được thư mục $dir");
            return self::FAILURE;
        }
        $file = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'ecm-' . Carbon::now()->format('Ymd-His-u') . '.sqlite';
        DB::connection($conn)->statement("VACUUM INTO '" . str_replace("'", "''", $file) . "'");

        $files = glob(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'ecm-*.sqlite') ?: [];
        rsort($files);   // tên tệp theo thời gian nên sắp xếp giảm dần là mới nhất trước
        foreach (array_slice($files, max(1, (int) $this->option('keep'))) as $old) {
            @unlink($old);
        }
        $this->info("Đã sao lưu: $file");
        return self::SUCCESS;
    }
}
