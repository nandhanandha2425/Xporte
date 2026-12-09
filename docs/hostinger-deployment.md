# Hostinger Shared Hosting Deployment

Deploying the marketplace on a **Hostinger Unlimited Websites** plan: no VPS, no Docker, no root.

This guide covers the shared-hosting profile only. The hardened container deployment stays in
[deployment.md](deployment.md); both run from the same codebase.

---

## 1. What the plan gives you

Confirmed against Hostinger's published limits:

| Parameter | Hostinger Unlimited |
|---|---|
| PHP | 8.2 – 8.5 (8.4 recommended) |
| PHP memory_limit | 2048 MB |
| PHP max execution time | 360 s |
| PHP workers | 60 |
| Disk | 50 GB |
| MySQL databases | 150, 3 GB each |
| Cron jobs | Unlimited, 1-minute granularity, UTC |
| SSH + Composer | Available |
| Outbound HTTPS / SMTP | Allowed |

## 2. What is different from the container deployment

| Area | Container | Shared hosting |
|---|---|---|
| Database | PostgreSQL 18 + row-level security | MariaDB on Hostinger, using Laravel's `mariadb` connection |
| Tenant isolation | RLS policies + column triggers | Application scopes (`BelongsToVendor`, `BelongsToCustomer`, `GuardsPrivilegedColumns`) |
| Search | `tsvector` + GIN + `pg_trgm` | `FULLTEXT` + `MATCH … AGAINST` |
| Queue | Resident `queue:work` container | Cron-driven `queue:work --stop-when-empty` |
| Scheduler | `schedule:work` daemon | Cron-driven `schedule:run` |
| Malware scan | ClamAV daemon | **Not available** — images only, mandatory approval |
| OCR / barcode | Tesseract, zbar | **Not available** |
| Office rendering | LibreOffice sidecar | **Not available** — DOCX/XLSX uploads refused |
| PDF inspection | qpdf, poppler | **Not available** — PDF uploads refused |

### Security consequences, stated plainly

1. **Uploads are images only.** JPEG, PNG and WebP. Re-encoded through GD (which strips EXIF/XMP and any
   embedded payload), stored in quarantine, promoted only after the scan job, and never published without staff
   approval.
2. **Image text is not read.** Without Tesseract there is no way to detect a phone number *inside* a photo. Every
   image therefore carries a `requires_review` finding, and staff approval is the control. Do not disable it.
3. **PDF, DOCX and XLSX uploads are refused**, not accepted unscanned. A user uploading one sees a clear message
   asking for an image instead.

## 3. Before you start

You need:

- SSH access to the plan (`hosting_user@ssh.hostinger.com`)
- A domain pointed at the plan
- An SMTP mailbox (Hostinger Email or an external provider)

