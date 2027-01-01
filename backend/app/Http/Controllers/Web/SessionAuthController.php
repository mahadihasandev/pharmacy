<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\UserRole;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class SessionAuthController
{
    use ApiResponse;

    public function __construct(private readonly AuthService $authService) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->authService->verifyCredentials($request->validated());

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return $this->success([
            'user' => new UserResource($user),
        ], 'Signed in successfully.');
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            abort(403, 'Administrator access required.');
        }

        $user = $this->authService->registerUser($request->validated());

        return $this->created([
            'user' => new UserResource($user),
        ], 'Account created successfully.');
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $this->authService->changePassword(
            $user,
            (string) $request->validated('current_password'),
            (string) $request->validated('password'),
        );

        $freshUser = $user->fresh();
        if ($freshUser) {
            $request->session()->put('password_hash_web', $freshUser->getAuthPassword());
        }

        return $this->success(message: 'Password updated successfully.');
    }

    public function check(): JsonResponse
    {
        return $this->success([
            'authenticated' => Auth::guard('web')->check(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->success(message: 'Signed out.');
    }
}
