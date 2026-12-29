<?php

declare(strict_types=1);

namespace App\Http\Requests\Party;

use Illuminate\Foundation\Http\FormRequest;

final class PartyPaymentRequest extends FormRequest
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
            'party_id' => ['required', 'integer', 'exists:parties,id'],
            'payment_account_id' => ['required', 'integer', 'exists:accounts,id'],
            'date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ];
    }
}
