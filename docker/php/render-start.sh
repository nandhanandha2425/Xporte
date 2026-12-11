#!/bin/sh
# Start command for the free Render preview (see render.yaml). Kept as a file so the platform's command parsing
# cannot mangle the quoting. A failed migration is logged but does not stop the boot, so the failure is visible.
cd /app || exit 1
echo '[1/3] migrate'
php artisan migrate --force --no-interaction || echo 'MIGRATION FAILED - see the lines above'
echo '[2/3] permissions'
php artisan app:sync-permissions --no-interaction || echo 'PERMISSIONS FAILED - see the lines above'
echo "[3/3] serve on port ${PORT:-10000}"
exec php -S "0.0.0.0:${PORT:-10000}" -t public /usr/local/share/render-router.php
