#!/usr/bin/env bash
set -e

PORT="${PORT:-8080}"

# Safe defaults if deployed as a standalone Render Web Service without manual env vars
export APP_ENV="${APP_ENV:-production}"
export APP_DEBUG="${APP_DEBUG:-false}"
export LOG_CHANNEL="${LOG_CHANNEL:-stderr}"
export CACHE_STORE="${CACHE_STORE:-file}"
export SESSION_DRIVER="${SESSION_DRIVER:-file}"
export DB_CONNECTION="${DB_CONNECTION:-sqlite}"
export TRANSLATION_PROVIDER="${TRANSLATION_PROVIDER:-free}"
export FRONTEND_URL="${FRONTEND_URL:-https://globalvoice-jade.vercel.app,https://globalvoice-tongang123.vercel.app}"

if [ -z "${APP_KEY:-}" ]; then
  export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
fi

# Configure Apache to listen on Render's dynamic $PORT (idempotent across restarts)
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

mkdir -p /var/www/html/storage/framework/cache/data \
  /var/www/html/storage/framework/sessions \
  /var/www/html/storage/framework/views \
  /var/www/html/storage/logs \
  /var/www/html/bootstrap/cache

if [ "${DB_CONNECTION}" = "sqlite" ]; then
  export DB_DATABASE="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
  mkdir -p "$(dirname "${DB_DATABASE}")"
  touch "${DB_DATABASE}"
  chown -R www-data:www-data "$(dirname "${DB_DATABASE}")"
fi

php artisan config:clear
php artisan config:cache
php artisan route:cache

# Run database migrations and seed the Admin account safely (idempotent)
php artisan migrate --force
php artisan db:seed --class=AdminUserSeeder --force

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
if [ "${DB_CONNECTION}" = "sqlite" ]; then
  chown -R www-data:www-data "$(dirname "${DB_DATABASE}")"
fi

exec apache2-foreground
