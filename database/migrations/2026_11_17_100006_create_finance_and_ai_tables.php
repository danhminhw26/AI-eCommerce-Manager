<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Schema tài chính và AI được tạo sớm để ERD đầy đủ; logic nghiệp vụ làm ở bước sau.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('category', 60);
            $t->unsignedBigInteger('amount');
            $t->date('incurred_on');
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->index('incurred_on');
        });

        Schema::create('revenue_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->string('platform_txn_id', 64)->default('');
            $t->string('type', 30);                      // escrow | adjustment | withdrawal ...
            $t->bigInteger('amount');                    // có dấu
            $t->timestamp('occurred_at');
            $t->json('raw')->nullable();
            $t->timestamps();
            $t->unique(['shop_id', 'platform_txn_id', 'type']);
            $t->index('occurred_at');
        });

        Schema::create('platform_fees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->string('fee_type', 40);                  // commission|transaction|service|shipping_seller|voucher
            $t->string('fee_ref', 64)->default('');
            $t->unsignedBigInteger('amount');
            $t->timestamp('occurred_at')->nullable();
            $t->timestamps();
            $t->unique(['order_id', 'fee_type', 'fee_ref']);  // mỗi khoản phí chỉ tính một lần
        });

        Schema::create('financial_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 30);
            $t->date('period_start');
            $t->date('period_end');
            $t->json('data');
            $t->timestamp('generated_at');
            $t->timestamps();
            $t->index(['type', 'period_start', 'period_end']);
        });

        Schema::create('ai_conversations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title', 190)->nullable();
            $t->timestamps();
        });
        Schema::create('ai_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $t->string('role', 15);                      // user | assistant | tool
            $t->text('content');
            $t->json('tool_calls')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('ai_analysis_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->json('scope');
            $t->text('summary');
            $t->json('metrics')->nullable();
            $t->timestamp('generated_at');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['ai_analysis_histories', 'ai_messages', 'ai_conversations', 'financial_reports', 'platform_fees', 'revenue_transactions', 'expenses'] as $n) {
            Schema::dropIfExists($n);
        }
    }
};
