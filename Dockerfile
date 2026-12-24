FROM php:8.3-cli

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libsqlite3-dev libpq-dev libzip-dev \
    && docker-php-ext-install pdo pdo_sqlite pdo_mysql pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

RUN { \
        echo "upload_max_filesize=20M"; \
        echo "post_max_size=25M"; \
        echo "memory_limit=256M"; \
        echo "max_execution_time=60"; \
    } > /usr/local/etc/php/conf.d/wms.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

COPY . .

RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private database \
    && chmod -R 775 storage bootstrap/cache database \
    && chmod +x docker/start.sh

ENV APP_ENV=production \
    APP_DEBUG=false \
    DB_CONNECTION=sqlite \
    SESSION_DRIVER=file \
    SESSION_SECURE_COOKIE=true \
    CACHE_STORE=file \
    PORT=8000

EXPOSE 8000

CMD ["./docker/start.sh"]
