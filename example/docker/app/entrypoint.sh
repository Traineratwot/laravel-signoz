#!/bin/sh
set -e

cd /var/www/html/example

if [ ! -f .env ]; then
    cp .env.example .env
fi

mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache database
touch database/database.sqlite

php artisan config:clear --ansi
php artisan migrate --force --ansi

exec "$@"
