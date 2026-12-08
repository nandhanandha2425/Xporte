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
| Database | PostgreSQL 18 + row-level security | MySQL 8.4 |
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

The application expects PHP 8.4 with `bcmath exif gd intl mbstring pdo_mysql fileinfo zip curl openssl`.

> `pcntl` is **not** available on shared hosting. The application does not use it outside queue workers, and the
> cron-driven worker does not need it.

## 4. Directory layout

The application must live **outside** `public_html` so `.env`, `vendor` and `storage` are unreachable over HTTP.

```
~/domains/yourdomain.com/
├── app/                 <- the repository, NOT web-reachable
│   ├── .env
│   ├── storage/
│   ├── vendor/
│   └── public/          <- document root
└── public_html -> app/public   (symlink, or set the docroot in hPanel)
```

In hPanel: **Websites → Manage → Advanced → Document Root**, set it to `app/public`.

## 5. Upload the code

From your machine, on branch `deployment/hostinger-shared`:

```bash
# Build assets locally (Vite is not available on the host)
npm ci
npm run build

# Upload, excluding what the host builds itself
rsync -avz --delete \
  --exclude '.git' --exclude 'node_modules' --exclude 'vendor' \
  --exclude '.env' --exclude 'storage/*' --exclude 'tests' \
  ./ hosting_user@ssh.hostinger.com:~/domains/yourdomain.com/app/
```

Then over SSH:

```bash
cd ~/domains/yourdomain.com/app
composer install --no-dev --no-scripts --optimize-autoloader
```

## 6. Environment

Copy the template and fill it in:

```bash
cp deploy/hostinger/.env.hostinger.example .env
chmod 600 .env
php artisan key:generate
```

The values that must be right:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://yourdomain.com

DB_CONNECTION=mysql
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

```bash
cd ~/domains/yourdomain.com/app
php artisan migrate --force
php artisan db:seed --class=PermissionsSeeder --force
php artisan app:sync-permissions
php artisan app:create-admin --email=you@yourdomain.com --send-link
```

The migrations are driver-aware: the PostgreSQL-only ones (row-level security, `pg_trgm`, tenant triggers)
record as applied and do nothing on MySQL. Everything else builds the equivalent schema.

## 8. Cron

Two cron jobs, both every minute, in hPanel → **Advanced → Cron Jobs**. The panel runs on UTC.

**Scheduler:**

```
/usr/bin/php /home/uXXXXXX/domains/yourdomain.com/app/artisan schedule:run >> /dev/null 2>&1
```

**Queue worker** (bounded, so it always exits before the next minute):

```
/usr/bin/php /home/uXXXXXX/domains/yourdomain.com/app/artisan queue:work --stop-when-empty --max-time=50 --tries=3 >> /dev/null 2>&1
```

`--stop-when-empty` and `--max-time` matter: without them a job that hangs holds the worker past the next run and
the two overlap. Every scheduled task also sets an explicit overlap expiry, so a crashed run cannot block the task
for the default 24 hours.

> Hostinger's Cron Jobs panel has a **PHP** type that prefixes `/usr/bin/php /home/uXXXXXX/`. Use the **Custom**
> type so the exact command above is stored.

## 9. Files and permissions

```bash
cd ~/domains/yourdomain.com/app
mkdir -p storage/app/private storage/app/quarantine storage/app/public \
         storage/framework/{cache/data,sessions,views} storage/logs
chmod -R 775 storage bootstrap/cache
php artisan storage:link
```

If `storage:link` is unavailable on the plan, published images still work: the application writes renditions into
`public/build/assets` as well as `storage/app/public`.

## 10. Verify

```bash
curl -sS -o /dev/null -w '%{http_code}\n' https://yourdomain.com/up     # 200
```

Then walk through:

- Home page, product listing, search, a product page
- Customer registration and the email OTP (check the mailbox actually receives it)
- Submitting a quotation as a guest, then confirming the tracking link
- Uploading a product image as a vendor (must be rejected if PDF; accepted if JPEG, and held for approval)
- Signing in at `/admin` and approving that image
- Downloading a quotation PDF

## 11. Backups

```bash
# Database
mysqldump --single-transaction --routines --triggers \
  -h localhost -u uXXXXXX_mp -p uXXXXXX_marketplace | gzip > ~/backups/db-$(date +%F).sql.gz

# Uploaded files
tar -czf ~/backups/storage-$(date +%F).tar.gz -C ~/domains/yourdomain.com/app storage/app
```

Add both to a daily cron and copy them off the host. Restore with `gunzip < db-....sql.gz | mysql ...` and by
untarring into `storage/app`.

## 12. Rollback

```bash
cd ~/domains/yourdomain.com/app
git log --oneline -5                 # find the previous release
git checkout <previous-sha>
composer install --no-dev --no-scripts --optimize-autoloader
php artisan migrate:rollback --step=1 --force   # only if the release added migrations
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Keep the previous `vendor/` and `public/build/` until the new release is verified.

## 13. Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| 500 on every page | `.env` missing or unreadable | `chmod 600 .env`, check `storage/logs/laravel.log` |
| `Table 'migrations' doesn't exist` | Migrations never ran | `php artisan migrate --force` |
| Uploads rejected as "only images" | Working as designed | Convert the document to an image, or staff upload it |
| OTP email never arrives | SMTP blocked or wrong scheme | Use port 465 with `MAIL_SCHEME=smtps` |
| Jobs pile up in `jobs` | Cron not running | Check hPanel cron output for the last run |
| Search returns nothing | `FULLTEXT` index missing | `ALTER TABLE catalog_products ADD FULLTEXT catalog_products_search_idx (name, short_description)` |
| `row size too large` on migrate | MySQL version too old | Confirm 8.0+ in hPanel |
| Images 404 after upload | `storage:link` missing | Re-run it, or confirm `public/build/assets` renditions |

## 14. What is not deployable here

Being explicit, so nothing is discovered later:

- **Malware scanning.** No ClamAV daemon. Mitigated by images-only, GD re-encoding, quarantine, and mandatory approval.
- **Document uploads.** PDF/DOCX/XLSX are refused rather than accepted uninspected.
- **In-image text detection.** No OCR.
- **Per-request database roles.** MySQL on shared hosting does not grant table-level `SELECT` to a second user, so
  the `catalog` connection runs as the same user and the read-only guarantee comes from `CatalogModel`'s column
  allow-list rather than the database.

Every one of these is a deliberate, documented restriction rather than a silent regression.
