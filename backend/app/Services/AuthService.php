<?php

declare(strict_types=1);

namespace App\Services;

use App\Auth\CachedEloquentUserProvider;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\ErpCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AuthService
{
    /**
     * @param  array{email: string, password: string}  $credentials
     */
    public function verifyCredentials(array $credentials): User
    {
        $user = User::query()
            ->where('email', mb_strtolower(trim($credentials['email'])))
            ->first();

        if (! $user || ! $user->is_active || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        // Transparently rehash legacy high-cost hashes to match current BCRYPT_ROUNDS for faster logins
        if (Hash::needsRehash($user->password)) {
            $user->update(['password' => $credentials['password']]);
            $user->refresh();
        }

        // Pre-warm auth user cache so the immediate post-login dashboard request avoids a DB lookup
        Cache::put(
            CachedEloquentUserProvider::cacheKey($user->id),
            $user->getAttributes(),
            now()->addMinutes(5),
        );

        return $user;
    }

    /**
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function registerUser(array $data): User
    {
        $user = User::query()->create([
            'name' => trim($data['name']),
            'email' => mb_strtolower(trim($data['email'])),
            'password' => $data['password'],
            'role' => UserRole::Pharmacist,
            'designation' => 'Staff Pharmacist',
            'permissions' => ['dashboard.view', 'pos.access', 'sales.manage', 'products.manage'],
            'is_active' => true,
        ]);
        ErpCache::bump('users');

        return $user;
    }

    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Current password does not match.'],
            ]);
        }

        $user->update(['password' => $newPassword]);
        Cache::forget(CachedEloquentUserProvider::cacheKey($user->id));
    }
}
