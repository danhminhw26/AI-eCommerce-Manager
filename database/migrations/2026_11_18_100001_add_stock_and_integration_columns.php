<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $t) {
            // Chỉ đơn đặt từ mốc này trở đi mới làm thay đổi tồn kho. NULL = chưa bật theo dõi tồn,
            // để lần đồng bộ lịch sử 30 ngày không trừ/giữ hàng cho các đơn đã phản ánh trong số tồn hiện tại.
            $t->timestamp('inventory_tracking_from')->nullable()->after('connected_at');
            $t->json('meta')->nullable()->after('last_error');   // dữ liệu phi bí mật của sàn (shop_cipher, tên người bán...)
        });
        Schema::table('order_items', function (Blueprint $t) {
            $t->string('stock_state', 12)->default('none')->after('cost_price_snapshot'); // none|reserved|issued|released|shortage
            $t->unsignedInteger('stock_qty')->default(0)->after('stock_state');          // số lượng đã giữ/xuất cho dòng này
            $t->index('stock_state');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $t) {
            $t->dropIndex(['stock_state']);
            $t->dropColumn(['stock_state', 'stock_qty']);
        });
        Schema::table('shops', fn (Blueprint $t) => $t->dropColumn(['inventory_tracking_from', 'meta']));
    }
};
