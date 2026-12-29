<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

final class ErpCache
{
    public static function version(string $group): string
    {
        return (string) Cache::rememberForever("erp.ver.{$group}", static fn (): string => '1');
    }

    /**
     * Cache plain array/scalar payloads under a versioned group key (compatible with Laravel 13 serializable_classes=false).
     */
    public static function remember(string $group, string $key, int $ttlSeconds, Closure $callback): mixed
    {
        $ver = self::version($group);

        return Cache::remember("erp.data.{$group}.v{$ver}.{$key}", now()->addSeconds($ttlSeconds), $callback);
    }

    public static function bump(string ...$groups): void
    {
        $next = (string) hrtime(true);
        foreach ($groups as $group) {
            Cache::forever("erp.ver.{$group}", $next);
        }
    }
}
