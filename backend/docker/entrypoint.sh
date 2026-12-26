#!/usr/bin/env bash
set -e

PORT="${PORT:-8080}"

# Configure Apache to listen on Render's dynamic $PORT (idempotent across restarts)
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

php artisan config:clear
php artisan config:cache
php artisan route:cache

# Run database migrations and seed the Admin account safely (idempotent)
php artisan migrate --force
php artisan db:seed --class=AdminUserSeeder --force

exec apache2-foreground
