<?php

declare(strict_types=1);

namespace App\Http\Requests\Party;

use App\Enums\PartyType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PartyRequest extends FormRequest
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
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'type' => [$presence, 'string', Rule::enum(PartyType::class)],
            'name' => [$presence, 'string', 'min:2', 'max:150'],
            'short_name' => ['nullable', 'string', 'max:64'],
            'mobile' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'bin_no' => ['nullable', 'string', 'max:64'],
            'opening_balance' => ['sometimes', 'numeric', 'min:0', 'max:99999999'],
        ];
    }
}
