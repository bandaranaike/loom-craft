#!/bin/sh
set -eu

install_dependencies() {
    if [ "${INSTALL_DEPENDENCIES:-true}" = "true" ]; then
        composer install --no-interaction --prefer-dist --no-security-blocking
        CI=true pnpm install --config.confirmModulesPurge=false
    fi
}

install_dependencies

if [ -z "${APP_KEY:-}" ]; then
    key_file=storage/app/docker-app-key

    if [ ! -s "$key_file" ]; then
        php artisan key:generate --show > "$key_file"
    fi

    APP_KEY="$(cat "$key_file")"
    export APP_KEY
fi

php artisan storage:link --force

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force
fi

exec "$@"
