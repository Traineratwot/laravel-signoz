FROM php:8.4-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libicu-dev libsqlite3-dev libzip-dev $PHPIZE_DEPS \
    && docker-php-ext-install -j "$(nproc)" pdo_sqlite intl zip \
    && pecl install opentelemetry protobuf \
    && docker-php-ext-enable opentelemetry protobuf \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY composer.json /var/www/html/composer.json
COPY config /var/www/html/config
COPY src /var/www/html/src
COPY LICENSE README.md README_RU.md /var/www/html/
COPY example /var/www/html/example

WORKDIR /var/www/html/example

RUN SIGNOZ_ENABLED=false composer install --no-interaction --prefer-dist --no-progress --optimize-autoloader

COPY example/docker/app/entrypoint.sh /usr/local/bin/laravel-entrypoint

EXPOSE 8000

ENTRYPOINT ["sh", "/usr/local/bin/laravel-entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
