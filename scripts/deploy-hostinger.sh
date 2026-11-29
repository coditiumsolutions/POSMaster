#!/usr/bin/env bash
set -euo pipefail

DOMAIN_ROOT="${DOMAIN_ROOT:-/home/u627902364/domains/posmaster.coditium.com}"
BRANCH="${BRANCH:-main}"

cd "$DOMAIN_ROOT"

echo "==> Deploying POSMaster in $DOMAIN_ROOT"

# Keep production env and uploads; refresh tracked code from GitHub.
git fetch origin "$BRANCH"
git reset --hard "origin/$BRANCH"

# Hostinger PHP often disables proc_open; skip Composer scripts on the server.
if command -v composer >/dev/null 2>&1; then
  composer install --no-dev --optimize-autoloader --no-interaction --no-scripts || {
    echo "WARN: composer install failed; keeping existing vendor/"
  }
else
  echo "WARN: composer not found; using existing vendor/"
fi

# Make root img/ assets web-accessible (POS category/product fallbacks).
mkdir -p public/img
if [ -d img ]; then
  cp -a img/. public/img/
fi

# Publish Laravel public/ into Hostinger document root, preserving uploads.
mkdir -p public_html/uploads
if command -v rsync >/dev/null 2>&1; then
  rsync -a --delete \
    --exclude 'uploads/' \
    --exclude '.user.ini' \
    public/ public_html/
else
  # Fallback copy when rsync is unavailable.
  find public_html -mindepth 1 -maxdepth 1 ! -name uploads ! -name '.user.ini' -exec rm -rf {} +
  cp -a public/. public_html/
fi

# Restore uploads if wiped by fallback (rsync path keeps them).
mkdir -p public_html/uploads

php artisan migrate --force
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan cache:clear || true

echo "DEPLOY_OK $(git rev-parse --short HEAD)"
