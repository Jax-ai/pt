#!/usr/bin/env bash
# Convenience wrapper: test, push main, then pull + build on the server (GCE "wordpress", /var/www/pt).
# Equivalent to SSHing in and running:  cd /var/www/pt && sudo git pull origin main && sudo ./deploy-server.sh
set -euo pipefail
cd "$(dirname "$0")"

if ! git diff --quiet HEAD; then
  echo "Uncommitted changes — commit them first (only committed code gets deployed)." >&2
  exit 1
fi

php artisan test
git push origin main
gcloud compute ssh wordpress --zone africa-south1-a \
  --command 'cd /var/www/pt && sudo git pull --ff-only origin main && sudo ./deploy-server.sh'
