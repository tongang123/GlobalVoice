#!/usr/bin/env bash
set -e

PORT="${PORT:-8080}"

# Safe defaults if deployed as a standalone Render Web Service without manual env vars
export APP_ENV="${APP_ENV:-production}"
export APP_DEBUG="${APP_DEBUG:-false}"
export LOG_CHANNEL="${LOG_CHANNEL:-stderr}"
export CACHE_STORE="${CACHE_STORE:-file}"
export SESSION_DRIVER="${SESSION_DRIVER:-file}"
export DB_CONNECTION="${DB_CONNECTION:-pgsql}"
export DB_SSLMODE="${DB_SSLMODE:-require}"
export TRANSLATION_PROVIDER="${TRANSLATION_PROVIDER:-free}"
export FRONTEND_URL="${FRONTEND_URL:-https://globalvoice-jade.vercel.app,https://globalvoice-tongang123.vercel.app}"

# Ensure APP_KEY is a valid 32-byte AES-256-CBC key (prevents 500 errors if Render APP_KEY is blank or malformed)
export APP_KEY="$(php -r '
$k = getenv("APP_KEY") ?: "";
if (str_starts_with($k, "base64:")) {
    $decoded = base64_decode(substr($k, 7), true);
    if ($decoded !== false && strlen($decoded) === 32) {
        echo $k;
        exit(0);
    }
} elseif (strlen($k) === 32) {
    echo $k;
    exit(0);
}
if ($k !== "") {
    fwrite(STDERR, "WARNING: APP_KEY is not a valid 32-byte Laravel key; deriving a deterministic 32-byte base64 key.\n");
    echo "base64:" . base64_encode(hash("sha256", $k, true));
} else {
    echo "base64:" . base64_encode(random_bytes(32));
}
')"

# Configure Apache to listen on Render's dynamic $PORT (idempotent across restarts)
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

mkdir -p /var/www/html/storage/framework/cache/data \
  /var/www/html/storage/framework/sessions \
  /var/www/html/storage/framework/views \
  /var/www/html/storage/logs \
  /var/www/html/bootstrap/cache

if [ "${DB_CONNECTION}" = "pgsql" ] && [ -z "${DATABASE_URL:-}" ] && [ -z "${DB_URL:-}" ] && [ -z "${DB_HOST:-}" ]; then
  echo "ERROR: DB_CONNECTION=pgsql requires DATABASE_URL (or DB_URL/DB_HOST) to be set in Render Environment variables." >&2
  exit 1
fi

php artisan config:clear
php artisan config:cache
php artisan route:cache

# Run database migrations over the direct PostgreSQL connection and seed the Admin account safely (idempotent)
php artisan migrate --database=pgsql_direct --force
php artisan db:seed --class=AdminUserSeeder --force

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

exec apache2-foreground
