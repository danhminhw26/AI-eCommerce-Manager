<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $t->string('name', 150);
            $t->string('slug', 170)->unique();
            $t->timestamps();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 255);
            $t->text('description')->nullable();
            $t->string('status', 20)->default('active');   // active | inactive
            $t->softDeletes();
            $t->timestamps();
            $t->index('name');
        });

        // Đơn vị bán/tồn kho nhỏ nhất. SKU nội bộ là khóa chung giữa các sàn.
        Schema::create('product_variants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('sku', 100)->unique();               // unique cả bản ghi đã xóa mềm
            $t->string('name', 150)->nullable();            // ví dụ: Đen / L
            $t->string('barcode', 64)->nullable();
            $t->unsignedBigInteger('price')->default(0);    // VND, số nguyên
            $t->unsignedBigInteger('cost_price')->nullable(); // NULL = chưa khai báo giá vốn
            $t->unsignedInteger('weight_grams')->nullable();
            $t->string('status', 20)->default('active');
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('product_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('url', 500);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->boolean('is_primary')->default(false);
            $t->timestamps();
        });

        // Liên kết SKU nội bộ với sản phẩm trên từng sàn.
        Schema::create('platform_products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete(); // NULL = chưa ghép SKU
            $t->string('platform_product_id', 64);
            $t->string('platform_variant_id', 64)->default('');  // '' thay NULL để unique hoạt động
            $t->string('platform_sku', 100)->nullable();
            $t->string('title', 255)->nullable();
            $t->unsignedBigInteger('price')->nullable();
            $t->integer('platform_stock')->nullable();
            $t->string('sync_status', 20)->default('synced'); // pending | synced | error | unmapped
            $t->timestamp('last_synced_at')->nullable();
            $t->json('raw')->nullable();
            $t->timestamps();
            $t->unique(['shop_id', 'platform_product_id', 'platform_variant_id'], 'uq_platform_product');
            $t->index('platform_sku');
        });
    }

    public function down(): void
    {
        foreach (['platform_products', 'product_images', 'product_variants', 'products', 'categories'] as $n) {
            Schema::dropIfExists($n);
        }
    }
};
