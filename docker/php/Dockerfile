# Marketplace PHP runtime. Base images are pinned by digest; evidence lives in docs/dependencies.md.
# Targets:
#   office-renderer – isolated LibreOffice conversion daemon (network_mode: none)
#   runtime-base    – PHP 8.4 + extensions + moderation tool chain (no git/composer)
#   base            – runtime-base + git + composer (dev & dependency builds)
#   dev             – base + sockets, pcov, and development php.ini
#   browser-test    – dev + Node and the pinned Playwright Chromium headless shell
#   prod            – Apache + compiled Vite assets, no-dev vendor, production php.ini, non-root user
ARG PHP_IMAGE=php:8.4.28-cli-trixie@sha256:150f2510d8d74a01a9dffa2fcaf1ec59050b9b8d6cf5c29ffa32b668f4fa0f01
ARG PHP_APACHE_IMAGE=php:8.4.28-apache-trixie@sha256:95c1a1dfaaffef4bcfee563838c50620457a3c00196c4bf5ddb66934d707fea2
ARG COMPOSER_IMAGE=composer:2.11.3@sha256:5b2137f112f939a92788ceb5e55f54859d9dbf467a44037cf7760bdda949f365
ARG NODE_IMAGE=node:26.14.0-trixie-slim@sha256:0266f6c9d930c7e62881a56f737231ea23fc02b0e96703da0784a09032f71389

FROM ${COMPOSER_IMAGE} AS composer-bin
FROM ${NODE_IMAGE} AS node-bin

FROM ${PHP_IMAGE} AS office-renderer

