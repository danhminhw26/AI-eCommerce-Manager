<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('platforms', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();      // shopee, tiktok_shop
            $t->string('name', 80);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('shops', function (Blueprint $t) {
            $t->id();
            $t->foreignId('platform_id')->constrained();
            $t->string('platform_shop_id', 64)->nullable();   // chỉ có sau khi OAuth thành công
            $t->string('name', 150);
            $t->string('region', 5)->default('VN');
            $t->string('timezone', 50)->default('Asia/Ho_Chi_Minh');
            // pending: chưa kết nối | connected: đã xác thực thành công | expired | revoked | error
            $t->string('status', 20)->default('pending');
            $t->timestamp('connected_at')->nullable();
            $t->text('last_error')->nullable();
            $t->timestamps();
            $t->unique(['platform_id', 'platform_shop_id']);
        });

        // Token lưu ở dạng mã hóa (cast 'encrypted' trong model), không bao giờ ghi vào log.
        Schema::create('shop_credentials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->unique()->constrained()->cascadeOnDelete();
            $t->text('access_token')->nullable();
            $t->text('refresh_token')->nullable();
            $t->timestamp('access_expires_at')->nullable();
            $t->timestamp('refresh_expires_at')->nullable();
            $t->timestamp('last_refreshed_at')->nullable();
            $t->json('scopes')->nullable();
            $t->timestamps();
        });

        Schema::create('api_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $t->string('direction', 10)->default('outbound');  // outbound | inbound
            $t->string('method', 10);
            $t->string('endpoint', 255);       // chỉ đường dẫn, không kèm token/chữ ký
            $t->unsignedSmallInteger('status_code')->nullable();
            $t->unsignedInteger('duration_ms')->nullable();
            $t->string('request_id', 100)->nullable();
            $t->text('error')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['shop_id', 'created_at']);
        });

        Schema::create('sync_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $t->string('resource', 30);        // orders | products | inventory | finance
            $t->string('mode', 20);            // full | incremental | webhook
            $t->string('status', 20)->default('running'); // running | success | partial | failed
            $t->timestamp('started_at');
            $t->timestamp('finished_at')->nullable();
            $t->timestamp('cursor_from')->nullable();
            $t->timestamp('cursor_to')->nullable();
            $t->unsignedInteger('records_fetched')->default(0);
            $t->unsignedInteger('records_upserted')->default(0);
            $t->text('error')->nullable();
            $t->timestamps();
            $t->index(['shop_id', 'resource', 'started_at']);
        });

        // Thời điểm đồng bộ thành công gần nhất của từng loại dữ liệu.
        Schema::create('shop_sync_states', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $t->string('resource', 30);
            $t->timestamp('last_synced_at')->nullable();
            $t->string('last_cursor', 255)->nullable();
            $t->timestamps();
            $t->unique(['shop_id', 'resource']);
        });

        Schema::create('webhook_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('platform_id')->constrained();
            $t->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $t->string('event_type', 80);
            $t->string('event_key', 190);      // khóa chống xử lý trùng (idempotency)
            $t->json('payload');
            $t->boolean('signature_valid')->default(false);
            $t->string('status', 20)->default('received'); // received | processed | failed | ignored
            $t->timestamp('received_at')->useCurrent();
            $t->timestamp('processed_at')->nullable();
            $t->text('error')->nullable();
            $t->unique(['platform_id', 'event_key']);
            $t->index(['status', 'received_at']);
        });
    }

    public function down(): void
    {
        foreach (['webhook_events', 'shop_sync_states', 'sync_logs', 'api_logs', 'shop_credentials', 'shops', 'platforms'] as $n) {
            Schema::dropIfExists($n);
        }
    }
};
