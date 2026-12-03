<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use DomainException;
use Illuminate\Support\Facades\DB;

class ProductService
{
    /** Tạo sản phẩm kèm biến thể trong một transaction. */
    public function create(array $data): Product
    {
        return DB::transaction(function () use ($data) {
            $variants = $data['variants'];
            unset($data['variants']);
            $product = Product::create($data);
            foreach ($variants as $v) {
                $product->variants()->create($v);
            }
            return $product->load('variants');
        });
    }

    /** Biến thể có id thì cập nhật, không có id thì tạo mới. Không tự xóa biến thể vắng mặt. */
    public function update(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data) {
            $variants = $data['variants'] ?? [];
            unset($data['variants']);
            $product->update($data);
            foreach ($variants as $v) {
                if (!empty($v['id'])) {
                    $variant = $product->variants()->findOrFail($v['id']);
                    unset($v['id']);
                    $variant->update($v);
                } else {
                    $product->variants()->create($v);
                }
            }
            return $product->load('variants');
        });
    }

    /** Xóa mềm để giữ lịch sử đơn hàng; chặn khi biến thể còn tồn hoặc còn ghép với sàn. */
    public function delete(Product $product): void
    {
        DB::transaction(function () use ($product) {
            foreach ($product->variants as $variant) {
                $this->assertDeletable($variant);
            }
            $product->variants()->delete();
            $product->delete();
        });
    }

    public function deleteVariant(ProductVariant $variant): void
    {
        $this->assertDeletable($variant);
        $variant->delete();
    }

    private function assertDeletable(ProductVariant $variant): void
    {
        if ($variant->inventories()->where('quantity', '>', 0)->exists()) {
            throw new DomainException("SKU {$variant->sku} còn tồn kho, hãy xuất hoặc kiểm kê về 0 trước.");
        }
        if ($variant->platformProducts()->exists()) {
            throw new DomainException("SKU {$variant->sku} đang được ghép với sản phẩm trên sàn, hãy gỡ liên kết trước.");
        }
    }
}
