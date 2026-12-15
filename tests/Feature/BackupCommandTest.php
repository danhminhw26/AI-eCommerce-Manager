<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

/** Dùng một tệp SQLite thật (VACUUM INTO không chạy được trong transaction của RefreshDatabase). */
class BackupCommandTest extends TestCase
{
    private string $db;
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $base = tempnam(sys_get_temp_dir(), 'bk');
        $this->db = $base . '.sqlite';
        touch($this->db);   // SQLite yêu cầu tệp phải tồn tại trước khi kết nối
        @unlink($base);
        $this->dir = sys_get_temp_dir() . '/ecm-backup-' . uniqid();
        config(['database.connections.bk' => ['driver' => 'sqlite', 'database' => $this->db, 'prefix' => '', 'foreign_key_constraints' => true], 'database.default' => 'bk']);
        DB::purge('bk');
        DB::connection('bk')->statement('create table t (id integer primary key, v text)');
        DB::connection('bk')->table('t')->insert(['v' => 'dữ liệu thật']);
    }

    protected function tearDown(): void
    {
        DB::disconnect('bk');
        @unlink($this->db);
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    public function test_backup_is_a_valid_copy_of_the_database(): void
    {
        $this->artisan('app:backup', ['--dir' => $this->dir])->assertSuccessful();
        $files = glob($this->dir . '/ecm-*.sqlite');
        $this->assertCount(1, $files);
        $pdo = new PDO('sqlite:' . $files[0]);
        $this->assertSame('dữ liệu thật', $pdo->query('select v from t')->fetchColumn());
    }

    public function test_old_backups_are_pruned(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->artisan('app:backup', ['--dir' => $this->dir, '--keep' => 2])->assertSuccessful();
        }
        $this->assertCount(2, glob($this->dir . '/ecm-*.sqlite'));
    }

    public function test_non_sqlite_database_is_skipped_with_a_message(): void
    {
        config(['database.connections.fake' => ['driver' => 'mysql', 'host' => 'x', 'database' => 'x'], 'database.default' => 'fake']);
        $this->artisan('app:backup', ['--dir' => $this->dir])->expectsOutputToContain('chỉ hỗ trợ SQLite')->assertSuccessful();
        $this->assertDirectoryDoesNotExist($this->dir);
    }
}
