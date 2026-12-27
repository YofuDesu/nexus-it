FROM node:22-bookworm-slim AS ui
WORKDIR /ui
COPY frontend/package*.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
RUN npm run build -- --assetsDir static

FROM php:8.5-apache-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends libicu-dev libzip-dev unzip \
    && docker-php-ext-install -j2 pdo_mysql bcmath intl zip \
    && a2enmod rewrite headers remoteip \
    && rm -rf /var/lib/apt/lists/* \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'expose_php=Off\ndisplay_errors=Off\nlog_errors=On\nmemory_limit=128M\n' > "$PHP_INI_DIR/conf.d/nexus.ini"
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/html
COPY backend/ ./
RUN mkdir -p bootstrap/cache storage/logs storage/app/private \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --prefer-dist --no-scripts --optimize-autoloader \
    && composer check-platform-reqs --no-dev \
    && chown -R www-data:www-data storage bootstrap/cache
COPY --from=ui /ui/dist/ ./public/
COPY deploy/railway/apache.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/railway/launch.sh /usr/local/bin/nexus-launch
RUN chmod 755 /usr/local/bin/nexus-launch
CMD ["nexus-launch", "serve"]
