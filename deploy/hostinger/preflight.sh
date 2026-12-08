#!/usr/bin/env bash
# Pre-flight check for the Hostinger shared-hosting deployment (docs/hostinger-deployment.md §10).
#
# Run over SSH before the first deploy and after any PHP version change. It fails loudly rather than letting the
# application discover a missing extension or a world-readable .env at runtime.
set -uo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$APP_DIR"

failures=0
note() { printf '%-58s %s\n' "$1" "$2"; }
ok()   { note "$1" "ok"; }
bad()  { note "$1" "$2"; failures=$((failures + 1)); }

echo "Hostinger pre-flight for $APP_DIR"
echo

# PHP version and the extensions the application declares in composer.json.
version="$(php -r 'echo PHP_VERSION;' 2>/dev/null || echo missing)"
if [[ "$version" == 8.4.* || "$version" == 8.5.* ]]; then ok "PHP $version"; else bad "PHP version" "$version (need 8.4 or 8.5)"; fi

for ext in pdo_mysql bcmath exif gd intl mbstring fileinfo zip curl openssl dom; do
    if php -r "exit(extension_loaded('$ext') ? 0 : 1);" 2>/dev/null; then ok "ext $ext"; else bad "ext $ext" "missing"; fi
done

# Files that must never be reachable over HTTP.
if [[ -f .env ]]; then
    mode="$(stat -c '%a' .env 2>/dev/null || echo '?')"
    if [[ "$mode" == "600" || "$mode" == "400" ]]; then ok ".env mode $mode"; else bad ".env permissions" "$mode (need 600)"; fi
else
    bad ".env" "missing"
fi

for dir in storage storage/app/private storage/app/quarantine storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; do
    if [[ -w "$dir" ]]; then ok "writable $dir"; else bad "writable $dir" "not writable"; fi
done

# A document root pointing at the repository root would expose .env and vendor/.
docroot="$(pwd)/public"
if [[ -f public/index.php ]]; then ok "document root candidate" "public/"; else bad "public/index.php" "missing"; fi

# Production safety.
if grep -qE '^APP_DEBUG=true' .env 2>/dev/null; then bad "APP_DEBUG" "true (must be false)"; else ok "APP_DEBUG false"; fi
if grep -qE '^APP_ENV=production' .env 2>/dev/null; then ok "APP_ENV production"; else bad "APP_ENV" "not production"; fi
if grep -qE '^UPLOAD_MODERATION_PROFILE=shared' .env 2>/dev/null; then ok "upload profile shared"; else bad "UPLOAD_MODERATION_PROFILE" "expected shared on this host"; fi

# Built assets and dependencies.
[[ -f public/build/manifest.json ]] && ok "vite manifest" || bad "public/build/manifest.json" "run npm run build locally and upload"
[[ -f vendor/autoload.php ]] && ok "composer vendor" || bad "vendor/autoload.php" "run composer install --no-dev"

echo
if (( failures == 0 )); then
    echo "All checks passed."
else
    echo "$failures check(s) failed."
    exit 1
fi
