<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name', 150);
            $t->string('address', 255)->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });

        Schema::create('inventories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('variant_id')->constrained('product_variants');
            $t->integer('quantity')->default(0);        // tồn thực tế trong kho
            $t->integer('reserved')->default(0);        // đã giữ cho đơn chưa xuất
            $t->unsignedInteger('reorder_level')->default(0);  // 0 = không cảnh báo
            $t->timestamps();
            $t->unique(['warehouse_id', 'variant_id']);
        });

        // Chặn tồn âm ngay ở tầng database (MySQL 8.0.16+, MariaDB 10.2+, PostgreSQL).
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement('ALTER TABLE inventories ADD CONSTRAINT chk_inventories_non_negative CHECK (quantity >= 0 AND reserved >= 0 AND reserved <= quantity)');
        }

        Schema::create('inventory_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('inventory_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20);                     // receipt|issue|adjustment|reserve|release|sync_in
            $t->integer('quantity_change');
            $t->integer('balance_after');
            $t->string('ref_type', 40)->nullable();     // ví dụ: order
            $t->unsignedBigInteger('ref_id')->nullable();
            $t->string('note', 255)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['inventory_id', 'created_at']);
            $t->index(['ref_type', 'ref_id']);
        });

        Schema::create('stock_sync_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $t->foreignId('platform_product_id')->constrained('platform_products')->cascadeOnDelete();
            $t->integer('pushed_quantity');
            $t->integer('previous_platform_quantity')->nullable();
            $t->string('status', 20)->default('pending'); // pending|success|failed|conflict
            $t->text('error')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['shop_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['stock_sync_histories', 'inventory_transactions', 'inventories', 'warehouses'] as $n) {
            Schema::dropIfExists($n);
        }
    }
};
