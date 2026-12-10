<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('product_images', function (Blueprint $t) {
            $t->string('path', 255)->nullable()->after('product_id');   // đường dẫn trong ổ đĩa 'local' (không công khai)
            $t->string('mime', 40)->nullable()->after('path');
            $t->unsignedInteger('size')->nullable()->after('mime');     // byte
            $t->string('url', 500)->nullable()->change();               // chỉ dùng nếu sau này có ảnh ngoài; ảnh tải lên phục vụ qua /media
        });
    }

    public function down(): void
    {
        Schema::table('product_images', fn (Blueprint $t) => $t->dropColumn(['path', 'mime', 'size']));
    }
};
