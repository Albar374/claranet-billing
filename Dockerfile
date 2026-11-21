# ============================================================================
#  skynet-billing — image Docker untuk aplikasi RGL Billing (Laravel 12 / PHP 8.2)
#  Fork SATU PERUSAHAAN (single-company). Build context = ./billing (salinan
#  source di dalam folder ini; self-contained). File konfigurasi runtime
#  (php.ini, entrypoint, nginx.conf) berada di folder skynet-billing dan
#  di-MOUNT saat runtime (lihat docker-compose.yml).
# ============================================================================

# ---- Stage 1: build aset front-end (Vite + Tailwind) -----------------------
FROM node:20-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json vite.config.js tailwind.config.js ./
RUN npm ci
COPY resources ./resources
COPY public ./public
RUN npm run build

# ---- Stage 2: runtime PHP-FPM (target: runtime) ----------------------------
# Versi PHP DIPIN ke patch yang menambal PHP2Shell (CVE-2026-109618/109619).
FROM php:8.2.35-fpm-bookworm AS runtime

RUN php -r 'exit(version_compare(PHP_VERSION, "8.2.35", ">=") ? 0 : 1);' \
    || (echo "PHP $(php -r 'echo PHP_VERSION;') rentan PHP2Shell — butuh >= 8.2.35" >&2; exit 1)

# Ekstensi app: pdo_mysql bcmath zip gd intl sockets(telnet OLT) snmp(monitoring)
#               exif pcntl(queue) opcache redis
RUN apt-get update && apt-get install -y --no-install-recommends \
      git unzip libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
      libonig-dev libicu-dev libsnmp-dev snmp \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql bcmath zip gd intl sockets snmp exif pcntl opcache \
 && pecl install redis && docker-php-ext-enable redis \
 && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

# Salin HANYA yang dibutuhkan runtime (TANPA node_modules/vendor/.env/storage/.git)
COPY artisan composer.json composer.lock ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY public ./public
COPY resources ./resources
COPY routes ./routes

RUN composer install --no-dev --no-scripts --optimize-autoloader --no-interaction

# Buang manifest cache dev (mis. laravel/pail) agar tak memicu "Class not found".
RUN rm -f bootstrap/cache/packages.php bootstrap/cache/services.php \
          bootstrap/cache/config.php bootstrap/cache/routes-*.php

COPY --from=assets /app/public/build ./public/build

RUN mkdir -p \
      storage/app/public \
      storage/app/private \
      storage/framework/cache/data \
      storage/framework/sessions \
      storage/framework/views \
      storage/logs \
      bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache \
 && chmod -R 775 storage bootstrap/cache

EXPOSE 9000
ENTRYPOINT ["sh", "/usr/local/bin/entrypoint"]
CMD ["php-fpm"]

# ---- Stage 3: web (nginx) dgn aset statis ter-bake (target: web) -----------
FROM nginx:1.27-alpine AS web
COPY public /var/www/public
COPY --from=assets /app/public/build /var/www/public/build
