#!/usr/bin/env sh
set -eu

php artisan config:cache
php artisan route:cache
php artisan view:cache

php artisan migrate --force

if [ "${RUN_DATABASE_SEED:-false}" = "true" ]; then
  php artisan db:seed --force
fi

if [ "${FILESYSTEM_PUBLIC_DRIVER:-local}" = "local" ]; then
  php artisan storage:link --force 2>/dev/null || php artisan storage:link
fi