ARG LIBREOFFICE_VERSION=4:26.8.3.1-0+deb13u1
RUN set -eux; \
    apt-get update; \
    set -- "libreoffice-writer-nogui=${LIBREOFFICE_VERSION}" "libreoffice-calc-nogui=${LIBREOFFICE_VERSION}" fonts-liberation2; \
    apt-get --simulate install --no-install-recommends "$@"; \
    apt-get install -y --no-install-recommends "$@"; \
    rm -rf /var/lib/apt/lists/*; \
    install -d -m 2770 -o 0 -g 10001 /spool
COPY --chmod=755 docker/office/render.sh /usr/local/bin/marketplace-office-render
USER 10001:10001
ENTRYPOINT ["/usr/local/bin/marketplace-office-render"]

FROM ${PHP_IMAGE} AS runtime-base

# PHP extensions are compiled from PHP's own source tree (docker-php-ext-install). The moderation tools come from
# Debian trixie's signed repositories: OCR (tesseract), QR/barcodes (zbarimg), PDF text and rendering (poppler),
# metadata stripping (exiftool, qpdf). OPcache is already part of the base image.
COPY docker/php/install-runtime.sh /tmp/marketplace-install-runtime.sh
RUN sh /tmp/marketplace-install-runtime.sh

COPY docker/php/conf.d/app.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /app

FROM runtime-base AS base

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends git unzip; \
    rm -rf /var/lib/apt/lists/* /tmp/*

COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer

FROM base AS dev

# pcov 1.0.12 from PECL, verified against the checksum recorded in docs/dependencies.md before it is built.
ARG PCOV_VERSION=1.0.12
ARG PCOV_SHA256=23255c8c9335a9636ccb743f5302436a97a582a0bbde9869485be911bbc15da8
RUN set -eux; \
    docker-php-ext-install -j"$(nproc)" sockets; \
    curl -fsSL "https://pecl.php.net/get/pcov-${PCOV_VERSION}.tgz" -o /tmp/pcov.tgz; \
    echo "${PCOV_SHA256}  /tmp/pcov.tgz" | sha256sum -c -; \
    pecl install /tmp/pcov.tgz; \
    docker-php-ext-enable pcov; \
    cp /usr/local/etc/php/php.ini-development /usr/local/etc/php/php.ini; \
    rm -rf /tmp/pcov.tgz /tmp/pear

COPY docker/php/conf.d/dev.ini /usr/local/etc/php/conf.d/zz-dev.ini

FROM dev AS browser-test

ARG TARGETARCH
ARG CHROMIUM_VERSION=159.0.8154.6
ARG CHROMIUM_REVISION=1255
ARG CHROMIUM_AMD64_SHA256=77a6442fd3c8acd3bef9e1067fc26f5ef464277d22f0e8cb58dc3e4077a3e458
ARG CHROMIUM_ARM64_SHA256=e1262e9f4f244c441dcb54aa0e9abe4cf7b266ab02dc666fd975bd55aba9b3dc
ENV PLAYWRIGHT_BROWSERS_PATH=/opt/playwright

COPY --from=node-bin /usr/local/bin/node /usr/local/bin/node
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        fonts-liberation2 libasound2t64 libatk-bridge2.0-0t64 libatk1.0-0t64 libatspi2.0-0t64 \
        libcairo2 libcups2t64 libdbus-1-3 libgbm1 libglib2.0-0t64 libnspr4 libnss3 libpango-1.0-0 \
        libx11-6 libxcb1 libxcomposite1 libxdamage1 libxext6 libxfixes3 libxkbcommon0 libxrandr2; \
    rm -rf /var/lib/apt/lists/*
RUN set -eux; \
    case "$TARGETARCH" in \
        amd64) chrome_platform=linux64; chrome_sha="$CHROMIUM_AMD64_SHA256" ;; \
        arm64) chrome_platform=linux-arm64; chrome_sha="$CHROMIUM_ARM64_SHA256" ;; \
        *) echo "Unsupported Chromium architecture: $TARGETARCH" >&2; exit 1 ;; \
    esac; \
    chrome_dir="${PLAYWRIGHT_BROWSERS_PATH}/chromium_headless_shell-${CHROMIUM_REVISION}"; \
    curl -fsSL --retry 2 "https://storage.googleapis.com/chrome-for-testing-public/${CHROMIUM_VERSION}/${chrome_platform}/chrome-headless-shell-${chrome_platform}.zip" -o /tmp/chromium.zip; \
    echo "${chrome_sha}  /tmp/chromium.zip" | sha256sum -c -; \
    mkdir -p "$chrome_dir"; \
    unzip -q /tmp/chromium.zip -d "$chrome_dir"; \
    "$chrome_dir/chrome-headless-shell-${chrome_platform}/chrome-headless-shell" --version; \
    touch "$chrome_dir/INSTALLATION_COMPLETE"; \
    node --version; \
    rm /tmp/chromium.zip

FROM base AS prod-vendor

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY public ./public
COPY resources ./resources
COPY routes ./routes
COPY artisan ./
RUN set -eux; \
    composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts; \
    mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/testing storage/framework/views storage/logs bootstrap/cache; \
    DB_CONNECTION=mariadb php artisan package:discover --ansi; \
    DB_CONNECTION=mariadb php artisan filament:assets; \
    rm -rf /root/.composer /tmp/*

FROM ${NODE_IMAGE} AS prod-assets

WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
RUN npm ci --ignore-scripts --no-audit --no-fund
COPY assets ./assets
COPY resources ./resources
COPY public ./public
COPY --from=prod-vendor /app/vendor/laravel/framework/src/Illuminate/Pagination/resources/views ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views
RUN npm run build

FROM ${PHP_APACHE_IMAGE} AS prod

COPY docker/php/install-runtime.sh /tmp/marketplace-install-runtime.sh
RUN set -eux; \
    sh /tmp/marketplace-install-runtime.sh; \
    cp /usr/local/etc/php/php.ini-production /usr/local/etc/php/php.ini; \
    a2dissite 000-default; \
    a2disconf other-vhosts-access-log; \
    a2enmod rewrite; \
    sed -i 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf
RUN a2dismod -f deflate && a2enmod brotli filter
COPY docker/php/marketplace.apache.conf /etc/apache2/sites-enabled/marketplace.conf
COPY docker/php/conf.d/app.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/conf.d/prod.ini /usr/local/etc/php/conf.d/zz-prod.ini
COPY --from=prod-vendor --chown=root:root /app /app
COPY --from=prod-assets --chown=root:root /app/public/build /app/public/build
COPY NOTICE /app/NOTICE
COPY --chmod=0755 docker/php/render-start.sh /usr/local/bin/render-start
COPY docker/php/render-router.php /usr/local/share/render-router.php
COPY docs/lgpl-source-offer.md /app/docs/lgpl-source-offer.md
RUN set -eux; \
    ln -snf ../storage/app/public /app/public/storage; \
    chown -R 33:33 /app/storage /app/bootstrap/cache; \
    chmod -R 0750 /app/storage /app/bootstrap/cache

USER 33:33
EXPOSE 8080
CMD ["apache2-foreground"]
