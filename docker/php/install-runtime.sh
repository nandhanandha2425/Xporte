#!/bin/sh
set -eux

apt-get update
apt-get install -y --no-install-recommends \
    libfreetype-dev libicu-dev libjpeg62-turbo-dev libpng-dev libpq-dev libwebp-dev libzip-dev \
    tesseract-ocr tesseract-ocr-eng zbar-tools poppler-utils libimage-exiftool-perl qpdf
docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp
# pcntl and pdo_pgsql are what the Docker deployment runs on. pdo_mysql is added so the same image can run the test
# suite against MySQL (phpunit.mysql.xml) and so the Hostinger build is exercised by CI; it is inert unless
# DB_CONNECTION=mysql.
docker-php-ext-install -j"$(nproc)" bcmath exif gd intl pcntl pdo_mysql pdo_pgsql zip
install -d -m 2770 -o 0 -g 10001 /spool
php -r 'exit(extension_loaded("Zend OPcache") ? 0 : 1);'
rm -rf /var/lib/apt/lists/* /tmp/*
