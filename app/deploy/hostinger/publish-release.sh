#!/usr/bin/env bash
set -euo pipefail
umask 077

fail() {
    printf 'Hostinger publish: %s\n' "$*" >&2
    exit 1
}

[[ $# == 3 ]] || fail 'Usage: bash publish-release.sh SITE_ROOT REVISION ARCHIVE'
site_root=${1%/}
revision=$2
archive=$3
[[ "$site_root" == /* && "$(cd -- "$site_root" && pwd -P)" == "$site_root" ]] ||
    fail 'SITE_ROOT must be the absolute path of a real site directory.'
[[ "$revision" =~ ^[a-f0-9]{40}$ ]] || fail 'REVISION must be a lowercase 40 character commit SHA.'
[[ -f "$archive" && -r "$archive" ]] || fail 'The release archive is missing or unreadable.'

php_bin=${PHP_BIN:-/opt/alt/php84/usr/bin/php}
composer_bin=${COMPOSER_BIN:-/usr/local/bin/composer2}
[[ "$php_bin" == /* && -x "$php_bin" ]] || fail 'Set PHP_BIN to the absolute path of the PHP 8.4 executable.'
[[ "$composer_bin" == /* && -f "$composer_bin" && -r "$composer_bin" ]] ||
    fail 'Set COMPOSER_BIN to the absolute path of the Composer 2 PHP file.'
"$php_bin" -r 'exit(PHP_VERSION_ID >= 80400 && PHP_VERSION_ID < 80500 ? 0 : 1);' ||
    fail 'The selected PHP CLI must run PHP 8.4.'
for tool in flock rsync tar; do
    command -v "$tool" >/dev/null || fail "The server must provide $tool."
done

docroot=$site_root/public_html
private_root=$site_root/.xporte
releases=$private_root/releases
shared=$private_root/shared
environment=$shared/.env
storage=$shared/storage
release=$releases/$revision
active=$site_root/app

real_directory() {
    [[ -d "$1" && ! -L "$1" ]] || fail "Expected a real directory at $1."
}

real_directory "$docroot"
real_directory "$private_root"
real_directory "$shared"
[[ -f "$environment" && ! -L "$environment" && -r "$environment" && -s "$environment" ]] ||
    fail "Configure the private environment file at $environment."
env_mode=$(stat -c '%a' -- "$environment")
[[ "$env_mode" == 600 || "$env_mode" == 400 ]] || fail 'The private .env must have mode 600 or 400.'

lock=$private_root/publish.lock
[[ ! -L "$lock" && ( ! -e "$lock" || -f "$lock" ) ]] || fail "Unexpected path at $lock."
exec 9>>"$lock"
flock -n 9 || fail 'Another release is already being published.'

mkdir -p -- "$releases"
real_directory "$releases"
if [[ -L "$active" ]]; then
    active_target=$(readlink -e -- "$active") || fail "The app symlink is dangling at $active."
    active_revision=${active_target#"$releases/"}
    [[ "$active_target" == "$releases/"* && "$active_revision" =~ ^[a-f0-9]{40}$ &&
        -f "$active_target/.xporte-release-ready" &&
        "$(< "$active_target/.xporte-release-ready")" == "$active_revision" ]] ||
        fail "The app symlink points outside the managed releases."
elif [[ -e "$active" ]]; then
    fail "Move the existing app out of $active before enabling this publisher."
fi

for directory in "$storage" "$storage/app" "$storage/app/private" "$storage/app/quarantine" "$storage/app/public" \
    "$storage/framework" "$storage/framework/cache" "$storage/framework/cache/data" \
    "$storage/framework/sessions" "$storage/framework/views" "$storage/logs"; do
    [[ ! -L "$directory" ]] || fail "Refusing to use another storage path at $directory."
    mkdir -p -- "$directory"
    real_directory "$directory"
done

if [[ -L "$docroot/storage" ]]; then
    [[ "$(readlink -e -- "$docroot/storage")" == "$storage/app/public" ]] ||
        fail "The existing public storage symlink points somewhere else."
elif [[ -e "$docroot/storage" ]]; then
    fail "Move the existing path out of $docroot/storage before publishing."
fi

[[ ! -L "$docroot/index.php" && ( ! -e "$docroot/index.php" || -f "$docroot/index.php" ) ]] ||
    fail "Unexpected entry point at $docroot/index.php."
[[ -w "$docroot" && -w "$site_root" ]] || fail 'The site root and public_html must be writable.'
[[ "$(stat -c '%d' -- "$private_root")" == "$(stat -c '%d' -- "$site_root")" &&
    "$(stat -c '%d' -- "$docroot")" == "$(stat -c '%d' -- "$site_root")" ]] ||
    fail 'The site root, private releases, and public_html must share one filesystem.'

stage=$(mktemp -d -- "$private_root/.publish.XXXXXXXX")
trap 'rm -rf -- "$stage"' EXIT

if [[ ! -e "$release" && ! -L "$release" ]]; then
    candidate=$stage/release
    mkdir -- "$candidate"

    # The CI archive contains only regular files and directories with relative paths.
    tar -tvzf "$archive" | awk 'substr($0, 1, 1) !~ /[-d]/ {invalid = 1} END {exit invalid}' ||
        fail 'The archive must contain only regular files and directories.'
    tar -tzf "$archive" | awk '
        {
            sub(/^\.\//, "", $0)
            if (/^\// || /(^|\/)\.\.(\/|$)/ || /(^|\/)\.git(\/|$)/ ||
                /^(vendor|node_modules)(\/|$)/ || /(^|\/)auth\.json$/ ||
                (/(^|\/)\.env($|[.])/ && !/\.example$/)) invalid = 1
        }
        END {exit invalid}
    ' || fail 'The archive contains an unsafe path or a file that must stay private.'
    tar -xzf "$archive" -C "$candidate" --no-same-owner --no-same-permissions \
        --anchored --exclude='./storage' --exclude='storage'

    for file in artisan bootstrap/app.php composer.json composer.lock deploy/hostinger/public-index.php \
        public/.htaccess public/index.php public/build/manifest.json; do
        [[ -f "$candidate/$file" ]] || fail "The archive is missing $file."
    done
    [[ ! -e "$candidate/storage" && ! -e "$candidate/.xporte-release-ready" &&
        ! -e "$candidate/bootstrap/cache/config.php" && ! -e "$candidate/public/hot" ]] ||
        fail 'The archive contains runtime state.'

    ln -s -- "$environment" "$candidate/.env"
    ln -s -- "$storage" "$candidate/storage"
    mkdir -p -- "$candidate/bootstrap/cache"
    (
        cd -- "$candidate"
        "$php_bin" "$composer_bin" install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader
        "$php_bin" "$composer_bin" check-platform-reqs --no-dev
        "$php_bin" artisan package:discover --no-interaction
        "$php_bin" artisan filament:assets --no-interaction
    )
else
    candidate=$release
    real_directory "$candidate"
    [[ -f "$candidate/.xporte-release-ready" && "$(< "$candidate/.xporte-release-ready")" == "$revision" ]] ||
        fail "Unexpected directory at $candidate."
    [[ -L "$candidate/.env" && "$(readlink -e -- "$candidate/.env")" == "$environment" &&
        -L "$candidate/storage" && "$(readlink -e -- "$candidate/storage")" == "$storage" ]] ||
        fail 'The existing release does not use this site’s private environment and storage.'
fi

(
    cd -- "$candidate"
    "$php_bin" artisan app:verify-hostinger-schema --no-interaction
)
unexpected_public_file=$(find "$candidate/public" \
    \( ! -type d ! -type f -o -type f \( -iname '*.php*' -o -iname '*.phtml' -o -iname '*.phar' -o -name '.user.ini' \) \
    ! -path "$candidate/public/index.php" \) -print -quit)
[[ -z "$unexpected_public_file" ]] || fail 'Unexpected executable or linked file in the release public directory.'

if [[ "$candidate" != "$release" ]]; then
    printf '%s\n' "$revision" > "$candidate/.xporte-release-ready"
    mv -T -- "$candidate" "$release"
fi

# Transfer assets before switching the application. Existing hashed files remain available to older pages.
install -m 0644 -- "$release/deploy/hostinger/public-index.php" "$stage/index.php"
ln -s -- "$release" "$stage/app"
# The web server may serve public media under a different user from the PHP worker.
chmod go+x -- "$private_root" "$shared" "$storage" "$storage/app"
chmod 0755 -- "$storage/app/public"
rsync --recursive --perms --times --checksum --delay-updates --chmod=D755,F644 \
    --exclude=/index.php --exclude=/storage "$release/public/" "$docroot/"
if [[ ! -L "$docroot/storage" ]]; then
    ln -s -- "$storage/app/public" "$docroot/storage"
fi
mv -Tf -- "$stage/index.php" "$docroot/index.php"
mv -Tf -- "$stage/app" "$active"
printf 'Published Hostinger release %s\n' "$revision"
