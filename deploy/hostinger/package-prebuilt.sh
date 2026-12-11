#!/usr/bin/env bash
# Builds a self-contained Hostinger shared-hosting ZIP bundle (app/ with vendor + public/build, and public_html/)
# for credential-free manual upload via hPanel File Manager when SSH GitHub Actions deployment is not configured.
set -euo pipefail

archive=${1:?Usage: package-prebuilt.sh /absolute/path/to/xporte-prebuilt.zip}
[[ "$archive" = /* ]] || { printf 'The archive output path must be absolute.\n' >&2; exit 1; }
cd -- "$(git rev-parse --show-toplevel)"
source_tree=$(git rev-parse --verify --end-of-options "${2:-HEAD}^{tree}")
test -f public/build/manifest.json

php_bin=${PHP_BIN:-php}
composer_bin=${COMPOSER_BIN:-composer}

stage=$(mktemp -d)
trap 'rm -rf -- "$stage"' EXIT

app_dir=$stage/app
docroot=$stage/public_html
mkdir -p -- "$app_dir" "$docroot"

git archive "$source_tree" artisan app bootstrap composer.json composer.lock config database deploy public resources routes \
    | tar -xf - -C "$app_dir"
cp -R public/build "$app_dir/public/build"
rm -f "$app_dir/public/hot" "$app_dir/bootstrap/cache/"*.php

mkdir -p -- \
    "$app_dir/bootstrap/cache" \
    "$app_dir/storage/app/private" \
    "$app_dir/storage/app/quarantine" \
    "$app_dir/storage/app/public" \
    "$app_dir/storage/framework/cache/data" \
    "$app_dir/storage/framework/sessions" \
    "$app_dir/storage/framework/views" \
    "$app_dir/storage/logs"

# Provide a minimal placeholder key only during build-time package discovery and Filament asset publishing, then remove .env.
build_key=$("$php_bin" -r 'echo "base64:".base64_encode(random_bytes(32));')
cat > "$app_dir/.env" <<ENV
APP_NAME=XPORTE
APP_ENV=production
APP_DEBUG=false
APP_KEY=$build_key
UPLOAD_MODERATION_PROFILE=shared
DB_CONNECTION=mariadb
CACHE_STORE=file
SESSION_DRIVER=file
QUEUE_CONNECTION=sync
ENV

(
    cd -- "$app_dir"
    if [[ -f "$composer_bin" ]]; then
        "$php_bin" "$composer_bin" install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader
        "$php_bin" "$composer_bin" check-platform-reqs --no-dev
    else
        "$composer_bin" install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader
        "$composer_bin" check-platform-reqs --no-dev
    fi
    "$php_bin" artisan package:discover --no-interaction
    "$php_bin" artisan filament:assets --no-interaction
)

rm -f -- "$app_dir/.env" "$app_dir/bootstrap/cache/config.php" "$app_dir/bootstrap/cache/routes-"*.php
find "$app_dir/storage" -type f -name '*.log' -delete

# Populate public_html alongside app/ using the shared-hosting entry point.
(
    cd -- "$app_dir/public"
    tar --exclude='./index.php' --exclude='./storage' -cf - . | tar -xf - -C "$docroot"
)
cp -- "$app_dir/deploy/hostinger/public-index.php" "$docroot/index.php"

unexpected_public_file=$(find "$docroot" \
    \( ! -type d ! -type f -o -type f \( -iname '*.php*' -o -iname '*.phtml' -o -iname '*.phar' -o -name '.user.ini' \) \
    ! -path "$docroot/index.php" \) -print -quit)
[[ -z "$unexpected_public_file" ]] || {
    printf 'Unexpected executable or linked file in public_html: %s\n' "$unexpected_public_file" >&2
    exit 1
}

"$php_bin" -r '
    $stage = $argv[1];
    $out = $argv[2];
    if (file_exists($out)) {
        unlink($out);
    }
    $zip = new ZipArchive();
    if ($zip->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fwrite(STDERR, "Failed to create zip archive.\n");
        exit(1);
    }
    $iter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iter as $item) {
        $full = $item->getPathname();
        $rel = ltrim(substr($full, strlen($stage)), "/");
        if ($item->isDir()) {
            $zip->addEmptyDir($rel);
        } elseif ($item->isFile()) {
            $zip->addFile($full, $rel);
        }
    }
    if (!$zip->close()) {
        fwrite(STDERR, "Failed to finalize zip archive.\n");
        exit(1);
    }
' "$stage" "$archive"
