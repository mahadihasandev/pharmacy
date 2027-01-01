<?php

declare(strict_types=1);

namespace App\Http\Requests\Transaction;

use App\Enums\DiscountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaleRequest extends FormRequest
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
            'customer_id' => ['required', 'integer', 'exists:parties,id'],
            'sale_channel' => ['sometimes', 'string', Rule::in(['pos', 'standard'])],
            'date' => ['sometimes', 'date'],
            'discount_type' => ['sometimes', 'string', Rule::enum(DiscountType::class)],
            'discount_value' => ['sometimes', 'numeric', 'min:0', 'max:9999999'],
            'spl_discount_type' => ['sometimes', 'string', Rule::enum(DiscountType::class)],
            'spl_discount_value' => ['sometimes', 'numeric', 'min:0', 'max:9999999'],
            'total_vat' => ['sometimes', 'numeric', 'min:0', 'max:9999999'],
            'paid_amount' => ['sometimes', 'numeric', 'min:0', 'max:99999999'],
            'received_amount' => ['sometimes', 'numeric', 'min:0', 'max:99999999'],
            'payment_account_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'print_without_discount' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.big_qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.small_qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.unit_mrp' => ['sometimes', 'numeric', 'min:0.01', 'max:9999999'],
            'items.*.line_discount' => ['sometimes', 'numeric', 'min:0', 'max:9999999'],
            'items.*.vat_amount' => ['sometimes', 'numeric', 'min:0', 'max:9999999'],
        ];
    }
}
