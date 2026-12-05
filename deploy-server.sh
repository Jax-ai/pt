#!/usr/bin/env bash
# Runs ON THE SERVER after pulling. Usage (from /var/www/pt):
#   sudo git pull origin main && sudo ./deploy-server.sh
# .env and storage/ (photos, scans, logs) are gitignored, so pulls never touch them.
set -euo pipefail
cd "$(dirname "$0")"
[ "$(id -u)" -eq 0 ] || { echo "Run with sudo"; exit 1; }

APP_USER=pt   # this site's php-fpm pool runs as "pt", so every file must belong to it
www() { sudo -u "$APP_USER" "$@"; }

chown -R "$APP_USER:$APP_USER" .
chmod -R a+rwX storage bootstrap/cache   # small private app: keep storage wide open, no permission puzzles
www php artisan down --retry=15 || true
trap 'www php artisan up' EXIT

www composer install --no-dev --optimize-autoloader --no-interaction --quiet
www npm ci --cache /tmp/npm-cache-pt --no-audit --no-fund --loglevel=error
www npm run build --cache /tmp/npm-cache-pt
[ -f storage/oauth-private.key ] || www php artisan passport:keys   # OAuth signing keys for MCP sign-in (gitignored)
chmod 600 storage/oauth-*.key   # the one exception: Passport refuses keys that others can read (500 on sign-in)
www php artisan optimize:clear >/dev/null   # before migrating: migrations and seeders must see the new code's config
www php artisan migrate --force
www php artisan db:seed --class=ExerciseSeeder --force
www php artisan config:cache
www php artisan view:cache
www php artisan event:cache
systemctl reload php8.5-fpm

echo "Deployed $(git rev-parse --short HEAD) → https://pt.jacquespienaar.com"
