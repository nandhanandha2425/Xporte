# Dependency register

Evidence for every dependency that went through the verification gate (docs/plan.md §2.4, v2.1 correction #10).
Versions in the plan are only a starting point. Each install was checked against official sources first, and the
results are recorded here. Re-run the automated parts with `./dev audit` (OP-02).

**Last full verification:** 2026-12-07 (Phase 5).

## The gate

| Step | How it is checked |
|---|---|
| 1. Source | Official publisher and repository (Packagist `source`, npm `repository`, Docker Official Images / project-owned Docker Hub namespaces, moby git tag, Arch signed repositories, PECL); no look-alike names |
| 2. Compatibility | `composer update --dry-run` / `npm install --dry-run` inside the containers, against PHP 8.4, Laravel 13 (and Filament 5 / Livewire 4 once installed) |
| 3. Licence | Libraries packaged into the application: MIT, BSD, Apache-2.0, ISC, 0BSD, OFL (fonts), BlueOak, CC0. LGPL only where the plan says so (dompdf, Phase 5). GPL/AGPL never. Exceptions are listed below and in `scripts/check-*-licenses.*`. |
| 4. Maintained | A release in the last 12 months, or an active repository, and no abandonment notice (`composer audit` fails on abandoned packages) |
| 5. Security | `composer audit` and `npm audit` clean; Packagist and GitHub advisory databases reviewed for the chosen versions |
| 6. Pinned | `composer.lock` and `package-lock.json` committed; images pinned by digest; downloads checksummed (`scripts/check-pinning.py`) |

## Host components (installed in Phase 0)

| Component | Version | Source and verification |
|---|---|---|
| rootlesskit | 3.3.0-1 | Arch Linux `[extra]`, installed with `pacman -S --needed rootlesskit`; package signature verified by pacman. Uses the built-in gvisor-tap-vsock network driver, so slirp4netns isn't needed. |
| `dockerd-rootless.sh` | moby `docker-v29.9.2` | `https://raw.githubusercontent.com/moby/moby/docker-v29.9.2/contrib/dockerd-rootless.sh`; the tag resolves to commit `0367cbeb49b9d98cb0b4f51e95f7b54b4803e76c`, which matches the installed dockerd build. SHA-256 `200203633806081a401e60aefdf68a8fa73fc7dc80aa854c52a69d47710a3488`. Read in full before running. |
| `dockerd-rootless-setuptool.sh` | moby `docker-v29.9.2` | Same tag. SHA-256 `1c9f0dc93ebb3d75255254ec760d26a912affba7f329ab8abffe8e25eb0b3f94`. Read in full before running; it writes only to the user's home and systemd user units. |
| Docker Engine / CLI | 29.9.2 | Already installed (Arch package). Unchanged, except that the user-level rootless daemon is now in use. |
| Docker Compose / Buildx | 5.6.1 / 0.38.1 | Already installed (Arch packages). |

The scripts live in `~/.local/lib/docker-rootless/` (mode 700). `scripts/check-pinning.py` re-hashes them against this
file.

## Container images

All six are pinned by multi-architecture index digest in `compose.yaml` and `docker/php/Dockerfile`. The digests
were re-checked against Docker Hub on 2026-12-04.

| Image | Digest | Publisher | Pushed | Licence | Use |
|---|---|---|---|---|---|
| `php:8.4.28-cli-trixie` | `sha256:150f2510d8d74a01a9dffa2fcaf1ec59050b9b8d6cf5c29ffa32b668f4fa0f01` | Docker Official Images | 2026-11-26 | PHP-3.01 | Base of the PHP image. 8.4.28 (released 19 Nov 2026) is the latest 8.4 on php.net; the plan's 8.4.23 was stale. |
| `composer:2.11.3` | `sha256:5b2137f112f939a92788ceb5e55f54859d9dbf467a44037cf7760bdda949f365` | Docker Official Images | 2026-11-27 | MIT | Only `/usr/bin/composer` is copied into the PHP image. |
| `postgres:18.7-alpine3.24` | `sha256:0115267ab5a509022df9319c77be365cef335adb71556c75f60f5360ee247e71` | Docker Official Images | 2026-11-21 | PostgreSQL | Database. Runs as `postgres` (uid 70) with no capabilities, on the internal network only. |
| `clamav/clamav:1.5.5` | `sha256:cc5dfc094ba3afcec914ce00a860e9263d24ac6625131fc69c943cdd2bae5f56` | ClamAV project (Cisco Talos), "the official Alpine-based Docker images for the ClamAV project" | 2026-11-30 | GPL-2.0 (separate service) | Upload malware scanning. Runs unprivileged via `/init-unprivileged`. |
| `axllent/mailpit:v1.34.1` | `sha256:1c0beb8db617aa61841cfcbb166529a6c246f606059038e3b0bf08d609fbfb3d` | Mailpit author's namespace | 2026-11-30 | MIT | Development mail catcher. Runs as `nobody`, version check off. |
| `node:26.14.0-trixie-slim` | `sha256:0266f6c9d930c7e62881a56f737231ea23fc02b0e96703da0784a09032f71389` | Docker Official Images | 2026-12-01 | MIT (Node.js) | npm and Vite. Node 26 "Lithium" is the current LTS per nodejs.org. |

**Licence note on tools.** ClamAV and some Debian tools in the PHP image (poppler-utils, exiftool) are under GPL-family
licences. The plan approves them explicitly, and the application uses them only as **separate programs**: over the
clamd network protocol, or as subprocesses. They are never linked into or bundled with application code. The §2.4
allowlist governs libraries packaged into the application. If a production image is ever given to third parties,
the corresponding source-offer obligations will be met in Phase 6.

### Inside the PHP image (`docker/php/Dockerfile`)

- **PHP extensions** compiled from PHP's own source with `docker-php-ext-install`: bcmath, exif, gd (FreeType, JPEG,
  WebP), intl (ICU 76.1), pcntl, pdo_pgsql (libpq 17.12, compatible with the PostgreSQL 18 server), zip. OPcache is
  already part of the base image.
