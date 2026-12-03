<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // quyền đã kiểm tra bằng middleware permission ở routes
    }

    public function rules(): array
    {
        $creating = $this->isMethod('post');
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'variants' => [$creating ? 'required' : 'sometimes', 'array', 'min:1'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.sku' => ['required', 'string', 'max:100', 'distinct',
                // Khi sửa: cho phép giữ nguyên SKU của chính biến thể đó.
                function ($attr, $value, $fail) {
                    $idx = explode('.', $attr)[1];
                    $id = $this->input("variants.$idx.id");
                    $q = \App\Models\ProductVariant::withTrashed()->where('sku', $value);
                    if ($id) {
                        $q->where('id', '!=', $id);
                    }
                    if ($q->exists()) {
                        $fail("SKU $value đã tồn tại.");
                    }
                }],
            'variants.*.name' => ['nullable', 'string', 'max:150'],
            'variants.*.barcode' => ['nullable', 'string', 'max:64'],
            'variants.*.price' => ['required', 'integer', 'min:0'],
            'variants.*.cost_price' => ['nullable', 'integer', 'min:0'],   // để trống = chưa khai báo giá vốn
            'variants.*.weight_grams' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
