# syntax=docker/dockerfile:1

# Semua image dikunci dengan tag versi + digest. Tag bisa dipindah oleh
# pemiliknya, digest tidak; build hari ini dan bulan depan memakai byte yang sama.
# Update dilakukan sengaja: ganti tag + digest, build, lalu scan ulang dengan Trivy.

# Binary Composer saja, hanya dipakai di stage build.
FROM composer:2.10.3@sha256:2cf275428757e5435a667bfc0d038b14520ca02be2b1b70d44a05c8c19e2de48 AS composer

# ---------------------------------------------------------------------------
# base: FrankenPHP (Caddy + PHP 8.3) varian Alpine (jauh lebih kecil dan
# jauh lebih sedikit paket OS dibanding varian Debian bookworm sebelumnya).
# ---------------------------------------------------------------------------
FROM dunglas/frankenphp:1.14.2-php8.3-alpine@sha256:d30cba75fe7e66b0e8b69c7b3b73b72d97d109f89a3bd4ba9ddcedac9a54e487 AS base

RUN install-php-extensions \
        pdo_mysql \
        intl \
        zip \
        opcache \
        pcntl \
    # Tambalan keamanan paket Alpine yang sudah rilis tapi belum masuk image dasar.
    && apk upgrade --no-cache

# ---------------------------------------------------------------------------
# build: install dependency dan siapkan autoload. Composer tidak ikut ke image
# akhir, jadi runtime tidak punya alat untuk mengunduh/menjalankan paket baru.
# ---------------------------------------------------------------------------
FROM base AS build

COPY --from=composer /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Composer hanya berjalan sebagai root di stage build yang dibuang.
ENV COMPOSER_ALLOW_SUPERUSER=1

COPY composer.json composer.lock ./
RUN composer install \
        --no-dev \
        --no-scripts \
        --no-autoloader \
        --prefer-dist \
        --no-interaction \
        --no-progress

COPY . .

RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && php artisan package:discover --ansi \
    && chmod +x docker/entrypoint.sh \
    && mkdir -p storage/app/public storage/app/private \
        storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    # Pisahkan folder yang harus bisa ditulis. COPY --chown hanya mengubah
    # pemilik folder tujuan bila folder itu dibuat oleh COPY tersebut; kalau
    # sudah ada (milik root dari COPY kode), isinya berubah tapi foldernya tetap
    # root dan Laravel gagal menulis (tempnam di bootstrap/cache).
    && mkdir /writable \
    && mv storage /writable/storage \
    && mv bootstrap/cache /writable/cache

# ---------------------------------------------------------------------------
# runtime: image akhir, berjalan sebagai user non-root.
# ---------------------------------------------------------------------------
FROM base AS runtime

ARG APP_UID=10001
ARG APP_GID=10001

# User sistem tanpa password, tanpa home, tanpa shell login.
# setcap -r: buang capability NET_BIND_SERVICE dari binary FrankenPHP. Port
# 8000 dan 2019 di atas 1024 sehingga tidak perlu, dan tanpa ini container
# tetap bisa jalan dengan cap_drop: [ALL] di compose.
# /config/caddy dan /data/caddy adalah satu-satunya folder milik FrankenPHP
# yang perlu ditulis saat berjalan.
RUN addgroup -S -g ${APP_GID} app \
    && adduser -S -D -H -u ${APP_UID} -G app -s /sbin/nologin app \
    && setcap -r /usr/local/bin/frankenphp \
    && chown -R app:app /config/caddy /data/caddy

WORKDIR /app

# Kode aplikasi milik root: user app bisa membaca dan menjalankan, tapi tidak
# bisa mengubah kode (misalnya menanam webshell di public/).
COPY --from=build /app /app

# Hanya dua folder yang memang ditulis Laravel saat berjalan yang diberikan
# ke user app: storage (log, cache, session, view) dan bootstrap/cache
# (config:cache dan route:cache di entrypoint).
COPY --from=build --chown=app:app /writable/storage /app/storage
COPY --from=build --chown=app:app /writable/cache /app/bootstrap/cache

COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-app.ini
COPY docker/Caddyfile /etc/frankenphp/Caddyfile

# Secrets such as APP_KEY and DB_PASSWORD are supplied at runtime through
# environment variables; none are baked into the image.
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stdout

USER app:app

EXPOSE 8000

ENTRYPOINT ["docker/entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
