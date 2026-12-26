FROM php:8.2-apache

# Install system dependencies and PHP extensions not already built into php:8.2-apache
# (pdo, pdo_sqlite, dom, xml, fileinfo, openssl, and curl are already compiled into php:8.2-apache)
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libpq-dev \
    libzip-dev \
    libonig-dev \
    && docker-php-ext-install pdo_pgsql zip mbstring \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Allow 5 MB document uploads and multi-batch translation timeouts on Render
RUN printf "upload_max_filesize=8M\npost_max_size=10M\nmax_execution_time=120\n" > /usr/local/etc/php/conf.d/uploads.ini

# Configure Apache DocumentRoot to Laravel's public/ directory with AllowOverride All for .htaccess routing
RUN cat <<'EOF' > /etc/apache2/sites-available/000-default.conf
<VirtualHost *:80>
    DocumentRoot /var/www/html/public

    <Directory /var/www/html/public>
        Options Indexes FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/error.log
    CustomLog ${APACHE_LOG_DIR}/access.log combined
</VirtualHost>
EOF

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts

COPY . .

RUN mkdir -p /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache \
    && composer dump-autoload --optimize --no-dev \
    && sed -i 's/\r$//' /var/www/html/docker/entrypoint.sh \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod +x /var/www/html/docker/entrypoint.sh

EXPOSE 8080

ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