- **pcov 1.0.12** (dev target only). From PECL: `https://pecl.php.net/get/pcov-1.0.12.tgz`, licence PHP-3.01, released
  2024-12-04. The build verifies SHA-256 `23255c8c9335a9636ccb743f5302436a97a582a0bbde9869485be911bbc15da8` before
  compiling (trust on first use, recorded here). There's no release in the last 12 months, but the repository
  (krakjoe/pcov) is active (last push 2026-11-25) and not archived. It is development-only and compiles and loads
  cleanly on 8.4.28. Accepted as a maintenance exception.
- **Debian trixie packages**, from the signed Debian repositories through apt:

  | Package | Version | Purpose |
  |---|---|---|
  | tesseract-ocr / tesseract-ocr-eng | 5.5.0-1+b1 / 1:4.1.0-2 | OCR of images and rendered PDF pages |
  | zbar-tools | 0.23.93-8 | QR code and barcode detection (`zbarimg`) |
  | poppler-utils | 25.03.0-5+deb13u4 | `pdftotext`, `pdftoppm`, `pdfinfo` |
  | libimage-exiftool-perl | 13.25+dfsg-1 | Metadata removal |
  | qpdf | 12.2.0-1 | PDF structure and encryption checks, metadata removal |
  | libicu76, libpq5, libzip5, libwebp7 | 76.1-4, 17.12-0+deb13u1, 1.11.3-2, 1.5.0-0.1 | Extension runtime libraries |

## PHP packages (Composer)

There are 128 packages in `composer.lock` (77 runtime, 51 development). `composer audit` reports no advisories and
no abandoned packages. All licences are on the allowlist (`scripts/check-composer-licenses.php`).

