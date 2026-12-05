#!/usr/bin/env bash
# Convenience wrapper: test, push main, then pull + build on the server (/var/www/pt).
# Equivalent to SSHing in and running:  cd /var/www/pt && sudo git pull origin main && sudo ./deploy-server.sh
# The server is reached over SSH at PT_DEPLOY_SSH ([user@]host, default the app server's IP 34.1.215.87).
set -euo pipefail
cd "$(dirname "$0")"

if ! git diff --quiet HEAD; then
  echo "Uncommitted changes — commit them first (only committed code gets deployed)." >&2
  exit 1
fi

php artisan test
git push origin main
ssh "${PT_DEPLOY_SSH:-34.1.215.87}" 'cd /var/www/pt && sudo git pull --ff-only origin main && sudo ./deploy-server.sh'
