#!/usr/bin/env bash
# Runs ON THE SERVER after pulling. Usage (from /var/www/pt):
#   sudo git pull origin main && sudo ./deploy-server.sh
# .env and storage/ (photos, scans, logs) are gitignored, so pulls never touch them.
set -euo pipefail
cd "$(dirname "$0")"
[ "$(id -u)" -eq 0 ] || { echo "Run with sudo"; exit 1; }

www() { sudo -u www-data "$@"; }   # www-data home (/var/www) is not writable, hence npm --cache

chown -R www-data:www-data .
www php artisan down --retry=15 || true
trap 'www php artisan up' EXIT

www composer install --no-dev --optimize-autoloader --no-interaction --quiet
www npm ci --cache /tmp/npm-cache-pt --no-audit --no-fund --loglevel=error
www npm run build --cache /tmp/npm-cache-pt
[ -f storage/oauth-private.key ] || www php artisan passport:keys   # OAuth signing keys for MCP sign-in (gitignored)
www php artisan optimize:clear >/dev/null   # before migrating: migrations and seeders must see the new code's config
www php artisan migrate --force
www php artisan db:seed --class=ExerciseSeeder --force
www php artisan config:cache
www php artisan view:cache
www php artisan event:cache
systemctl reload php8.5-fpm

echo "Deployed $(git rev-parse --short HEAD) → https://pt.jacquespienaar.com"
