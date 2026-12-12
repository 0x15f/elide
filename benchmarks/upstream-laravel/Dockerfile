FROM composer:2@sha256:7300b1d7254fa3d1db0d6b30f006f7898fc768f28db6720607cb66e59566032f AS composer
FROM dunglas/frankenphp:1-php8.5-bookworm@sha256:6de8aba6522e0847b195b2501607a4f886d7a4b38cc1594f69330505b5990a4a
RUN install-php-extensions pdo_mysql mbstring pcntl zip opcache
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 APP_ENV=production APP_DEBUG=false
WORKDIR /app
COPY app/ /app/
COPY harness/ /harness/
RUN composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction \
 && cp composer.lock /harness/upstream-composer.lock \
 && composer require 0x15f/elide:0.1.0-alpha.2 --update-no-dev --minimal-changes --prefer-dist --no-interaction \
 && php /harness/check-lock.php /harness/upstream-composer.lock /app/composer.lock > /harness/lock-parity.json \
 && php /harness/activate.php /app /app/vendor/0x15f/elide /app/vendor/nikic/php-parser/lib/PhpParser \
 && cp vendor/laravel/octane/src/Commands/stubs/Caddyfile /harness/Caddyfile \
 && sed -i 's/encode @compressible zstd br gzip/encode @compressible gzip {\n minimum_length 1\n }/' /harness/Caddyfile
COPY harness/php.ini /usr/local/etc/php/conf.d/zz-benchmark.ini
CMD ["php", "artisan", "octane:start", "--server=frankenphp", "--host=0.0.0.0", "--port=8000", "--workers=4", "--max-requests=500", "--caddyfile=/harness/Caddyfile"]