The locked dependencies require PHP 8.4.1 or later, including the locked Symfony 8 packages. Use the latest PHP 8.4
patch available on your account with `bcmath exif gd intl mbstring pdo_mysql fileinfo zip curl openssl`.
Select PHP 8.4 in hPanel under **PHP Configuration** and confirm the CLI binary separately over SSH.
[Hostinger CLI PHP and Composer guide](https://www.hostinger.com/support/5792082-how-to-solve-common-composer-issues-at-hostinger/)

> `pcntl` is **not** available on shared hosting. The application does not use it outside queue workers, and the
> cron-driven worker can run without it. Laravel's per-job timeout requires `pcntl`.

## 4. Directory layout

Keep the application in `app/`, alongside the `public_html` document root. Upload only the contents of
Laravel's `public/` directory and the supplied entry point to `public_html`. Confirm the document root in hPanel
under **Websites → Manage site → FTP accounts**. [Hostinger document root guide](https://www.hostinger.com/support/1583494-what-is-the-path-to-your-website-s-root-home-directory-and-how-to-change-it-in-hostinger/)

```
~/domains/yourdomain.com/
├── app/                 <- the repository, NOT web-reachable
│   ├── .env
│   ├── storage/
│   ├── vendor/
│   └── public -> ../public_html
└── public_html/        <- entry point, .htaccess, and public assets
```

Point the domain at the website in hPanel. Once its SSL certificate is active, enable **Force HTTPS** and use the
HTTPS URL for `APP_URL`.

## 5. Deploy the Laravel release

### Option A: Automatic SSH deployment via GitHub Actions (recommended, credentials stay only in GitHub)

The [GitHub Actions workflow](../.github/workflows/hostinger.yml) runs on pushes to `main` and `deployment/hostinger-shared`. It builds Vite assets, installs production PHP 8.4 dependencies, and always publishes downloadable release artifacts. When you configure your own GitHub Secrets, it also deploys automatically over SSH.

> Hostinger's managed Node/Vite integration replaces `public_html` with frontend-only files and causes `403 Forbidden`. In hPanel, make sure the site (`elevated-seagreen-llama-36.hostingersite.com` or your custom domain) is configured as a **PHP 8.4 website**, not a Node.js web app.

1. Confirm the exact site root (`/home/uXXXXXX/domains/elevated-seagreen-llama-36.hostingersite.com`) and SSH connection details in hPanel. Generate a dedicated deploy SSH key and obtain the server's verified SSH host key separately (`ssh-keyscan`).
2. **Bootstrap the private directory and the schema once** (see §5.1). `publish-release.sh` refuses to run until `.xporte/shared/.env` exists with mode `600` and every migration is applied, and it refuses to create its `app` symlink if a real `app/` directory is already there. Do not extract the prebuilt ZIP into the site root if you intend to use Option A.
3. In **GitHub → Settings → Secrets and variables → Actions** (never share these in chat):
   - **Variables:** `HOSTINGER_SSH_HOST`, `HOSTINGER_SSH_PORT`, `HOSTINGER_SSH_USER`, `HOSTINGER_SITE_ROOT`, optional `HOSTINGER_SITE_URL` (defaults to `https://elevated-seagreen-llama-36.hostingersite.com`), and `HOSTINGER_AUTO_DEPLOY=true`.
   - **Secrets:** `HOSTINGER_SSH_KEY` (private deploy key) and `HOSTINGER_SSH_KNOWN_HOSTS` (OpenSSH `known_hosts` line).
4. Push to `main` or `deployment/hostinger-shared`. The publisher keeps `.xporte/releases/<commit>`, verifies `app:verify-hostinger-schema`, atomically swaps `app` and `public_html/index.php`, and verifies `/up` plus the built stylesheet.

### 5.1 First-time bootstrap (once per site, over SSH)

`publish-release.sh` assumes a site that is already prepared: it will not create the database, will not write the
environment file, and refuses to create its `app` symlink while a real `app/` directory exists. Do this once, before
the first automatic deploy.

```bash
site=~/domains/elevated-seagreen-llama-36.hostingersite.com

# 1. Private directory for the publisher's releases and shared state.
mkdir -p "$site/.xporte/shared"
chmod 750 "$site/.xporte"

# 2. Environment file. Fill in the database and SMTP values from §6, then lock it down.
#    (Copy deploy/hostinger/.env.hostinger.example here as .env.)
chmod 600 "$site/.xporte/shared/.env"

# 3. The publisher symlinks these, so they must not be inside public_html.
test -d "$site/public_html" && test ! -L "$site/public_html"

# 4. No real app directory may exist, or the publisher aborts.
test ! -e "$site/app" || echo 'Move app/ out of the site root before enabling auto-deploy'
```

Now build the schema once. Extract the prebuilt bundle **outside** the site root, point it at the shared environment,
migrate, and delete it — this leaves `app/` free for the publisher to manage:

```bash
cd ~
mkdir -p xporte-bootstrap && cd xporte-bootstrap
# Upload xporte-hostinger-prebuilt.zip here (hPanel File Manager or scp), then:
unzip -q xporte-hostinger-prebuilt.zip
cd app
rm -f .env && ln -s "$site/.xporte/shared/.env" .env
# Leave storage/ as the bundle shipped it: migrate only needs somewhere to write logs,
# and the publisher creates the real shared storage tree on the first release.

php artisan migrate --force
php artisan app:sync-permissions

cd ~ && rm -rf xporte-bootstrap
```

`php artisan migrate --force` is the only step that must happen before the first deploy: the publisher runs
`app:verify-hostinger-schema`, which fails the release if any migration is still pending. Once it has run, enable
auto-deploy and let the workflow own `app/` and `public_html/index.php` from then on.

### Option B: Pre-built ZIP upload via hPanel File Manager (zero SSH keys or GitHub Secrets needed)

Every push to `main` or `deployment/hostinger-shared` builds a ready-to-run archive on GitHub Actions (`Actions → XPORTE Hostinger release → Artifacts → xporte-hostinger-prebuilt`):

1. Download **`xporte-hostinger-prebuilt`** (`xporte-prebuilt.zip`), which already includes `app/` (with PHP 8.4 `vendor/`, Filament assets, and Vite `public/build/`) and `public_html/` (`index.php`, `.htaccess`, and built assets).
2. In hPanel **File Manager**, upload and extract `xporte-prebuilt.zip` directly inside `~/domains/yourdomain.com/` (the parent of `public_html/`, NOT inside `public_html/`).
3. Copy `app/deploy/hostinger/.env.hostinger.example` to `app/.env` (mode `600`), fill in your MariaDB and SMTP details, and generate `APP_KEY` (`php artisan key:generate`) if new.
4. Over hPanel Terminal / SSH (or one-time setup), run:
   ```bash
   cd ~/domains/yourdomain.com/app
   php artisan migrate --force
   php artisan app:sync-permissions
   ln -sfn ../app/storage/app/public ../public_html/storage
   php artisan app:create-admin --email=you@yourdomain.com --send-link
   ```

### Option C: Manual rsync / hPanel Git upload

From your machine, on branch `deployment/hostinger-shared`:

```bash
# Build assets locally (Vite is not available on the host)
npm ci
npm run build

# Upload the application and public files to their respective directories
rsync -avz \
  --exclude '.git' --exclude 'node_modules' --exclude 'vendor' \
  --exclude '.env' --exclude 'storage/*' --exclude 'bootstrap/cache/*' --exclude 'tests' --exclude '/public/' \
  ./ hosting_user@ssh.hostinger.com:~/domains/yourdomain.com/app/
rsync -avz --exclude '/index.php' --exclude '/storage' \
  ./public/ hosting_user@ssh.hostinger.com:~/domains/yourdomain.com/public_html/
```

Then over SSH:

```bash
cd ~/domains/yourdomain.com/app
export PATH="/opt/alt/php84/usr/bin:$PATH"
php -v
ln -s ../public_html public             # first install, with app/public absent
cp deploy/hostinger/public-index.php ../public_html/index.php
mkdir -p bootstrap/cache
php /usr/local/bin/composer2 install --no-dev --no-scripts --optimize-autoloader
php /usr/local/bin/composer2 check-platform-reqs --no-dev
```

Use an empty `public_html` for a fresh installation. Preserve any existing site before replacing its entry point.

## 6. Environment

Copy the template and fill it in:

```bash
cp deploy/hostinger/.env.hostinger.example .env
chmod 600 .env
php artisan key:generate               # fresh installation only
```

The values that must be right:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://yourdomain.com

DB_CONNECTION=mariadb
DB_HOST=localhost
DB_DATABASE=uXXXXXX_marketplace
DB_USERNAME=uXXXXXX_mp
DB_PASSWORD=

# Shared hosting has no ClamAV, Tesseract, zbar, qpdf or LibreOffice.
UPLOAD_MODERATION_PROFILE=shared

QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database

MAIL_MAILER=smtp
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_SCHEME=smtps
MAIL_USERNAME=quotes@yourdomain.com
MAIL_PASSWORD=
```

Never commit `.env`.

## 7. Database

In hPanel: **Databases → Management → Create**, then note the generated `uXXXXXX_` prefixed names.
Run `SELECT VERSION();` in phpMyAdmin to confirm the database engine and version assigned to your account.
[Hostinger database version guide](https://www.hostinger.com/support/how-to-check-your-database-version-in-phpmyadmin-at-hostinger/)

### Fresh installation

```bash
cd ~/domains/yourdomain.com/app
php artisan migrate --force
php artisan package:discover
php artisan filament:assets
php artisan app:sync-permissions
php artisan app:create-admin --email=you@yourdomain.com --send-link
```

The migrations are driver-aware: the PostgreSQL-only ones (row-level security, `pg_trgm`, tenant triggers)
record as applied on MariaDB. The remaining migrations build the application schema on both engines.

### Import an existing PostgreSQL installation

1. Rehearse with a copy in a private staging environment. Keep the destination in maintenance mode with its cron
   jobs disabled. Configure it with the source `APP_KEY` so Laravel can decrypt existing authenticator secrets.
2. Stop source scheduling and new writes. Drain the source queue and record any failed jobs for review. Take a
   coordinated PostgreSQL and `storage/app` backup with [the container backup procedure](deployment.md). Export
   all tenant rows using an authorized PostgreSQL backup role with full visibility under row-level security.
3. Build the destination schema with `php artisan migrate --force`. Copy business data by table with explicit
   prepared inserts in dependency order. Preserve numeric IDs, foreign keys, decimal amounts, JSON values, and
   nulls. Keep constraints active. Import nullable references such as `vendors.reviewed_by`,
   `products.live_revision_id` and `quotations.accepted_offer_id` after the referenced rows exist. Skip the
   migration ledger, generated columns, sessions, caches and queue tables. Merge settings into the destination's
   migration defaults by `group` and `name`. Preserve CMS tables and skip the derived catalog vendor, product
   and offering rows.
4. Read `SELECT last_value, is_called FROM quotation_code_seq;` on PostgreSQL. Set the `value` of the MariaDB
   `sequences` row named `quotation_code_seq` to the greatest of `1000`, the largest imported `QT-` suffix,
   and the last allocated PostgreSQL value (`last_value`, minus one if `is_called` is false).
5. Restore `storage/app`, run `php artisan package:discover`, `php artisan filament:assets`,
   `php artisan app:sync-permissions` and `php artisan catalog:rebuild`, and compare
   table counts, tenant relationships, quotation totals and attachment presence against the source. Check that
   each imported tenant can access its own records and receives a denial for a second tenant's records and files.
6. Repeat the rehearsed steps on the cutover snapshot, smoke-test the destination, and then enable traffic and cron.
   Keep the source snapshot until cutover is confirmed. Reconcile any new destination writes before switching back.

## 8. Cron

Add two **Custom** jobs in hPanel → **Advanced → Cron Jobs**, both every minute. The panel runs on UTC.
The scripts use `/opt/alt/php84/usr/bin/php` by default. If SSH shows a different PHP 8.4 path on your account,
prefix each cron command with `PHP_BIN=/absolute/path/to/php`.

**Scheduler**

```
/home/uXXXXXX/domains/yourdomain.com/app/deploy/hostinger/cron.sh schedule
```

**Queue worker**

```
/home/uXXXXXX/domains/yourdomain.com/app/deploy/hostinger/cron.sh queue
```

The worker exits when the queue is empty or when it reaches 50 seconds between jobs. A job already running can
finish past that limit. The queue script holds a non-blocking file lock under `storage/logs`, so a later cron
invocation skips starting another worker until the active worker exits. Both scripts log to `storage/logs/cron.log`.

Every scheduled task in `routes/console.php` sets an overlap lock expiry of 10–120 minutes. If a task stops without
releasing its lock, it becomes eligible again after that expiry at its next scheduled time.

Verified by `tests/Feature/Queue/CronQueueTest.php`, which dispatches real jobs, drains them with
`queue:work --stop-when-empty`, and asserts the notification row exists and that a failing job lands in `failed_jobs`.

[Hostinger guide to running shell scripts from cron](https://www.hostinger.com/support/5646919-how-to-set-up-a-cron-job-with-special-characters-at-hostinger/)

## 9. Files and permissions

```bash
cd ~/domains/yourdomain.com/app
mkdir -p storage/app/private storage/app/quarantine storage/app/public \
         storage/framework/{cache/data,sessions,views} storage/logs
chmod -R 775 storage bootstrap/cache
php artisan storage:link
bash deploy/hostinger/preflight.sh
```

`public_html/storage` must point to `app/storage/app/public` for approved images. Verify this link and load a
published image over HTTPS before launch. Keep `storage/app/private` and `storage/app/quarantine` outside the web root.

## 10. Verify

```bash
curl -sS -o /dev/null -w '%{http_code}\n' https://yourdomain.com/up     # 200
```

Then walk through:

- Home page, product listing, search, a product page
- Confirm `/.env`, `/vendor/autoload.php` and `/storage/logs/laravel.log` return 403 or 404
- Customer registration and the email OTP (check the mailbox actually receives it)
- Submitting a quotation as a guest, then confirming the tracking link
- Uploading a product image as a vendor (must be rejected if PDF; accepted if JPEG, and held for approval)
- Signing in at `/admin` and approving that image
- Downloading a quotation PDF

## 11. Backups

Use the database client supplied by the host. For unattended dumps, create `~/.marketplace-backup.cnf` with mode
`600` and a `[client]` section containing the host, username and password. Keep it outside every public directory.
With application writers paused and cron idle, create a database and file backup with the same timestamp.

```bash
set -e -o pipefail
umask 077
cd ~/domains/yourdomain.com/app
mkdir -p "$HOME/backups"
backup_dir=$(mktemp -d "$HOME/backups/marketplace-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXX")
mariadb-dump --defaults-extra-file="$HOME/.marketplace-backup.cnf" --single-transaction --quick \
  --no-tablespaces uXXXXXX_marketplace | gzip -c > "$backup_dir/database.sql.gz"
tar -czf "$backup_dir/storage.tar.gz" storage/app
gzip -t "$backup_dir/database.sql.gz" "$backup_dir/storage.tar.gz"
```

Store the encrypted backup off-host. Keep the matching release identifier and `APP_KEY` in your secure backup
records. Rehearse restoring into an empty staging database before replacing a live environment. Use the original
database account where possible so the view's definer resolves. If the account changes, recreate
`vendor_quotation_briefs` from its Laravel migration as the destination account.

```bash
set -e -o pipefail
cd ~/domains/yourdomain.com/app
gzip -dc "$backup_dir/database.sql.gz" | mariadb --defaults-extra-file="$HOME/.marketplace-backup.cnf" \
  uXXXXXX_restore_target
tar -xzf "$backup_dir/storage.tar.gz"
```

Point the staging app at the restored database, verify the release and application key, and repeat the checks in §10.

## 12. Rollback

Pause cron and put the site in maintenance mode. From your local copy of the repository, build and upload the
previous release using §5. Use a matching backup from §11 if the previous release requires its earlier schema or
data files. Reconcile writes made since the backup before switching the site to the restored database.

On the host, rebuild the caches and verify the previous release before reopening traffic and resuming cron.

```bash
cd ~/domains/yourdomain.com/app
php artisan optimize:clear
php artisan optimize
```

## 13. Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| 500 on every page | `.env` missing or unreadable | `chmod 600 .env`, check `storage/logs/laravel.log` |
| `Table 'migrations' doesn't exist` | Migrations never ran | `php artisan migrate --force` |
| Uploads rejected as "only images" | Working as designed | Convert the document to an image, or staff upload it |
| OTP email never arrives | SMTP blocked or wrong scheme | Use port 465 with `MAIL_SCHEME=smtps` |
| Jobs pile up in `jobs` | Cron stopped or a worker is still running | Check hPanel and `storage/logs/cron.log` |
| Search returns nothing | `FULLTEXT` index missing | `ALTER TABLE catalog_products ADD FULLTEXT catalog_products_search_idx (name, short_description)` |
| `row size too large` on migrate | Database schema or server settings differ from the tested configuration | Check the server version in phpMyAdmin and verify on staging |
| Images 404 after upload | Public storage link is missing or unwritable | Check `public_html/storage` and `app/storage/app/public` |

## 14. What is not deployable here

Being explicit, so nothing is discovered later:

- **Malware scanning.** No ClamAV daemon. Mitigated by images-only, GD re-encoding, quarantine, and mandatory approval.
- **Document uploads.** PDF/DOCX/XLSX are refused rather than accepted uninspected.
- **In-image text detection.** No OCR.
- **Per-request database roles.** MySQL on shared hosting does not grant table-level `SELECT` to a second user, so
  the `catalog` connection runs as the same user and the read-only guarantee comes from `CatalogModel`'s column
  allow-list rather than the database.

Every one of these is a deliberate, documented restriction rather than a silent regression.
