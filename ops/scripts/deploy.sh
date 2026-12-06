#!/usr/bin/env bash
# SkyGo zero-downtime deploy sketch (expand/contract migrations).
#
#   Expand + contract contract:
#     * every migration must run while the OLD release still serves —
#       expand only (new columns nullable/with defaults, new tables,
#       new indexes CONCURRENT-safe under MariaDB ALGORITHM=INPLACE)
#     * destructive/contract changes (drops, renames, NOT NULL without
#       default) ship in the FOLLOWING release after code stops using them
#
# Order:    pre-checks → read_only on → migrate → flip release → verify
#           → read_only off → announce.
# Usage:    ops/scripts/deploy.sh <release-tag>
set -euo pipefail

TAG="${1:?usage: deploy.sh <release-tag>}"
cd "$(dirname "$0")/../../apps/api"

echo "==> [1/7] pre-flight — branch/tag + queue draining state"
php artisan --version
php artisan tinker --execute="echo 'pending jobs: '.DB::table('jobs')->count().PHP_EOL;"

echo "==> [2/7] FEATURE_READ_ONLY write-freeze on"
sed -i 's/^FEATURE_READ_ONLY=.*/FEATURE_READ_ONLY=true/' .env
php artisan config:clear
grep -q '^FEATURE_READ_ONLY=true' .env

echo "==> [3/7] maintenance mode (artisan down --render is a UI concern; API keeps reads)"
php artisan down --secret="deploy-${TAG}" || true

echo "==> [4/7] pull ${TAG} + composer install (no-dev) + expand migrations"
git fetch --tags
git checkout "$TAG"
composer install --no-dev --optimize-autoloader
php artisan migrate --force

echo "==> [5/7] caches + queues"
php artisan config:cache
php artisan route:cache
php artisan event:cache
php artisan queue:restart   # workers pick up new code on next loop

echo "==> [6/7] verify — health + version + smoke"
php artisan up
curl -fsS http://127.0.0.1:8000/up || { echo "health check FAILED — roll back"; exit 1; }
curl -fsS -o /dev/null http://127.0.0.1:8000/api/v1/destinations \
  || { echo "API smoke FAILED — roll back"; exit 1; }

echo "==> [7/7] FEATURE_READ_ONLY off + Sentry release marker"
sed -i 's/^FEATURE_READ_ONLY=.*/FEATURE_READ_ONLY=false/' .env
php artisan config:clear
php artisan tinker --execute="echo 'release: ' . config('app.version', '$TAG') . PHP_EOL;"

echo "==> deployed ${TAG}. Rollback: git checkout <prev-tag> && migrate:rollback"
