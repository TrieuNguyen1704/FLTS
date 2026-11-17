FROM composer:2 AS dependencies
WORKDIR /app
COPY . .
RUN composer install --no-interaction --prefer-dist --no-progress

FROM php:8.4-cli
RUN apt-get update && apt-get install -y --no-install-recommends libzip-dev libicu-dev libxml2-dev libsqlite3-dev libonig-dev \
    libpng-dev libjpeg62-turbo-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo_mysql pdo_sqlite mbstring xml intl zip gd \
    && rm -rf /var/lib/apt/lists/*
# Default PHP upload limits; the start command rewrites them from DOCUMENT_MAX_MB (config/documents.php)
# so PHP, Laravel validation and Nginx always agree. post_max_size adds 1 MB for multipart overhead.
RUN { echo 'upload_max_filesize=50M'; echo 'post_max_size=51M'; } > /usr/local/etc/php/conf.d/uploads.ini
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY --from=dependencies /app/vendor ./vendor
COPY . .
RUN mkdir -p storage/app/documents storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache \
    && composer dump-autoload --optimize
EXPOSE 8000
# Demo startup is self-contained: wait for MySQL readiness, run migrations and idempotent seed data before the API accepts requests.
CMD ["sh", "-c", "MB=${DOCUMENT_MAX_MB:-50}; printf 'upload_max_filesize=%sM\\npost_max_size=%sM\\n' \"$MB\" \"$((MB + 1))\" > /usr/local/etc/php/conf.d/uploads.ini; until php -r \"new PDO('mysql:host='.getenv('DB_HOST').';port='.getenv('DB_PORT', 3306), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));\" >/dev/null 2>&1; do echo 'Waiting for database...'; sleep 1; done && php artisan migrate --force && php artisan db:seed --force --class='Database\\Seeders\\DatabaseSeeder' && php artisan serve --host=0.0.0.0 --port=8000"]
