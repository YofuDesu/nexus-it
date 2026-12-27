#!/bin/sh
set -eu
cd /var/www/html
: "${APP_KEY:?Missing production APP_KEY}" "${DB_PASSWORD:?Missing application DB password}"
: "${RAILWAY_PUBLIC_DOMAIN:?Generate the web domain first}" "${DB_HOST:?Missing private DB host}"
case "$DB_HOST" in *.railway.internal) ;; *) echo 'Use the Railway private MySQL hostname.' >&2; exit 1;; esac
case "$RAILWAY_PUBLIC_DOMAIN" in *.up.railway.app) ;; *) echo 'Expected Railway public domain.' >&2; exit 1;; esac
[ "${PORT:-8080}" = 8080 ] || { echo 'Set PORT=8080'; exit 1; }
[ -z "${DB_URL:-}" ] || { echo 'Remove DB_URL to avoid overriding the private MySQL settings.'; exit 1; }
export APP_ENV=production APP_DEBUG=false APP_NAME="Nexus IT"
export APP_URL="https://$RAILWAY_PUBLIC_DOMAIN" SANCTUM_STATEFUL_DOMAINS="$RAILWAY_PUBLIC_DOMAIN"
export DB_CONNECTION=mysql DB_PORT=3306 DB_USERNAME=nexus_app DB_DATABASE=nexus_production
export SESSION_DRIVER=database SESSION_COOKIE=nexus_prod_session SESSION_DOMAIN=null
export SESSION_ENCRYPT=true SESSION_LIFETIME=60 SESSION_SAME_SITE=lax SESSION_HTTP_ONLY=true SESSION_SECURE_COOKIE=true
export CACHE_STORE=database QUEUE_CONNECTION=sync LOG_CHANNEL=stderr LOG_LEVEL=warning MAIL_MAILER=log
php artisan package:discover --no-interaction
php artisan nexus:security-check --production
case "${1:-}" in
  migrate)
    php artisan migrate --force --no-interaction
    if [ "${NEXUS_SEED_REFERENCE_DATA:-false}" = true ]; then
      php artisan db:seed --class=DatabaseSeeder --force --no-interaction
    fi
    ;;
  serve)
    php artisan config:cache
    chown -R www-data:www-data bootstrap/cache storage
    chmod 640 bootstrap/cache/config.php
    printf 'Listen 8080\n' > /etc/apache2/ports.conf
    exec apache2-foreground
    ;;
  *) exit 2 ;;
esac
