FROM php:8.4-apache-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_mysql \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && a2enmod rewrite \
    && sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/rank-it/backend/public|' /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/rank-it
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY backend/composer.json backend/composer.lock backend/
RUN COMPOSER_ALLOW_SUPERUSER=1 composer --working-dir=backend install --no-dev --prefer-dist --no-interaction --optimize-autoloader

COPY backend/config/AppConfig.php backend/config/
COPY backend/dao backend/dao/
COPY backend/database/import.php backend/database/rank_it.sql backend/database/
COPY backend/middleware backend/middleware/
COPY backend/public backend/public/
COPY backend/routes backend/routes/
COPY backend/services backend/services/
COPY frontend frontend/
RUN install -d -m 0750 -o www-data -g www-data backend/logs

CMD ["sh", "-c", "php backend/database/import.php --schema-only && exec apache2-foreground"]
