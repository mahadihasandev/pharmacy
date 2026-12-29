<?php

declare(strict_types=1);

namespace App\Http\Requests\Accounting;

use App\Enums\VoucherType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class VoucherRequest extends FormRequest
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
            'voucher_type' => [
                'required',
                'string',
                Rule::in([
                    VoucherType::Payment->value,
                    VoucherType::OtherPayment->value,
                    VoucherType::Receive->value,
                    VoucherType::OtherReceive->value,
                    VoucherType::Contra->value,
                    VoucherType::Journal->value,
                ]),
            ],
            'date' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:120'],
            'narration' => ['required', 'string', 'max:500'],
            'entries' => ['required', 'array', 'min:2', 'max:100'],
            'entries.*.account_id' => ['required', 'integer', 'exists:accounts,id'],
            'entries.*.debit' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'entries.*.credit' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'entries.*.narration' => ['nullable', 'string', 'max:255'],
        ];
    }
}
