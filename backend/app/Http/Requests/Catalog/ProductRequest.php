<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'supplier_id' => [$presence, 'integer', 'exists:parties,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'generic_id' => [$presence, 'integer', 'exists:generics,id'],
            'product_type_id' => [$presence, 'integer', 'exists:product_types,id'],
            'big_unit_id' => [$presence, 'integer', 'exists:units,id'],
            'small_unit_id' => [$presence, 'integer', 'exists:units,id'],
            'pack_conversion' => [$presence, 'integer', 'min:1', 'max:10000'],
            'name' => [$presence, 'string', 'min:2', 'max:160'],
            'code' => [
                $presence,
                'string',
                'max:64',
                'alpha_dash',
                Rule::unique('products', 'code')->ignore($product?->id),
            ],
            'barcode' => ['nullable', 'string', 'max:80'],
            'rack_no' => ['nullable', 'string', 'max:40'],
            'unit_price' => [$presence, 'numeric', 'min:0.01', 'max:9999999'],
            'mrp' => [$presence, 'numeric', 'min:0.01', 'max:9999999'],
            'discount_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'alert_quantity' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'auto_order_quantity' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'opening_big_qty' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'opening_small_qty' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'is_pinned_pos' => ['sometimes', 'boolean'],
        ];
    }
}
