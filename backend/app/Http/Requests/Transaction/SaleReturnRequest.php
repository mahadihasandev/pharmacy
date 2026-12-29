<?php

declare(strict_types=1);

namespace App\Http\Requests\Transaction;

use Illuminate\Foundation\Http\FormRequest;

final class SaleReturnRequest extends FormRequest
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
        return [
            'sale_id' => ['required', 'integer', 'exists:sales,id'],
            'date' => ['sometimes', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.big_qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.small_qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.unit_price' => ['sometimes', 'numeric', 'min:0.01', 'max:9999999'],
        ];
    }
}