| Package | Version | Licence | Released | Notes |
|---|---|---|---|---|
| laravel/framework | 13.45.0 | MIT | 2026-12-01 | Constraint `^13.45`. Packagist lists advisories that affect earlier 13.x releases (for example CVE-2026-142610, `>=13.0.0,<13.44.1`), so the floor sits above them. |
| laravel/tinker | 3.2.0 | MIT | 2026-11-11 | From the skeleton |
| laravel/pail | 1.3.0 | MIT | 2026-11-09 | Dev: log tailing (`./dev artisan pail`) |
| laravel/pint | 1.32.3 | MIT | 2026-11-11 | Dev: code style |
| larastan/larastan | 3.15.0 | MIT | 2026-11-11 | Dev: static analysis (PHPStan 2.4.0), level 8 |
| pestphp/pest | 5.3.7 | MIT | 2026-11-16 | Dev: tests. Requires PHP ^8.4 and PHPUnit ^13.4.7 (PHPUnit 13.4.7 installed, clear of CVE-2026-119193, which affects 13.4.0–13.4.3) |
| pestphp/pest-plugin-laravel | 5.0.1 | MIT | 2026-07-29 | Dev: requires laravel/framework ^13.23 |
| nunomaduro/collision | 8.9.6 | MIT | 2026-11-10 | Dev |
| mockery/mockery | 1.6.15 | BSD-3-Clause | 2026-08-19 | Dev |
| fakerphp/faker | 1.24.1 | MIT | 2024-11-21 | Dev: test data (`en_IN`). There's no release in the last 12 months, but the repository is active (last push 2026-11-18), not archived and has no advisories. Accepted as a maintenance exception; it isn't installed in production (`--no-dev`). |

