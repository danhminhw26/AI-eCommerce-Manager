<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Platform;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Support\XlsxExport;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;
use ZipArchive;

class ExportXlsxTest extends TestCase
{
    use RefreshDatabase;

    private function as(string $role): User
    {
        $this->seed(RolePermissionSeeder::class);
        $u = User::create(['name' => $role, 'email' => "$role@example.test", 'password' => 'secret-pass-123']);
        $u->roles()->attach(Role::where('name', $role)->value('id'));
        return $u;
    }

    private function shop(): Shop
    {
        $p = Platform::create(['code' => 'shopee', 'name' => 'Shopee']);
        return Shop::create(['platform_id' => $p->id, 'name' => 'Shop A', 'status' => 'pending']);
    }

    /** Lưu nội dung tải về ra tệp tạm và trả về đường dẫn. */
    private function save(string $bytes): string
    {
        $f = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($f, $bytes);
        return $f;
    }

    /** @return array<int,array<int,mixed>> */
    private function read(string $bytes): array
    {
        $f = $this->save($bytes);
        $reader = new Reader();
        $reader->open($f);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(fn ($c) => $c->getValue(), $row->getCells());
            }
        }
        $reader->close();
        unlink($f);
        return $rows;
    }

    public function test_daily_export_is_a_real_xlsx_with_numbers_and_missing_data_marker(): void
    {
        $shop = $this->shop();
        $o = Order::create(['shop_id' => $shop->id, 'platform_order_id' => 'O1', 'status' => 'completed', 'subtotal' => 300000, 'total_amount' => 300000, 'ordered_at' => '2026-11-10 10:00:00']);
        $o->items()->create(['platform_line_id' => 'L1', 'sku' => 'S', 'name' => 'Áo', 'quantity' => 1, 'unit_price' => 300000, 'cost_price_snapshot' => null]);

        $res = $this->actingAs($this->as('manager'))->get('/api/v1/reports/export/daily.xlsx?from=2026-11-01&to=2026-11-30')->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', $res->headers->get('Content-Type'));
        $bytes = $res->streamedContent();
        $this->assertStringStartsWith('PK', $bytes);

        $rows = $this->read($bytes);
        $this->assertSame('Ngày', $rows[0][0]);
        $this->assertSame('2026-11-10', $rows[1][0]);
        $this->assertSame(300000, $rows[1][4]);                 // doanh thu là số, không phải chuỗi
        $this->assertSame('Chưa đủ dữ liệu', $rows[1][13]);     // thiếu giá vốn: không ước lượng lợi nhuận
    }

    public function test_untrusted_text_never_becomes_a_formula(): void
    {
        $shop = $this->shop();
        $c = Customer::create(['shop_id' => $shop->id, 'platform_buyer_id' => 'B1', 'name' => '=HYPERLINK("http://evil.test","x")']);
        Order::create(['shop_id' => $shop->id, 'customer_id' => $c->id, 'platform_order_id' => '=1+1', 'status' => 'pending', 'subtotal' => 1, 'total_amount' => 1, 'ordered_at' => '2026-11-10 10:00:00']);

        $bytes = $this->actingAs($this->as('manager'))->get('/api/v1/reports/export/orders.xlsx?from=2026-11-01&to=2026-11-30')->assertOk()->streamedContent();
        $zip = new ZipArchive();
        $f = $this->save($bytes);
        $this->assertTrue($zip->open($f) === true);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringNotContainsString('<f>', $xml, 'chuỗi bắt đầu bằng "=" bị ghi thành công thức');
        $this->assertStringContainsString('HYPERLINK', $xml);   // vẫn có mặt, nhưng là văn bản
        $zip->close();
        unlink($f);
    }

    public function test_orders_export_has_one_row_per_order(): void
    {
        $shop = $this->shop();
        foreach (['A', 'B', 'C'] as $i => $id) {
            Order::create(['shop_id' => $shop->id, 'platform_order_id' => $id, 'status' => 'pending', 'subtotal' => 100, 'total_amount' => 100, 'ordered_at' => '2026-11-1' . $i . ' 10:00:00']);
        }
        $rows = $this->read($this->actingAs($this->as('manager'))->get('/api/v1/reports/export/orders.xlsx?from=2026-11-01&to=2026-11-30')->streamedContent());
        $this->assertCount(4, $rows);   // 1 tiêu đề + 3 đơn
        $this->assertSame('Mã đơn', $rows[0][0]);
    }

    public function test_reconciliation_export_lists_each_shop_and_total(): void
    {
        $this->shop();
        $rows = $this->read($this->actingAs($this->as('manager'))->get('/api/v1/finance/reconciliation.xlsx?from=2026-11-01&to=2026-11-30')->streamedContent());
        $this->assertSame(['Khoản mục', 'Shop A', 'Tổng'], $rows[0]);
        $this->assertSame('Lợi nhuận tạm tính', end($rows)[0]);
    }

    public function test_exports_require_permissions_and_validate_range(): void
    {
        $staff = $this->as('staff');
        $this->actingAs($staff)->get('/api/v1/reports/export/daily.xlsx')->assertForbidden();
        $this->actingAs($staff)->get('/api/v1/finance/reconciliation.xlsx')->assertForbidden();
        $this->actingAs($this->as('owner'))->getJson('/api/v1/reports/export/daily.xlsx?from=2024-01-01&to=2026-01-01')->assertStatus(422);
    }

    public function test_sheet_name_is_sanitized(): void
    {
        $this->assertSame('Báo cáo ngày 1 x', preg_replace('/\s+/', ' ', XlsxExport::sheetName('Báo cáo: ngày/1 [x]')));
        $this->assertSame(31, mb_strlen(XlsxExport::sheetName(str_repeat('a', 80))));
        $this->assertSame('Sheet1', XlsxExport::sheetName('///'));
    }
}
