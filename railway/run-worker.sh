#!/usr/bin/env sh
set -eu

exec php artisan queue:work "${QUEUE_CONNECTION:-database}" \
  --sleep=3 \
  --tries=3 \
  --timeout=90 \
  --max-time=3600
