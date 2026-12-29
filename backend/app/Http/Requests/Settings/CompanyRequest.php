<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

final class CompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'business_type' => ['required', 'string', 'max:60'],
            'code' => ['required', 'string', 'max:32'],
            'short_name' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'vat_no' => ['nullable', 'string', 'max:64'],
            'bin_no' => ['nullable', 'string', 'max:64'],
            'tin_no' => ['nullable', 'string', 'max:64'],
            'currency_symbol' => ['required', 'string', 'max:8'],
            'sale_note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
