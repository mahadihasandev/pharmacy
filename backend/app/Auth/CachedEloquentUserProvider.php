<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

final class CachedEloquentUserProvider extends EloquentUserProvider
{
    public static function cacheKey(mixed $identifier): string
    {
        return 'erp.auth.user.'.(string) $identifier;
    }

    public function retrieveById($identifier): ?Authenticatable
    {
        $attributes = Cache::remember(
            self::cacheKey($identifier),
            now()->addMinutes(5),
            function () use ($identifier): ?array {
                $model = $this->createModel();
                $user = $this->newModelQuery($model)
                    ->where($model->getAuthIdentifierName(), $identifier)
                    ->first();

                return $user instanceof Model ? $user->getAttributes() : null;
            },
        );

        if (! is_array($attributes)) {
            return null;
        }

        $model = $this->createModel()->newFromBuilder($attributes);

        if (! $model instanceof Authenticatable || ! (bool) $model->getAttribute('is_active')) {
            return null;
        }

        return $model;
    }
}
