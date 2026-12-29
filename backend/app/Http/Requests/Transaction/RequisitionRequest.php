<?php

declare(strict_types=1);

namespace App\Http\Requests\Transaction;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RequisitionRequest extends FormRequest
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
            'supplier_id' => ['required', 'integer', 'exists:parties,id'],
            'date' => ['required', 'date'],
            'requisition_type' => ['sometimes', 'string', Rule::in(['manual', 'supplier_wise', 'auto'])],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.big_qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.small_qty' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'items.*.unit_price' => ['sometimes', 'numeric', 'min:0.01', 'max:9999999'],
        ];
    }
}
