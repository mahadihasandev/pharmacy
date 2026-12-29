<?php

declare(strict_types=1);

namespace App\Http\Requests\Accounting;

use Illuminate\Foundation\Http\FormRequest;

final class AccountRequest extends FormRequest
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
            'account_subsidiary_id' => ['required', 'integer', 'exists:account_subsidiaries,id'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'opening_balance' => ['sometimes', 'numeric', 'min:0', 'max:999999999'],
            'is_payment_account' => ['sometimes', 'boolean'],
        ];
    }
}
