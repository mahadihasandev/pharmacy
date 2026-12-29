<?php

declare(strict_types=1);

namespace App\Http\Requests\Transaction;

use App\Enums\DiscountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PurchaseRequest extends FormRequest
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
            'purchase_type' => ['sometimes', 'string', Rule::in(['individual', 'supplier_wise', 'auto', 'instant'])],
            'reference_bill_no' => ['nullable', 'string', 'max:80'],
            'date' => ['required', 'date'],
            'discount_type' => ['sometimes', 'string', Rule::enum(DiscountType::class)],
            'discount_value' => ['sometimes', 'numeric', 'min:0', 'max:9999999'],
            'spl_discount_type' => ['sometimes', 'string', Rule::enum(DiscountType::class)],
            'spl_discount_value' => ['sometimes', 'numeric', 'min:0', 'max:9999999'],
            'paid_amount' => ['sometimes', 'numeric', 'min:0', 'max:99999999'],
            'payment_account_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.batch_no' => ['nullable', 'string', 'max:64'],
            'items.*.expiry_date' => ['nullable', 'date'],
            'items.*.big_qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.small_qty' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'items.*.bonus_big_qty' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'items.*.mrp' => ['sometimes', 'numeric', 'min:0.01', 'max:9999999'],
        ];
    }
}
