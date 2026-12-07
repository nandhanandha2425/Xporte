# Marketplace PHP runtime. Base images are pinned by digest; evidence lives in docs/dependencies.md.
# Targets:
#   base – PHP 8.4 + extensions + document/image moderation tool chain (shared by every PHP service)
#   dev  – base + sockets for the test toolchain, pcov (opt-in code coverage), and development php.ini
#   browser-test – dev + Node and the pinned Playwright Chromium headless shell
ARG PHP_IMAGE=php:8.4.28-cli-trixie@sha256:150f2510d8d74a01a9dffa2fcaf1ec59050b9b8d6cf5c29ffa32b668f4fa0f01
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

FROM ${PHP_IMAGE} AS base

# PHP extensions are compiled from PHP's own source tree (docker-php-ext-install). The moderation tools come from
# Debian trixie's signed repositories: OCR (tesseract), QR/barcodes (zbarimg), PDF text and rendering (poppler),
# metadata stripping (exiftool, qpdf). OPcache is already part of the base image.
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        libfreetype-dev libicu-dev libjpeg62-turbo-dev libpng-dev libpq-dev libwebp-dev libzip-dev \
        git unzip \
        tesseract-ocr tesseract-ocr-eng zbar-tools poppler-utils libimage-exiftool-perl qpdf; \
    docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp; \
    docker-php-ext-install -j"$(nproc)" bcmath exif gd intl pcntl pdo_pgsql zip; \
    install -d -m 2770 -o 0 -g 10001 /spool; \
    php -r 'exit(extension_loaded("Zend OPcache") ? 0 : 1);'; \
    rm -rf /var/lib/apt/lists/* /tmp/*

COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer
COPY docker/php/conf.d/app.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /app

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
