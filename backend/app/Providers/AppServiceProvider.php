<?php

declare(strict_types=1);

namespace App\Providers;

use App\Auth\CachedEloquentUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Auth::provider('cached-eloquent', static function ($app, array $config): CachedEloquentUserProvider {
            return new CachedEloquentUserProvider($app['hash'], $config['model']);
        });

        RateLimiter::for('auth', function (Request $request): Limit {
            return Limit::perMinute(20)->by(
                mb_strtolower((string) $request->input('email', '')).'|'.$request->ip()
            );
        });

        RateLimiter::for('api', function (Request $request): Limit {
            return Limit::perMinute(120)->by(
                $request->user()?->id ? (string) $request->user()->id : $request->ip()
            );
        });
    }
}
