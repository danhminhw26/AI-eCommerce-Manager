<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\ProductService;
use DomainException;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(private ProductService $products)
    {
    }

    public function index(Request $r)
    {
        $q = Product::query()->with(['category:id,name', 'variants:id,product_id,sku,name,price,cost_price', 'images:id,product_id,is_primary,sort_order'])
            ->when($r->query('q'), function ($q, $s) {
                $like = '%' . addcslashes($s, '%_\\') . '%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)
                    ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', $like)));
            })
            ->when($r->query('category_id'), fn ($q, $c) => $q->where('category_id', $c))
            ->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id');
        return $q->paginate(min((int) $r->query('per_page', 20), 100));
    }

    public function store(ProductRequest $r)
    {
        return response()->json($this->products->create($r->validated()), 201);
    }

    public function show(Product $product)
    {
        return $product->load(['category', 'variants.inventories', 'variants.platformProducts.shop:id,name', 'images']);
    }

    public function update(ProductRequest $r, Product $product)
    {
        return $this->products->update($product, $r->validated());
    }

    public function destroy(Product $product)
    {
        return $this->guard(fn () => $this->products->delete($product));
    }

    public function destroyVariant(ProductVariant $variant)
    {
        return $this->guard(fn () => $this->products->deleteVariant($variant));
    }

    private function guard(callable $fn)
    {
        try {
            $fn();
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return response()->noContent();
    }
}
