<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Ảnh sản phẩm lưu trên ổ đĩa máy chủ (disk 'local', không công khai) và phục vụ qua /media/products/{id}
 * để luôn kiểm tra đăng nhập và quyền. Không dùng tên tệp do người dùng gửi; không nhận SVG (có thể chứa script).
 */
class ProductImageController extends Controller
{
    public const MAX_PER_PRODUCT = 8;
    private const EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function store(Request $r, Product $product)
    {
        $r->validate(['image' => ['required', 'file', 'max:3072', 'mimetypes:' . implode(',', array_keys(self::EXT)),
            Rule::dimensions()->maxWidth(6000)->maxHeight(6000)]]);
        if ($product->images()->count() >= self::MAX_PER_PRODUCT) {
            return response()->json(['message' => 'Mỗi sản phẩm tối đa ' . self::MAX_PER_PRODUCT . ' ảnh.'], 422);
        }
        $file = $r->file('image');
        $mime = $file->getMimeType();   // đọc theo nội dung tệp, không tin phần mở rộng
        abort_unless(isset(self::EXT[$mime]), 422, 'Định dạng ảnh không được hỗ trợ.');
        $path = $file->storeAs('product-images/' . $product->id, Str::uuid() . '.' . self::EXT[$mime], 'local');

        $image = DB::transaction(fn () => $product->images()->create([
            'path' => $path, 'mime' => $mime, 'size' => $file->getSize(),
            'sort_order' => (int) $product->images()->max('sort_order') + 1,
            'is_primary' => !$product->images()->where('is_primary', true)->exists(),
        ]));
        return response()->json($image, 201);
    }

    public function primary(ProductImage $image)
    {
        DB::transaction(function () use ($image) {
            ProductImage::where('product_id', $image->product_id)->update(['is_primary' => false]);
            $image->update(['is_primary' => true]);
        });
        return $image->refresh();
    }

    public function destroy(ProductImage $image)
    {
        DB::transaction(function () use ($image) {
            $image->delete();
            if ($image->is_primary) {
                ProductImage::where('product_id', $image->product_id)->orderBy('sort_order')->first()?->update(['is_primary' => true]);
            }
        });
        if ($image->path) {
            Storage::disk('local')->delete($image->path);
        }
        return response()->noContent();
    }

    public function show(ProductImage $image)
    {
        abort_unless($image->path && Storage::disk('local')->exists($image->path), 404);
        return Storage::disk('local')->response($image->path, null, [
            'Content-Type' => $image->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
