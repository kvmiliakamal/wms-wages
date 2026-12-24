#!/usr/bin/env sh
set -e

export PORT="${PORT:-8000}"

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private database

# If a persistent cloud volume is mounted at /data (Railway Volume or Render Disk),
# automatically store both SQLite and uploaded private photos there so data survives redeploys.
if [ -d "/data" ] && [ -w "/data" ]; then
  mkdir -p /data/private
  export WMS_PRIVATE_STORAGE="${WMS_PRIVATE_STORAGE:-/data/private}"
  if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ] && [ -z "${DB_DATABASE:-}" ]; then
    export DB_DATABASE="/data/database.sqlite"
  fi
fi

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
  DB_PATH="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
  mkdir -p "$(dirname "$DB_PATH")"
  [ -f "$DB_PATH" ] || touch "$DB_PATH"
fi

if [ -z "${APP_KEY:-}" ]; then
  echo "ERROR: APP_KEY environment variable is not set." >&2
  exit 1
fi

case "$APP_KEY" in
  base64:*) ;;
  *)
    APP_KEY="base64:$(php -r 'echo base64_encode(hash("sha256", getenv("APP_KEY"), true));')"
    export APP_KEY
    ;;
esac

# Configure Apache to listen on $PORT
printf "Listen %s\n" "$PORT" > /etc/apache2/ports.conf

php artisan migrate --force
php artisan wms:ensure-admin
php artisan config:cache
php artisan route:cache
php artisan view:cache

chown -R www-data:www-data storage bootstrap/cache database
if [ -d "/data" ] && [ -w "/data" ]; then
  chown -R www-data:www-data /data
fi

exec apache2-foreground
