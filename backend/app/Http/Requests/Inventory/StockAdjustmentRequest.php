<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StockAdjustmentRequest extends FormRequest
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
            'date' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.direction' => ['required', 'string', Rule::in(['in', 'out'])],
            'items.*.batch_no' => ['nullable', 'string', 'max:64'],
            'items.*.mfg_date' => ['nullable', 'date'],
            'items.*.expiry_date' => ['nullable', 'date'],
            'items.*.big_qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.small_qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.price' => ['sometimes', 'numeric', 'min:0', 'max:9999999'],
            'items.*.remarks' => ['nullable', 'string', 'max:255'],
        ];
    }
}
