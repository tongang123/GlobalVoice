#!/usr/bin/env bash
set -e

PORT="${PORT:-8080}"

# Configure Apache to listen on Render's dynamic $PORT (idempotent across restarts)
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

mkdir -p /var/www/html/storage/framework/cache/data \
  /var/www/html/storage/framework/sessions \
  /var/www/html/storage/framework/views \
  /var/www/html/storage/logs \
  /var/www/html/bootstrap/cache

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
  DB_FILE="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
  mkdir -p "$(dirname "${DB_FILE}")"
  touch "${DB_FILE}"
  chown -R www-data:www-data "$(dirname "${DB_FILE}")"
fi

php artisan config:clear
php artisan config:cache
php artisan route:cache

# Run database migrations and seed the Admin account safely (idempotent)
php artisan migrate --force
php artisan db:seed --class=AdminUserSeeder --force

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
  chown -R www-data:www-data "$(dirname "${DB_DATABASE:-/var/www/html/database/database.sqlite}")"
fi

exec apache2-foreground
