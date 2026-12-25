#!/usr/bin/env bash
# IMS one-shot installer for Linux servers. Re-runnable (idempotent).
#   bin/install.sh                       interactive
#   IMS_DB_PASSWORD=secret bin/install.sh --company="My Institute" --owner-name=Owner --owner-email=me@example.com --owner-password=...
# Env: IMS_DB_CONNECTION (pgsql | mariadb | mysql) IMS_DB_HOST IMS_DB_PORT IMS_DB_DATABASE IMS_DB_USERNAME IMS_DB_PASSWORD, IMS_SKIP_NPM=1 to skip the asset build.
set -euo pipefail
cd "$(dirname "$0")/.."

command -v php >/dev/null || { echo "PHP 8.3+ is required"; exit 1; }
command -v composer >/dev/null || { echo "Composer is required"; exit 1; }

[ -f .env ] || cp .env.example .env

echo "==> PHP dependencies"
composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev

if [ "${IMS_SKIP_NPM:-0}" != "1" ] && command -v npm >/dev/null; then
  echo "==> Front-end build (offline bundle, no CDN)"
  npm ci --no-audit --no-fund
  npm run build
fi

ARGS=()
[ -n "${IMS_DB_CONNECTION:-}" ] && ARGS+=("--db-connection=${IMS_DB_CONNECTION}")
[ -n "${IMS_DB_HOST:-}" ] && ARGS+=("--db-host=${IMS_DB_HOST}")
[ -n "${IMS_DB_PORT:-}" ] && ARGS+=("--db-port=${IMS_DB_PORT}")
[ -n "${IMS_DB_DATABASE:-}" ] && ARGS+=("--db-database=${IMS_DB_DATABASE}")
[ -n "${IMS_DB_USERNAME:-}" ] && ARGS+=("--db-username=${IMS_DB_USERNAME}")
[ -n "${IMS_DB_PASSWORD:-}" ] && ARGS+=("--db-password=${IMS_DB_PASSWORD}")

echo "==> IMS install"
php artisan ims:install "${ARGS[@]}" "$@"

php artisan optimize

cat <<'TXT'
==> Done. Remaining server setup:
  * queue worker:   php artisan queue:work --tries=3   (supervisor/systemd)
  * scheduler cron: * * * * * cd /path/to/ims && php artisan schedule:run >> /dev/null 2>&1
TXT
