#!/bin/sh

set -eu

encryption_key_file=/run/secrets/laravel_env_encryption_key
output_directory=/run/laravel-environment

if [ ! -r /var/www/html/.env.production.encrypted ]; then
    echo "Missing .env.production.encrypted." >&2
    exit 1
fi

if [ ! -r "$encryption_key_file" ]; then
    echo "Missing the Laravel environment encryption key secret." >&2
    exit 1
fi

mkdir -p "$output_directory"

LARAVEL_ENV_ENCRYPTION_KEY="$(tr -d '\r\n' < "$encryption_key_file")"
export LARAVEL_ENV_ENCRYPTION_KEY

php artisan env:decrypt \
    --env=production \
    --force \
    --no-interaction \
    --path="$output_directory" \
    --filename=.env.production

unset LARAVEL_ENV_ENCRYPTION_KEY

php /usr/local/bin/export-runtime-secrets \
    "$output_directory/.env.production" \
    "$output_directory"

chmod 0444 "$output_directory/.env.production"

exec tail -f /dev/null

