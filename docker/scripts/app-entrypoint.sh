#!/bin/sh

set -eu

environment_file=/run/laravel-environment/.env.production

if [ ! -r "$environment_file" ]; then
    echo "The decrypted production environment file is unavailable." >&2
    exit 1
fi

ln -sf "$environment_file" /var/www/html/.env.production

mkdir -p \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/cache/locks \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache

php artisan package:discover --ansi
php artisan optimize

exec "$@"