Notable transitive packages: phpunit/phpunit 13.4.7, brianium/paratest 7.29.0, symfony/* 8.2.0, nesbot/carbon
3.15.2, guzzlehttp/guzzle 8.6.2, and brick/math 1.0.0 (money arithmetic in Phase 5 is already present through
ramsey/uuid).

Composer configuration hardening (`composer.json`):

- `platform.php` is pinned to 8.4.28.
- `audit.abandoned` is `fail`.
- Only the Pest plugin may run (`php-http/discovery` is disabled).
- Each PHP extension the application needs is declared as `ext-*`.

## npm packages

There are 77 entries in `package-lock.json` (lockfile v3, with a sha512 integrity hash for every package). They are
installed with lifecycle scripts disabled (`.npmrc`: `ignore-scripts=true`). `npm audit` reports 0 vulnerabilities.

| Package | Version | Licence | Published | Notes |
|---|---|---|---|---|
| vite | 8.4.1 | MIT | 2026-12-02 | GitHub lists advisories for vite up to 8.3.2 (including high-severity GHSA-587h-7wmj-h5pm) and for 8.4.0-beta.1. None affect 8.4.1. |
| laravel-vite-plugin | 3.2.1 | MIT | 2026-11-04 | Peer: vite ^8. No reviewed advisories. |
| tailwindcss / @tailwindcss/vite | 4.3.5 | MIT | 2026-11-06 | No reviewed advisories |

**Licence exception, build-time only:** `lightningcss` 1.33.0 and its platform binaries are MPL-2.0. They are a direct
dependency of vite 8 and of @tailwindcss/node 4, so the approved stack can't avoid them. They run only while CSS is
built, are never shipped with the application, and the generated CSS is not covered by the MPL. Recorded in
`scripts/check-npm-licenses.mjs`.

## Removed from the Laravel 13.11.0 skeleton

The skeleton was downloaded with `composer create-project laravel/laravel:13.11.0 --no-install --no-scripts`. Its
`package.json`, `composer.json`, `vite.config.js`, `.env.example` and `phpunit.xml` were cross-checked byte for byte
against the `v13.11.0` tag on GitHub.

| Item | Why it was removed |
|---|---|
| `AGENTS.md`, `CLAUDE.md` ("Laravel Boost guidelines") | They tell AI agents to install PHP on the host with `curl … \| bash` and to add Laravel Boost. That conflicts with the container-only, verify-before-install rules. |
| laravel/pao | Reformats test output for AI agents; not needed |
| phpunit/phpunit ^12.5 | Pest 5 brings PHPUnit 13.4 |
| concurrently, @laravel/multiplex, the `setup`/`dev` Composer scripts | Run PHP, queue and Vite on the host. Replaced by `./dev` and the compose services. |
| The Bunny font provider in `vite.config.js` and `@fonts` in the placeholder page | Downloads font files from fonts.bunny.net during `vite build`, which is neither pinned nor checksummed. Inter is self-hosted from `resources/fonts` instead (see [Phase 4 storefront assets](#phase-4-storefront-assets-2026-12-05)). |

## Rejected during planning (still applies)

- **laravel/fortify:** no tagged release supports Laravel 13.
- **spatie/laravel-pdf 2.14:** no Laravel 13 support.
- **mpdf:** GPL-2.0-only.
- **laravel/sail:** its non-root container user breaks file ownership under rootless Docker.
- **filament-shield:** not needed.

## Phase 1 lock file verification (2026-12-04)

The inherited Phase 1 lock file was checked against Packagist release metadata and inside the rootless PHP 8.4.28 container. Composer accepted the platform requirements and the locked dry run required no changes. The locked audit reported no advisories or abandoned packages. The project licence check passed. This is a verification of the existing lock file.

- Filament 5.12.4 and its Media Library and Settings plugins use MIT. Filament Support accepts Laravel 13 and Livewire 4.4.9 or later. Filament supplies the authenticator and QR dependencies through Composer. [Filament](https://packagist.org/packages/filament/filament) · [Support](https://packagist.org/packages/filament/support) · [Media Library plugin](https://packagist.org/packages/filament/spatie-laravel-media-library-plugin) · [Settings plugin](https://packagist.org/packages/filament/spatie-laravel-settings-plugin)
- Livewire 4.4.11 uses MIT and supports the Laravel 13 Illuminate components. [Livewire](https://packagist.org/packages/livewire/livewire)
- Spatie Permission 8.5.2, Activity Log 5.1.6, Settings 3.10.3 and Media Library 11.23.15 use MIT and support Laravel 13. Activity Log requires PHP 8.4. [Permission](https://packagist.org/packages/spatie/laravel-permission) · [Activity Log](https://packagist.org/packages/spatie/laravel-activitylog) · [Settings](https://packagist.org/packages/spatie/laravel-settings) · [Media Library](https://packagist.org/packages/spatie/laravel-medialibrary)

## Phase 2 Office rendering (2026-12-04)

Debian trixie’s signed repositories provide the headless Writer and Calc packages. The image uses the exact security build `4:26.8.3.1-0+deb13u1`. The Debian security tracker lists the current trixie build as fixed for its outstanding actionable advisories, with two older issues listed as unimportant. The Docker build simulates the package install before installing it. [Writer package](https://packages.debian.org/trixie/libreoffice-writer-nogui) · [Calc package](https://packages.debian.org/trixie/libreoffice-calc-nogui) · [Debian security tracker](https://security-tracker.debian.org/tracker/source-package/libreoffice)

LibreOffice is an MPL 2.0 process in a separate rootless container. The container runs as an unprivileged user with a read-only root, no network, a bounded temporary filesystem and one private spool shared with the queue worker. It receives Office files after malware and archive checks. It returns PDF renditions for full page scans. [LibreOffice licensing](https://www.libreoffice.org/licenses/) · [Headless command parameters](https://help.libreoffice.org/latest/en-US/text/shared/guide/start_parameters.html)

## Phase 4 storefront assets (2026-12-05)

### Inter font (self-hosted, OFL-1.1)

The storefront's only web font is Inter 4.1. It is served from the application's own build output, and nothing is
fetched from a font CDN.

| File | Upstream file at tag `v4.1` | Git blob hash (same as upstream) | SHA-256 |
|---|---|---|---|
| `resources/fonts/InterVariable.woff2` (352,240 bytes) | `docs/font-files/InterVariable.woff2` | `5a8d3e72ad7ffb62af3b146e1b1f54ab5813a212` | `693b77d4f32ee9b8bfc995589b5fad5e99adf2832738661f5402f9978429a8e3` |
| `resources/fonts/OFL-Inter.txt` | `LICENSE.txt` | `9b2ca37b3ffc77391d8b2ebef4a974ef32bf46ea` | `262481e844521b326f5ecd053e59b98c8b2da78c8ee1bdbb6e8174305e54935a` |

- **Source:** the designer's official repository, [rsms/inter](https://github.com/rsms/inter), tag `v4.1` (commit
  `e3a3d4c57d5ecc01453a575621882a384c1995a3`). Checked on 2026-12-05: `git hash-object` of each local file equals
  the blob hash that the GitHub contents API reports for that tag.
- **Licence:** SIL Open Font License 1.1, which is on the allowlist for fonts. The licence text ships next to the font.
- **Coverage:** includes the Indian rupee sign (U+20B9) used in every storefront price.
- **Instead of `@fontsource-variable/inter`:** the plan named that npm repackaging. The file is taken from the
  designer's repository instead, so the build gains no npm package. Vite fingerprints it into `public/build/assets`.
- **Size:** 344 KiB for every weight in one file, loaded with `font-display: swap`. If the Phase 6 Lighthouse run
  flags it, switch to unicode-range subsets (Basic Latin plus the currency block that holds ₹).
- `./dev audit` compares both SHA-256 values with this file (`scripts/check-pinning.py`).

### Demo catalog and images (development only)

`DemoCatalogSeeder` publishes four fictional suppliers and products through the real workflow: upload, malware and
contact-information scans, staff approval and the public catalog projection. It refuses to run in production and does
nothing if the demo suppliers already exist. Supplier emails use the reserved `.invalid` domain, and phone numbers,
names and stock locations are placeholders that tests check never reach public pages.

The demo product photos (`database/seeders/demo/*.jpg`) and the default home hero image
(`public/images/storefront/sourcing-warehouse*.webp`) were AI-generated for this project. They contain no text,
logos or real brands. The hero image is shown only while no home banner is set in the admin panel. Replace both with
licensed photography before launch.

`FashionCatalogSeeder` (extends `DemoCatalogSeeder`) adds the five fashion categories with their buyer filters, six
fictional suppliers and eleven products. Ten of its product images (`database/seeders/fashion/*.jpg`, 1200x900) are
Unsplash photographs, used under the Unsplash License (free for commercial use, no attribution required), downloaded
on 2026-12-10, cropped and stripped of metadata. Photo ids on unsplash.com/photos/: leather-biker-jacket `3OFBcQQTN64`
(Derick McKinney), leather-trench-coat `my5cwTzhmNI` (Priscilla Du Preez), merino-crew-sweater and cable-knit-cardigan
`3FQBV3LvrDM` (Katya Azimova, two crops), waterproof-rain-parka `bCdHl255ZGU` (Mor Shani), linen-camp-shirt
`FTOUpnBDpwA` (Mario Gogh), leather-handbag `hCG34GSdYTA` (Kristian Bogh), block-print-cotton-dress `MhdJzuTWUDY`,
organic-cotton-romper `72l_I4s-hss`, canvas-backpack `GeGdEAo7g30` (photographers not recorded for the last three).
They are stand-ins chosen for look and category fit, not shots of these exact products: several show a different
colour or a rail of similar garments. `down-puffer-jacket.jpg` is still a flat illustration drawn by
`database/seeders/fashion/generate-images.py` (original artwork, no third-party assets) because no suitable free photo
was found. Replace all of them with the suppliers' own product photography before launch. No package was added.

The home banner video (`public/videos/showroom-hero.mp4`, about 1.8 MB, 16 s) was made with the system ffmpeg from the
home hero image (`public/images/storefront/showroom-hero.webp`, itself AI-generated for this project): a slow
push-in with a gentle light shift, played forward and then in reverse so it loops without a jump. It is a placeholder,
not a 3D render or real footage; replace it with licensed showroom footage (H.264 MP4, ideally under 3 MB) before launch.
The page only starts it for visitors who have no reduced-motion or data-saver preference, on screens 640 px or wider.

The five "Browse categories" covers (`public/images/storefront/categories/*.webp`, 1200 px wide, 30-170 KB each) are
photographs from Unsplash, used under the Unsplash License (free for commercial use, no attribution required, but
photos may not be resold unmodified as a collection). They were downloaded on 2026-12-10, cropped to landscape,
re-encoded to WebP and stripped of metadata. Sources (photo ids on unsplash.com/photos/): leather-garments
`3OFBcQQTN64` (Derick McKinney), knitwear `3FQBV3LvrDM` (Katya Azimova), outerwear `my5cwTzhmNI` (Priscilla Du Preez),
apparel `pkOSF1frs1g` (Samuel Sng), bags-accessories `MmauxxZGg4A` (photographer not recorded). None shows a
recognisable person, logo or brand. Replace them with the company's own category photography before launch if the
brand wants a consistent look. No package was added.

## Phase 4 site pages (2026-12-07)

The storefront pages and API use the existing application dependencies.

| Need | Decision |
|---|---|
| `sitemap.xml` | Written by `SitemapController` with PHP's built-in XMLWriter extension (enabled in the official PHP image). **spatie/laravel-sitemap is not installed**: its value is crawling a site to discover pages, which pulls in spatie/crawler and an HTTP client chain, while our sitemap is a direct list of public catalog rows. |
| `robots.txt` | Served by `RobotsController` (production rules, or `Disallow: /` everywhere else). The static `public/robots.txt` from the Laravel skeleton was removed so the route is reached. |
| Contact form spam controls | Built in: a hidden field, an encrypted start time with a minimum and maximum age, per-IP and per-email rate limits and the blocklist (`App\Domain\Security\Blocklist`). spatie/laravel-honeypot is reconsidered with the Phase 5 quote form. |
| Search suggestions, mega-menu, wishlist hearts | Plain JavaScript in `resources/js/app.js` (2.9 KB gzipped for the whole storefront script). |

### Browser and accessibility tests (development only)

Checked against Packagist and the tagged source on GitHub on 2026-12-07:

- **pestphp/pest-plugin-browser v5.2.0** (MIT, commit `2b5c7b51bceba3a04a5ca1c5e3f0bb236f544357`) is pinned in the
  Composer development lock. It supports PHP 8.4 and Pest 5. PHP's `sockets` extension is built in the development
  stage. Its bundled **axe-core 4.10.3** (`resources/js/axe.min.js`) is covered by the owner's 2026-12-07 approval for
  MPL-2.0 in development test tools. Production Composer installs omit development dependencies.
- **Playwright 1.65.2** and its matching `playwright-core` (Apache-2.0) are pinned in the npm development lock with
  registry SHA-512 integrity. Upstream supports Node 26 and Debian 13. The `browser-test` image copies Node from the
  same pinned image used by the build and installs Chromium's shared libraries from Debian's signed repositories.
- **Chrome for Testing headless shell 159.0.8154.6**, Playwright revision `1255`, is installed in the browser test
  stage only. The archives come from Google's Chrome for Testing storage. Each SHA-256 below was computed after
  matching the archive to the `x-goog-hash` MD5 sent by Google. Docker checks the SHA-256 before extraction.

| Chrome for Testing archive path | SHA-256 |
|---|---|
| `linux64/chrome-headless-shell-linux64.zip` | `77a6442fd3c8acd3bef9e1067fc26f5ef464277d22f0e8cb58dc3e4077a3e458` |
| `linux-arm64/chrome-headless-shell-linux-arm64.zip` | `e1262e9f4f244c441dcb54aa0e9abe4cf7b266ab02dc666fd975bd55aba9b3dc` |

Browser tests access the local test application and PostgreSQL on the internal Docker network. The test container
has no published ports or external network access. [Pest package metadata](https://packagist.org/packages/pestphp/pest-plugin-browser#v5.2.0) ·
[Playwright browser manifest](https://github.com/microsoft/playwright/blob/v1.65.2/packages/playwright-core/browsers.json) ·
[Chrome for Testing availability](https://googlechromelabs.github.io/chrome-for-testing/) · [axe-core licence](https://github.com/dequelabs/axe-core/blob/v4.10.3/LICENSE)

## Phase 5 quotations and PDF generation (2026-12-07)

Added quotation PDF rendering and self-hosted PDF font support. Installed packages verified in the rootless PHP 8.4 container (`./dev audit`, `scripts/check-composer-licenses.php`, `scripts/check-pinning.py`):

| Package | Version | Licence | Released | Notes |
|---|---|---|---|---|
| `barryvdh/laravel-dompdf` | 3.1.2 | MIT | 2026-02-21 | Quotation offer PDF generation wrapper |
| `dompdf/dompdf` | 3.1.6 | LGPL-2.1 | 2026-07-20 | Approved PDF renderer exception in `scripts/check-composer-licenses.php` |
| `dompdf/php-font-lib` | 1.0.2 | LGPL-2.1-or-later | 2026-01-20 | Dompdf font component exception in `scripts/check-composer-licenses.php` |
| `dompdf/php-svg-lib` | 1.0.2 | LGPL-3.0-or-later | 2026-01-02 | Dompdf SVG component exception in `scripts/check-composer-licenses.php` |
| `masterminds/html5` | 2.12.0 | MIT | 2026-10-25 | Transitive HTML5 parser for Dompdf |
| `sabberworm/php-css-parser` | 9.5.0 | MIT | 2026-09-20 | Transitive CSS parser for Dompdf |

### Noto Sans font (self-hosted PDF font, OFL-1.1)

Bundled in `resources/fonts/` for offline Dompdf rendering of INR (`₹`) and Latin commercial PDFs without external network fetches.

| File | Git blob hash | SHA-256 |
|---|---|---|
| `resources/fonts/NotoSans-Regular.ttf` (569,208 bytes) | `d55220958aa51eeeb85048d746eabe43d2cd9f14` | `b85c38ecea8a7cfb39c24e395a4007474fa5a4fc864f6ee33309eb4948d232d5` |
| `resources/fonts/OFL-NotoSans.txt` (4,377 bytes) | `c82d72e422e2d08c5ab439b6bac7c2177ea0c565` | `0dab92d0544f7b233403f14b84a663bdbfa746982eda629e7f4f9ffe1b036feb` |

- **Licence:** SIL Open Font License v1.1 (`resources/fonts/OFL-NotoSans.txt`, Copyright 2018 The Noto Project Authors, `github.com/googlei18n/noto-fonts`).
- **Verification:** SHA-256 checksums checked by `scripts/check-pinning.py`.

## Planned for later phases (verified again when installed)

| Phase | Packages |
|---|---|
| — | All planned Phase 5 packages are either built in (`QuotationSpamGuard`) or installed above (`barryvdh/laravel-dompdf`). |

### Phase 6 production PHP image

The production web container uses Docker's official `php:8.4.28-apache-trixie` image, pinned to
`sha256:95c1a1dfaaffef4bcfee563838c50620457a3c00196c4bf5ddb66934d707fea2`.
The manifest digest was verified against Docker Hub with `docker buildx imagetools inspect`.
It runs Apache on port 8080 as UID/GID 33 and uses the same PHP extensions and Debian moderation tooling as development. Apache's bundled Brotli module compresses CSS and JavaScript responses for supporting clients.
See the [official PHP image documentation](https://hub.docker.com/_/php), [Apache Brotli module documentation](https://httpd.apache.org/docs/2.4/mod/mod_brotli.html), [NOTICE](../NOTICE), and [docs/lgpl-source-offer.md](lgpl-source-offer.md).
