#!/usr/bin/env bash
# Deploys this app to pt.jacquespienaar.com (GCE "wordpress", /var/www/pt).
# Keeps the server's .env and storage/ (photos, scans, logs). Builds assets locally.
set -euo pipefail
ZONE=africa-south1-a
HOST=wordpress
cd "$(dirname "$0")"

php artisan test
npm run build
TMP=$(mktemp -d)
COPYFILE_DISABLE=1 tar --exclude=./vendor --exclude=./node_modules --exclude=./.git --exclude=./.env --exclude='./database/database.sqlite' \
  --exclude=./storage --exclude=./public/hot --exclude=./.phpunit.cache -czf "$TMP/pt.tgz" .
gcloud compute scp --zone "$ZONE" "$TMP/pt.tgz" "$HOST:/tmp/pt.tgz"
gcloud compute ssh "$HOST" --zone "$ZONE" --command 'set -e
cd /var/www/pt
sudo -u www-data php artisan down --retry=15 || true
sudo tar -xzf /tmp/pt.tgz -C /var/www/pt 2>/dev/null && rm /tmp/pt.tgz
sudo chown -R www-data:www-data /var/www/pt
sudo -u www-data composer install --no-dev --optimize-autoloader --no-interaction --quiet
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan db:seed --class=ExerciseSeeder --force
sudo -u www-data php artisan optimize:clear >/dev/null
sudo -u www-data php artisan config:cache && sudo -u www-data php artisan view:cache && sudo -u www-data php artisan event:cache
sudo systemctl reload php8.5-fpm
sudo -u www-data php artisan up'
rm -rf "$TMP"
echo "Deployed → https://pt.jacquespienaar.com"
