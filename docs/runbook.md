# Operations Runbook

Routine operations, health verification, scheduled tasks, incident response, and verified backup/restore procedures for production (`compose.prod.yaml`).

## 1. Service Inventory & Resource Budgets

| Service | Network | Rootfs | Role / Privilege | Responsibility |
|---|---|---|---|---|
| `app` | `internal`, `egress` | read-only | `33:33` (`www-data`), `mp_app` | Serves storefront, `/admin`, `/vendor`, API via `127.0.0.1:8080` behind Caddy |
| `queue` | `internal`, `egress` | read-only | `33:33` + GID `10001`, `mp_app` | Processes uploads (ClamAV, OCR, QR, EXIF, Office spool), catalog sync, receipts |
| `scheduler` | `internal` only | read-only | `33:33`, `mp_app` | Runs Laravel scheduler (`schedule:work`) with zero outbound internet access |
| `office-renderer` | `none` | read-only | `10001:10001` | Converts Office documents cleanly to PDF inside isolated `/spool` (`ulimit -f`, 35s timeout) |
| `clamav` | `internal`, `egress` | read-only | `100:101` (`/init-unprivileged`) | Malware scanning (`freshclam` signature updates over `egress`; unpublished to host) |
| `pgsql` | `internal` only | read-only | `70:70` | PostgreSQL 18 (`FORCE ROW LEVEL SECURITY`, unpublished to host) |
| `migrate` (`ops` profile) | `internal` only | read-only | `33:33`, `mp_migrate` | One-off schema migrations only (`php artisan migrate --database=migrate --force`) |

## 2. Quick Health & Status Checks

```bash
export DOCKER_CONTEXT=rootless
dc="docker compose -f compose.prod.yaml --env-file .env.prod"

$dc ps
$dc exec -T app php artisan about --only=environment,cache,drivers
$dc exec -T app php artisan queue:monitor database:default --max=100
$dc exec -T app php artisan schedule:list
$dc exec -T clamav clamdcheck.sh
```

## 3. Scheduled Tasks (`routes/console.php`)

All seven scheduled commands use `->withoutOverlapping()` so long runs never stack:

| Schedule | Task | Owner / Behaviour |
|---|---|---|
| Daily | `refresh-youtube-moderation` | Dispatches YouTube moderation metadata refresh jobs |
| Daily | `catalog:rebuild` | Rebuilds public storefront catalog projection |
| Daily | `low-inventory-alerts` | Sends idempotent daily low-stock alerts (`low_notice_on` guard) |
| Every 15 min | `quotation:maintenance deadlines` | Flags overdue vendor assignment deadlines & sends reminders |
| Every 15 min | `quotation:maintenance follow-ups` | Surfaces overdue quotation follow-ups |
| Hourly | `quotation:maintenance offers` | Expires overdue offers and sends pre-expiry notices |
| Hourly | `quotation:maintenance retention` | Enforces unverified cleanup, IP hash scrubbing, and archive retention |

## 4. Queue Worker Triage

- **Inspect failed jobs:**
  `$dc exec -T app php artisan queue:failed`
- **Inspect recent worker logs (non-secret daily logs in storage volume):**
  `$dc logs --tail=200 queue`
- **Retry a specific failed job after fixing upstream transient outage (e.g., SMTP):**
  `$dc exec -T app php artisan queue:retry <id>`
- **Stuck upload / Office renderer:**
  Check `$dc logs --tail=100 office-renderer`. Because `office-renderer` has `network_mode: none`, `pids_limit: 64`, and a 35s `timeout`, restarting it is safe (`$dc restart office-renderer`). Incomplete files in `/spool` are ignored/swept automatically; queue jobs retry safely with `ShouldBeUnique` locks and transaction-safe `DatabaseContext` cleanup.

## 5. Security & Privacy Incident Procedures

- **Compromised tracking link (`qt1_...`):** Tracking links are bearer secrets. Open the quotation in `/admin` and revoke/rotate the tracking link (stores `revoked_at`; old hash immediately stops matching).
- **Suspicious PDF verification token (`qp1_...`):** Mark the offer withdrawn/superseded in `/admin`; check application logs—both `qt1_` and `qp1_` tokens are redacted automatically by `App\Logging\RedactQuotationTrackingTokens`.
- **Compromised user or vendor account:** Suspend the account in `/admin`. Active sessions/guards block suspended users immediately via middleware/policies, and staff 2FA secrets can be reset by a super-admin.
- **Malicious / suspicious upload:** Do NOT open originals on an admin workstation. Infected files fail closed during queue scanning; clean files live outside the web root (`storage/app/private`) and download strictly via signed, viewer-bound `SecureFiles` routes with `Content-Security-Policy: default-src 'none'; sandbox` and `X-Content-Type-Options: nosniff`.
- **Database RLS anomaly:** Verify `DB_USERNAME=mp_app` (never `mp_migrate` or `postgres`) in `.env.prod`. Never execute `BYPASSRLS` or disable `FORCE ROW LEVEL SECURITY` in production.

## 6. Encrypted Backups & Verified Restore Drill

### Creating a backup (run daily via host cron / systemd timer)
```bash
./scripts/backup.sh \
  --compose-file compose.prod.yaml \
  --env-file .env.prod \
  --passphrase-file /etc/marketplace/backup.passphrase \
  --out-dir /var/backups/marketplace
```
Allow for a brief maintenance window while the backup pauses running writers and captures PostgreSQL and storage together. Copy the `.tar.gz.enc`, `.tar.gz.enc.sha256`, and `.tar.gz.enc.hmac` files off-host together. Store the passphrase and production configuration separately.

### Restoring from backup (tested on staging / disaster recovery host)
```bash
./scripts/restore.sh \
  --compose-file compose.prod.yaml \
  --env-file .env.prod \
  --backup /var/backups/marketplace/marketplace-backup-YYYYMMDDTHHMMSSZ.tar.gz.enc \
  --passphrase-file /etc/marketplace/backup.passphrase \
  --yes
```
Use a fresh target with the PostgreSQL roles already initialized and the image version that made the backup. The restore script checks the ciphertext digest and authenticates it with HMAC-SHA-256 before decryption. It validates the archive before stopping application writers, restores PostgreSQL with its owners and policies, and restores storage. It leaves writers stopped if either restore fails. Verify the restored pages, uploaded files, and migration status before cutting traffic over. Repeat a full restore drill in an isolated environment before each major release.
