# SkyGo API — production image (PHP-FPM + workers).
# Dev on Windows/XAMPP does NOT use this; see README.

# ---------- build ----------
FROM composer:2 AS vendor
WORKDIR /app
COPY apps/api/composer.json apps/api/composer.lock ./
# Horizon is prod-only: it needs ext-pcntl/ext-posix (absent on Windows dev).
RUN composer install --no-dev --prefer-dist --no-scripts --no-progress \
    && composer require laravel/horizon --no-scripts --no-progress

FROM php:8.3-fpm-alpine AS base
RUN apk add --no-cache icu-dev libzip-dev libpng-dev oniguruma-dev linux-headers $PHPIZE_DEPS \
    && docker-php-ext-install pdo_mysql bcmath intl zip gd opcache pcntl posix \
    && pecl install redis && docker-php-ext-enable redis \
    && apk del $PHPIZE_DEPS
WORKDIR /var/www

# ---------- runtime ----------
FROM base AS runtime
COPY --from=vendor /app/vendor ./vendor
COPY apps/api/ ./
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && php artisan config:cache || true \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
EXPOSE 9000
CMD ["php-fpm"]

# worker / scheduler / reverb reuse this image with different CMDs:
#   php artisan queue:work --sleep=1 --tries=3
#   php artisan schedule:work
#   php artisan reverb:start --host=0.0.0.0 --port=8080
