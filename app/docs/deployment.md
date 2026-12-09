# Production Deployment Recipe (Linux VPS + Rootless Docker + Caddy)

This guide deploys the marketplace on a single hardened Linux VPS using the **same pinned container images** defined in [`docker/php/Dockerfile`](../docker/php/Dockerfile) and [`compose.prod.yaml`](../compose.prod.yaml), with **Caddy** terminating TLS on the host.

## 1. Host Prerequisites

- Linux server (Debian/Ubuntu) with SSH key authentication only, firewall (`ufw`/`nftables`) allowing only SSH (`22`), HTTP (`80`), and HTTPS (`443`).
- Non-root deploy user running **rootless Docker** (same least-privilege model as local dev: no user in the `docker` group, `DOCKER_CONTEXT=rootless`, `loginctl enable-linger` enabled ONLY on the dedicated deploy account if background containers must survive logout).
- Host reverse proxy: **Caddy 2** (`apt install caddy`), reverse-proxying HTTPS requests to `127.0.0.1:8080`. Backup and restore use Python 3 and OpenSSL on the host.
- Encrypted off-site backup storage (e.g., S3-compatible bucket or rsync/rclone target) holding only ciphertext bundles produced by [`scripts/backup.sh`](../scripts/backup.sh).

## 2. Database Role Separation (`mp_migrate` vs `mp_app` vs `mp_catalog`)

PostgreSQL starts with [`docker/postgres/prod-initdb/10-marketplace-prod.sh`](../docker/postgres/prod-initdb/10-marketplace-prod.sh) on first initialization and provisions three non-superuser `NOBYPASSRLS` roles:

1. **`mp_migrate`** — Owns the `marketplace` database and `public` schema. Runs schema migrations via `php artisan migrate --database=migrate --force`. It inherits the runtime role's row policies so data migrations can run with the system actor. Runtime containers have no migration credentials or owner role membership.
2. **`mp_app`** — Runtime role used by `app`, `queue`, and `scheduler` (`DB_CONNECTION=pgsql`). Holds data privileges only (`SELECT`, `INSERT`, `UPDATE`, `DELETE` on tables, `USAGE` and `SELECT` on sequences, and `EXECUTE` on helper functions) granted automatically via `ALTER DEFAULT PRIVILEGES FOR ROLE mp_migrate`. It cannot change the schema or disable RLS.
3. **`mp_catalog`** — Read-only role (`default_transaction_read_only = on`, `statement_timeout = 10s`) used by the `catalog` connection, with `SELECT` granted exclusively on public catalog projections.

## 3. Initial Provisioning

```bash
# On the deploy host inside the repository checkout:
cp .env.prod.example .env.prod
chmod 0600 .env.prod
```

Populate `.env.prod` with freshly generated cryptographically random secrets:
- `APP_KEY` (`php artisan key:generate --show` inside a container or `base64:$(openssl rand -base64 32)`)
- Distinct strong passwords for `DB_SUPERUSER_PASSWORD`, `DB_MIGRATE_PASSWORD`, `DB_PASSWORD`, and `DB_CATALOG_PASSWORD`
- Production `APP_URL`, `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`, `TURNSTILE_HOSTNAME`, and `MAIL_*` SMTP credentials. Session cookies are host-only and require HTTPS.
- Keep `PROXY_SUBNET` and `PROXY_GATEWAY` at their defaults unless they overlap an existing network. If you change them, use the address of the new egress bridge gateway as `PROXY_GATEWAY`.

Generate a separate high-entropy passphrase file (stored outside the repo, `chmod 0600`, e.g. `/etc/marketplace/backup.passphrase`) for [`scripts/backup.sh`](../scripts/backup.sh) and [`scripts/restore.sh`](../scripts/restore.sh).

## 4. Build Production Images & Boot Core Services

```bash
export DOCKER_CONTEXT=rootless

# Build the multi-stage production image (Vite assets + no-dev autoloaded PHP + production ini, non-root UID 33)
# and the isolated LibreOffice renderer:
docker compose -f compose.prod.yaml --env-file .env.prod build app office-renderer

# Start PostgreSQL and wait until healthy:
docker compose -f compose.prod.yaml --env-file .env.prod up -d --wait pgsql

# Run schema migrations using the privileged mp_migrate connection ONLY:
docker compose -f compose.prod.yaml --env-file .env.prod run --rm migrate

# Start the full stack (app, queue, scheduler, office-renderer, clamav, pgsql):
docker compose -f compose.prod.yaml --env-file .env.prod up -d
```

> **Note:** On the first boot, seed initial system data only if provisioning a fresh environment cleanly, then configure admin MFA (TOTP 2FA is mandatory for staff in `/admin`). Remove any temporary onboarding credentials immediately.

## 5. Caddy TLS Reverse Proxy Configuration

Configure `/etc/caddy/Caddyfile` (replace `marketplace.example.com`):

```caddyfile
marketplace.example.com {
    encode zstd gzip

    @buildAssets path /build/assets/*
    header @buildAssets Cache-Control "public, max-age=31536000, immutable"

    reverse_proxy 127.0.0.1:8080
}
```

Reload Caddy (`sudo systemctl reload caddy`) and confirm `/up` responds `200 OK` over HTTPS with a `Strict-Transport-Security` header. Caddy supplies the forwarded scheme and address for Laravel, which accepts those two headers only from the configured proxy address.

## 6. Deploying Releases

1. Back up database and storage before rolling out:
   `./scripts/backup.sh --passphrase-file /etc/marketplace/backup.passphrase --out-dir /var/backups/marketplace`
2. Pull verified tag / commit, verify build context clean, rebuild `app` and `office-renderer`:
   `docker compose -f compose.prod.yaml --env-file .env.prod build app office-renderer`
3. Run migrations strictly under `mp_migrate`:
   `docker compose -f compose.prod.yaml --env-file .env.prod run --rm migrate`
4. Recreate services with the new images:
   ```bash
   docker compose -f compose.prod.yaml --env-file .env.prod up -d app queue scheduler office-renderer
   ```
5. Verify `/up`, scheduled jobs (`schedule:list`), queue worker processing, and browser sign-in.
