FROM php:8.4-cli-alpine AS app

RUN apk add --no-cache \
    postgresql-dev \
    sqlite-dev \
    oniguruma-dev \
    curl \
    unzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && docker-php-ext-install -j"$(nproc)" \
    pdo_pgsql \
    pdo_sqlite \
    mbstring \
    bcmath \
    opcache \
    pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del --no-cache .build-deps postgresql-dev sqlite-dev oniguruma-dev \
    && apk add --no-cache libpq sqlite-libs

RUN { \
    echo 'expose_php=Off'; \
    echo 'zlib.output_compression=On'; \
    echo 'zlib.output_compression_level=5'; \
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
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache \
    && composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && sed -i 's/\r$//' docker/start.sh \
    && chmod +x docker/start.sh

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    PHP_CLI_SERVER_WORKERS=4

EXPOSE 8000

CMD ["./docker/start.sh"]
