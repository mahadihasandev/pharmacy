#!/bin/sh
set -e

php artisan config:cache --ansi
php artisan route:cache --ansi
php artisan view:cache --ansi

php artisan migrate --force --ansi

if [ "${SEED_ON_BOOT:-false}" = "true" ]; then
    if php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); exit(App\Models\User::query()->count() === 0 ? 0 : 1);'; then
        php artisan db:seed --force --ansi
    fi
fi

export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}"
exec php -S "0.0.0.0:${PORT:-8000}" -t public public/router.php
