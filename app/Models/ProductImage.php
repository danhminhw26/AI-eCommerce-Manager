<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductImage extends Model
{
    // Mass-assignment chỉ dùng với dữ liệu đã qua validate hoặc từ service đồng bộ.
    protected $guarded = ['id'];
    protected $hidden = ['path'];          // không lộ đường dẫn trong ổ đĩa
    protected $appends = ['src'];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Địa chỉ tương đối để hiển thị ảnh (qua controller có kiểm quyền, không phải đường dẫn công khai). */
    public function getSrcAttribute(): string
    {
        return route('media.product', ['image' => $this->id], false);
    }
}
