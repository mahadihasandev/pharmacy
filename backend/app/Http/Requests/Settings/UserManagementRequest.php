<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class UserManagementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var User|null $target */
        $target = $this->route('user');
        $isCreate = $this->isMethod('POST');

        return [
            'name' => [$isCreate ? 'required' : 'sometimes', 'string', 'min:2', 'max:120'],
            'email' => [
                $isCreate ? 'required' : 'sometimes',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($target?->id),
            ],
            'password' => [$isCreate ? 'required' : 'nullable', 'string', Password::min(8)->letters()->numbers()],
            'role' => [$isCreate ? 'required' : 'sometimes', 'string', Rule::enum(UserRole::class)],
            'designation' => [$isCreate ? 'required' : 'sometimes', 'string', 'min:2', 'max:100'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::in(Permissions::allKeys())],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
