# HostFlow worker image — runs bin/worker.php (job queue + scheduler).
# The web app itself stays on cPanel/shared hosting; only the worker runs here.
FROM php:8.3-cli-alpine

RUN apk add --no-cache \
        libzip-dev \
        icu-dev \
        oniguruma-dev \
        curl-dev \
        mysql-client \
    && docker-php-ext-install -j$(nproc) pdo pdo_mysql curl mbstring zip intl \
    && apk del curl-dev

# Composer (for production dependencies)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Install dependencies first for layer caching
COPY composer.json composer.lock* ./
RUN composer install --no-dev --optimize-autoloader --no-interaction

# Application code
COPY app ./app
COPY bin ./bin
COPY config ./config
COPY database ./database
COPY cron ./cron
COPY public ./public
COPY VERSION ./VERSION

# Writable storage (Fly volume or ephemeral)
RUN mkdir -p storage/cache storage/logs storage/backups storage/uploads \
    && chmod -R 0775 storage

# .env is provided via Fly secrets / mounted volume — never baked into the image.
ENV APP_ENV=production

CMD ["php", "bin/worker.php"]
