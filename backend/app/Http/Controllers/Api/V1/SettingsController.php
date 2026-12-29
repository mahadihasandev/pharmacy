<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Requests\Settings\CompanyRequest;
use App\Http\Requests\Settings\UserManagementRequest;
use App\Http\Resources\UserResource;
use App\Models\Company;
use App\Models\User;
use App\Services\DashboardService;
use App\Support\Permissions;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

final class SettingsController
{
    use ApiResponse;

    public function companyShow(): JsonResponse
    {
        return $this->success(Company::query()->firstOrFail());
    }

    public function companyUpdate(CompanyRequest $request): JsonResponse
    {
        $company = Company::query()->firstOrFail();
        $company->update($request->validated());
        Cache::forget(DashboardService::CACHE_KEY);
        Cache::forget('erp.company.summary');

        return $this->success($company->fresh(), 'Company settings updated.');
    }

    public function usersIndex(Request $request): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            abort(403, 'Administrator access required.');
        }

        $users = User::query()->orderBy('name')->get();

        return $this->success([
            'users' => UserResource::collection($users),
            'permissions_catalog' => Permissions::catalog(),
            'designations' => Permissions::designations(),
        ]);
    }

    public function usersStore(UserManagementRequest $request): JsonResponse
    {
        $data = $request->validated();
        $role = UserRole::from((string) $data['role']);

        $user = User::query()->create([
            'name' => trim((string) $data['name']),
            'email' => mb_strtolower(trim((string) $data['email'])),
            'password' => $data['password'],
            'role' => $role,
            'designation' => trim((string) $data['designation']),
            'permissions' => $role === UserRole::Admin
                ? Permissions::allKeys()
                : array_values(array_unique($data['permissions'] ?? [])),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        return $this->created(new UserResource($user), 'Employee account created.');
    }

    public function usersUpdate(UserManagementRequest $request, User $user): JsonResponse
    {
        $data = $request->validated();

        if ($request->user()?->id === $user->id) {
            if (isset($data['is_active']) && $data['is_active'] === false) {
                throw ValidationException::withMessages([
                    'is_active' => ['You cannot deactivate your own active admin account.'],
                ]);
            }
            if (isset($data['role']) && $data['role'] !== UserRole::Admin->value) {
                throw ValidationException::withMessages([
                    'role' => ['You cannot demote your own admin role.'],
                ]);
            }
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $nextRole = isset($data['role']) ? UserRole::from((string) $data['role']) : $user->role;
        if ($nextRole === UserRole::Admin) {
            $data['permissions'] = Permissions::allKeys();
        } elseif (isset($data['permissions'])) {
            $data['permissions'] = array_values(array_unique($data['permissions']));
        }

        $user->update($data);

        return $this->success(new UserResource($user->fresh()), 'Employee account updated.');
    }

    public function usersDestroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()?->role !== UserRole::Admin) {
            abort(403, 'Administrator access required.');
        }

        if ($request->user()?->id === $user->id) {
            throw ValidationException::withMessages([
                'user' => ['You cannot delete your own account.'],
            ]);
        }

        $user->tokens()->delete();
        $user->delete();

        return $this->success(message: 'Employee account removed.');
    }
}
