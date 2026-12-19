# ==========================================
# Stage 1: Base PHP + FrankenPHP (Alpine, pinned version)
# ==========================================
FROM dunglas/frankenphp:1.4.2-php8.3-alpine AS base

RUN apk upgrade --no-cache \
    && install-php-extensions \
        pdo_mysql \
        bcmath \
        intl \
        zip \
        opcache \
    && rm -rf /var/cache/apk/*

WORKDIR /app

# ==========================================
# Stage 2: Install Composer dependencies (tidak terbawa ke runtime)
# ==========================================
FROM base AS builder

COPY --from=composer:2.8.12 /usr/bin/composer /usr/bin/composer

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
RUN composer dump-autoload --optimize --no-dev

# ==========================================
# Stage 3: Final Runtime Image (non-root www-data)
# ==========================================
FROM base AS runner

# Salin hasil build dengan kepemilikan langsung ke www-data
COPY --chown=www-data:www-data --from=builder /app /app

# Salin konfigurasi Caddyfile dan entrypoint dengan izin tepat
COPY --chown=www-data:www-data Caddyfile /etc/caddy/Caddyfile
COPY --chown=www-data:www-data entrypoint.sh /usr/local/bin/entrypoint.sh

# Pastikan direktori tulis Laravel & Caddy tersedia dan dimiliki www-data
RUN chmod +x /usr/local/bin/entrypoint.sh \
    && mkdir -p /data/caddy /config/caddy \
        /app/storage/framework/cache/data \
        /app/storage/framework/sessions \
        /app/storage/framework/views \
        /app/storage/logs \
        /app/bootstrap/cache \
    && chown -R www-data:www-data /data/caddy /config/caddy \
        /app/storage /app/bootstrap/cache

# Jalankan container sebagai user non-root
USER www-data

ENV SERVER_NAME=":8000"
EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
    CMD php -r "exit(@file_get_contents('http://127.0.0.1:8000/health') === false ? 1 : 0);"

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
