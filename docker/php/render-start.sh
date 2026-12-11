#!/bin/sh
# Start command for the free Render preview (see render.yaml). Kept as a file so the platform's command parsing
# cannot mangle the quoting. A failed step is logged but does not stop the boot, so the failure is visible.
cd /app || exit 1

# Free Render instances have no persistent disk: every wake-up starts from the image with empty storage, while the
# database keeps its rows. Product photos live in storage, so a database that still lists products would show broken
# images. With SEED_DEMO=1 and PREVIEW_RESET_ON_BOOT=1 (preview only, never production) an empty storage folder therefore means "fresh container":
# rebuild the database and reload the demo catalog so the photos exist again. Data entered on the preview is not kept.
fresh=0
if [ "${SEED_DEMO:-0}" = "1" ] && [ "${PREVIEW_RESET_ON_BOOT:-0}" = "1" ] && [ -z "$(find storage/app/public -type f ! -name .gitignore 2>/dev/null | head -n 1)" ]; then
    fresh=1
fi

if [ "$fresh" = "1" ]; then
    echo '[1/3] migrate:fresh (demo preview resets on every new container)'
    php artisan migrate:fresh --force --no-interaction || echo 'MIGRATION FAILED - see the lines above'
else
    echo '[1/3] migrate'
    php artisan migrate --force --no-interaction || echo 'MIGRATION FAILED - see the lines above'
fi

echo '[2/3] permissions'
php artisan app:sync-permissions --no-interaction || echo 'PERMISSIONS FAILED - see the lines above'

if [ "$fresh" = "1" ]; then
    # Loaded in the background so the port opens at once; the catalog appears a few minutes later.
    (
        echo '[seed] branding'
        HOME=/tmp php artisan tinker --execute='$s = app(App\Settings\GeneralSettings::class); $s->site_name = "XPORTE"; $s->save();' \
            || echo 'BRANDING FAILED'
        echo '[seed] demo catalog'
        php artisan db:seed --class=FashionCatalogSeeder --force --no-interaction \
            && echo '[seed] done' || echo 'SEED FAILED - see the lines above'
    ) &
fi

echo "[3/3] serve on port ${PORT:-10000}"
# A few workers so one slow video download cannot freeze every other visitor.
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}"
exec php -S "0.0.0.0:${PORT:-10000}" -t public /usr/local/share/render-router.php
