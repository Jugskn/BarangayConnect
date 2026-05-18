#!/usr/bin/env sh
# One-off Railway release command — run manually after first deploy only.
#
# Railway dashboard → App service → Settings → Deploy → Custom Start Command
# is NOT where this runs. Use ONE of:
#
#   A) Railway CLI (recommended):
#      railway run --service <app-service-name> sh railway/release-seed.sh
#
#   B) One-off shell in Railway dashboard (App service → Shell):
#      sh railway/release-seed.sh
#
#   C) Temporary variable on App service, then redeploy once:
#      RUN_DATABASE_SEED=true
#      (init-app.sh will seed when this is set; remove the variable afterward)
#
# Do NOT enable RUN_DATABASE_SEED on every deploy — it re-runs demo seed data.

set -eu

echo "Running database seed (roles, demo users, document types)..."
php artisan db:seed --force
echo "Seed complete. Change default passwords before going live."
