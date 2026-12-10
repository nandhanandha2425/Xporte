<img src="assets/icon.svg" width="64" height="64" alt="">

# XPORTE

Created in [T3 Code](https://t3.codes).

A multivendor **B2B sourcing marketplace** MVP: vendors list products as White Labeling, Pre-Order and Ready to Ship
offerings; customers (guests or registered) request quotations; the marketplace admin mediates every exchange and
sends branded PDF quotations. Stack: Laravel 13, Filament 5 (admin `/admin`, vendor `/vendor`), Livewire 4 and
Tailwind CSS 4 storefront, PostgreSQL 18 with row-level security.

- Approved build plan (v2.1, source of truth): [docs/plan.md](docs/plan.md)
- Verified dependencies, image digests and checksums: [docs/dependencies.md](docs/dependencies.md)
- Production setup and operations: [Deployment](docs/deployment.md) and [Runbook](docs/runbook.md)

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

### Demo catalog

To try the storefront on an empty local database, add four fictional suppliers and products:

```sh
./dev artisan db:seed --class=DemoCatalogSeeder
```

Each product goes through the real upload scan, approval and publishing steps, so the stack must be running
(`./dev up`). The seeder also adds sample FAQs and placeholder Terms and Privacy pages, which say they are not real.
It refuses to run in production and skips itself if the demo suppliers already exist.

For the fashion sourcing catalog (Leather Garments, Knitwear, Outerwear, Apparel, Bags & Accessories, with category
filters, six suppliers and eleven products) run:

```sh
./dev artisan db:seed --class=FashionCatalogSeeder
```

It can run on top of the first sample catalog: that catalog's products, suppliers and categories are then hidden from
the storefront. Buyer filters (material, fit, season…) are set per top-level category in the admin panel under
Categories; suppliers fill them in as product specifications with the same names, for example "Material: Cotton, Linen".
After pulling this change, run `./dev artisan migrate` and `./dev artisan catalog:rebuild`.

### Customer website and public API

The website (http://127.0.0.1:8080) has the home page, all products, categories (`/categories`, `/categories/{slug}`),
the sourcing-type pages (`/white-labeling`, `/pre-order`, `/ready-to-ship`), product and supplier pages
(`/products/{slug}`, `/suppliers/{slug}`), quotation requests and tracking, Become a supplier, About, FAQs,
Contact, Terms and Privacy, sign-in and registration, the account and the wishlist. About, Terms and Privacy come from
the admin panel's content pages; until those are published, About shows a built-in description and Terms and Privacy
show a "being prepared" notice that search engines are told not to index.

The read-only JSON API v1 serves the public catalog (120 requests a minute per IP address):

| Endpoint | Returns |
|---|---|
| `GET /api/v1/categories` | Categories with their subcategories |
| `GET /api/v1/products` | Products, with the website's filters: `q`, `category`, `supplier`, `offering`, `origin`, `verified`, `max_moq`, `min_price`, `max_price`, `sort`, `per_page` (up to 48) |
| `GET /api/v1/products/{slug}` | One product with each sourcing option's customer terms |
| `GET /api/v1/suppliers/{slug}` | A supplier's public profile (never contact details) |
| `GET /api/v1/search/suggest?q=…&category=…` | Search suggestions: products, categories and suppliers |

`/sitemap.xml` lists indexable public pages, published products, and suppliers, up to the sitemap limit of 50,000
URLs. `/robots.txt` blocks all crawling outside production.

### Everyday commands

| Command | What it does |
|---|---|
| `./dev artisan …` | Artisan inside the PHP container |
| `./dev composer …` / `./dev npm …` | Composer / npm inside containers |
| `./dev test` | Pest test suite (`--coverage` turns on pcov; `--parallel` runs 8 workers, one per pre-created test database) |
| `./dev test --group=browser` | Pest Browser and axe in the separate Chromium test container |
| `./dev coverage` | Run PHP tests and check that Pricing, Quotations, Moderation, Products and Policies each reach 90% line coverage |
| `./dev test-mutations` | Verify targeted mutation tests for pricing and the quotation workflow in a separate test database |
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
