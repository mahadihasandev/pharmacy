FROM dunglas/frankenphp:1-php8.4-alpine AS app

RUN install-php-extensions \
    pdo_pgsql \
    pdo_sqlite \
    mbstring \
    bcmath \
    opcache \
    pcntl \
    redis

RUN { \
    echo 'expose_php=Off'; \
    echo 'opcache.enable=1'; \
    echo 'opcache.enable_cli=1'; \
    echo 'opcache.memory_consumption=128'; \
    echo 'opcache.interned_strings_buffer=16'; \
    echo 'opcache.max_accelerated_files=20000'; \
    echo 'opcache.validate_timestamps=0'; \
    echo 'opcache.jit=1255'; \
    echo 'opcache.jit_buffer_size=64M'; \
    } > /usr/local/etc/php/conf.d/opcache.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY backend/composer.json backend/composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-scripts \
    --prefer-dist \
    --optimize-autoloader

COPY backend/ .

RUN rm -f database/database.sqlite* .env \
    && cp /usr/local/bin/frankenphp /tmp/frankenphp \
    && mv /tmp/frankenphp /usr/local/bin/frankenphp \
    && chmod 755 /usr/local/bin/frankenphp \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache \
    && composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && sed -i 's/\r$//' docker/start.sh docker/Caddyfile \
    && chmod +x docker/start.sh

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    OCTANE_SERVER=frankenphp \
    OCTANE_WORKERS=2 \
    OCTANE_MAX_REQUESTS=500

EXPOSE 8000

CMD ["./docker/start.sh"]
