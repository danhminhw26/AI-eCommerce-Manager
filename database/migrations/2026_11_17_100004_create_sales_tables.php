<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $t->string('platform_buyer_id', 64)->nullable();
            $t->string('name', 150)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('segment', 20)->default('new');       // new | returning | loyal
            $t->unsignedInteger('total_orders')->default(0);
            $t->unsignedBigInteger('total_spent')->default(0);
            $t->timestamp('first_order_at')->nullable();
            $t->timestamp('last_order_at')->nullable();
            $t->timestamps();
            $t->unique(['shop_id', 'platform_buyer_id']);
            $t->index('phone');
            $t->index('name');
        });

        Schema::create('customer_addresses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->string('recipient', 150)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('line', 255)->nullable();
            $t->string('ward', 100)->nullable();
            $t->string('district', 100)->nullable();
            $t->string('province', 100)->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('platform_order_id', 64);
            // Trạng thái chuẩn hóa nội bộ + trạng thái gốc của sàn để truy vết.
            $t->string('status', 20)->default('pending');          // pending|processing|shipped|completed|cancelled|returned
            $t->string('platform_status', 60)->nullable();
            $t->string('payment_status', 20)->default('unpaid');   // unpaid|paid|refunded|partially_refunded
            $t->string('shipping_status', 20)->default('not_shipped');
            $t->char('currency', 3)->default('VND');
            $t->unsignedBigInteger('subtotal')->default(0);           // tổng tiền hàng trước giảm giá
            $t->unsignedBigInteger('discount_seller')->default(0);    // người bán chịu
            $t->unsignedBigInteger('discount_platform')->default(0);  // sàn tài trợ
            $t->unsignedBigInteger('shipping_fee_buyer')->default(0);
            $t->unsignedBigInteger('shipping_fee_seller')->default(0);
            $t->unsignedBigInteger('total_amount')->default(0);       // khách trả
            $t->unsignedBigInteger('refunded_amount')->default(0);
            $t->timestamp('ordered_at');
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('shipped_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamp('platform_updated_at')->nullable();         // dùng để bỏ qua dữ liệu cũ khi đồng bộ
            $t->json('raw_payload')->nullable();                      // dữ liệu gốc để đối chiếu
            $t->timestamps();
            $t->unique(['shop_id', 'platform_order_id']);             // chống trùng đơn
            $t->index(['shop_id', 'ordered_at']);
            $t->index('status');
            $t->index('ordered_at');
        });

        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->string('platform_line_id', 64)->default('');
            $t->string('sku', 100)->nullable();
            $t->string('name', 255);
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_price');
            $t->unsignedBigInteger('discount_seller')->default(0);
            $t->unsignedBigInteger('discount_platform')->default(0);
            $t->unsignedBigInteger('cost_price_snapshot')->nullable();  // giá vốn tại thời điểm tạo dòng; NULL = chưa có
            $t->timestamps();
            $t->unique(['order_id', 'platform_line_id']);
            $t->index('sku');
        });

        Schema::create('order_status_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('from_status', 20)->nullable();
            $t->string('to_status', 20);
            $t->string('platform_status', 60)->nullable();
            $t->string('source', 15)->default('sync');   // sync | webhook | manual
            $t->string('note', 255)->nullable();
            $t->timestamp('changed_at')->useCurrent();
            $t->index(['order_id', 'changed_at']);
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('method', 50)->nullable();
            $t->string('status', 20)->default('pending');
            $t->unsignedBigInteger('amount')->default(0);
            $t->string('platform_txn_id', 64)->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->unique(['order_id', 'platform_txn_id']);
        });

        Schema::create('refunds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            $t->string('platform_refund_id', 64);
            $t->unsignedBigInteger('amount')->default(0);
            $t->string('reason', 255)->nullable();
            $t->string('status', 20)->default('pending');
            $t->timestamp('refunded_at')->nullable();
            $t->json('raw')->nullable();
            $t->timestamps();
            $t->unique(['order_id', 'platform_refund_id']);
        });
    }

    public function down(): void
    {
        foreach (['refunds', 'payments', 'order_status_histories', 'order_items', 'orders', 'customer_addresses', 'customers'] as $n) {
            Schema::dropIfExists($n);
        }
    }
};
