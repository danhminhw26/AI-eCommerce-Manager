<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    public function index()
    {
        return Category::withCount('products')->orderBy('name')->limit(500)->get(['id', 'parent_id', 'name', 'slug']);
    }

    public function store(Request $r)
    {
        $d = $this->validated($r);
        $c = Category::create($d + ['slug' => $this->slug($d['name'])]);
        return response()->json($c, 201);
    }

    public function update(Request $r, Category $category)
    {
        $d = $this->validated($r, $category);
        if (!empty($d['parent_id']) && $this->isSelfOrDescendant($category, (int) $d['parent_id'])) {
            return response()->json(['message' => 'Danh mục cha không được là chính nó hoặc danh mục con của nó.'], 422);
        }
        if ($d['name'] !== $category->name) {
            $d['slug'] = $this->slug($d['name'], $category->id);
        }
        $category->update($d);
        return $category;
    }

    /** Xóa danh mục: sản phẩm thuộc danh mục về "chưa phân loại", danh mục con lên cấp cao nhất (nullOnDelete). */
    public function destroy(Category $category)
    {
        $category->delete();
        return response()->noContent();
    }

    private function validated(Request $r, ?Category $c = null): array
    {
        $d = $r->validate([
            'name' => ['required', 'string', 'max:150', \Illuminate\Validation\Rule::unique('categories', 'name')->ignore($c?->id)],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);
        $d['parent_id'] = $d['parent_id'] ?? null;
        return $d;
    }

    private function slug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'danh-muc';
        $slug = $base;
        for ($i = 2; Category::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists(); $i++) {
            $slug = "$base-$i";
        }
        return $slug;
    }

    private function isSelfOrDescendant(Category $c, int $candidateParentId): bool
    {
        for ($id = $candidateParentId, $guard = 0; $id && $guard < 50; $guard++) {
            if ($id === $c->id) {
                return true;
            }
            $id = (int) Category::where('id', $id)->value('parent_id');
        }
        return false;
    }
}
