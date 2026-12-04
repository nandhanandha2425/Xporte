<img src="assets/icon.svg" width="64" height="64" alt="">

# Multivendor Ecommerce Website

Created in [T3 Code](https://t3.codes).

A multivendor **B2B sourcing marketplace** MVP: vendors list products as White Labeling, Pre-Order and Ready to Ship
offerings; customers (guests or registered) request quotations; the marketplace admin mediates every exchange and
sends branded PDF quotations. Stack: Laravel 13, Filament 5 (admin `/admin`, vendor `/vendor`), Livewire 4 and
Tailwind CSS 4 storefront, PostgreSQL 18 with row-level security.

- Approved build plan (v2.1, source of truth): [docs/plan.md](docs/plan.md)
- Verified dependencies, image digests and checksums: [docs/dependencies.md](docs/dependencies.md)

## Local development

Everything runs in containers under **rootless Docker**: no PHP, Composer or Node on the host, no `docker` group
membership, and the system Docker socket is left untouched (plan §2).

### Prerequisites

- Rootless Docker running as a systemd user service, CLI context `rootless`, with Compose v2 and Buildx.
- Python 3 (only for the read-only `./dev doctor` and `./dev audit` checks).
- Free local ports 8080 (app), 8025 (Mailpit) and 5174 (Vite).

### First run

```sh
./dev setup   # .env with random local passwords, PHP image, dependencies, migrations, front-end build
./dev up      # app, queue, scheduler, PostgreSQL, ClamAV and Mailpit
```

- App: <http://127.0.0.1:8080>
- Outgoing email (Mailpit): <http://127.0.0.1:8025>
- Vite dev server with hot reload: `./dev vite` (<http://127.0.0.1:5174>), stop with `./dev vite stop`

### Everyday commands

| Command | What it does |
|---|---|
| `./dev artisan …` | Artisan inside the PHP container |
| `./dev composer …` / `./dev npm …` | Composer / npm inside containers |
| `./dev test` | Pest test suite (`--coverage` turns on pcov) |
| `./dev pint` / `./dev phpstan` | Code style (Pint) / static analysis (Larastan, level 8) |
| `./dev psql` | psql as the application role `mp_app` |
| `./dev logs [service]` | Follow logs |
| `./dev doctor` | OP-01: least-privilege and container-hardening checks |
| `./dev audit` | OP-02: advisories, licence allowlist, lock files, digests, checksums |
| `./dev check` | The full phase gate (Pint, Larastan, tests, audit, doctor) |
| `./dev check-secrets` | Scan staged changes for local secrets before a commit |
| `./dev down` | Stop the stack; data stays in named volumes |

### Services

| Service | Purpose | Reachable from the host |
|---|---|---|
| `app` | Laravel development server (PHP 8.4) | 127.0.0.1:8080 |
| `queue` | Background jobs: upload scanning, PDFs, notifications | no |
| `scheduler` | Scheduled tasks; no internet access | no |
| `pgsql` | PostgreSQL 18; roles `mp_app` (owner) and `mp_catalog` (read-only catalog); no internet access | no, use `./dev psql` |
| `clamav` | Malware scanning for uploads | no |
| `mailpit` | Catches every outgoing email | 127.0.0.1:8025 |
| `node` / `vite` | npm and the Vite dev server, on demand | 127.0.0.1:5174 (`vite`) |

### Security notes

- Every container runs with `no-new-privileges`, all Linux capabilities dropped, a read-only root filesystem, memory
  and process limits, ports bound to 127.0.0.1 only and no Docker socket mounts. Third-party images are pinned by
  digest.
- `.env` holds the local secrets. `./dev setup` creates it with mode 600 and it is git-ignored. Never commit it.
- npm lifecycle scripts are disabled (`.npmrc`). Every new dependency goes through the verification gate in plan
  §2.4 and is recorded in `docs/dependencies.md`.
- Times are stored in UTC and shown in IST. Money is INR with Indian digit grouping (`en_IN`).
