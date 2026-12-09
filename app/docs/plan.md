# Plan v2: Multivendor B2B Sourcing Marketplace (MVP)

## Context
This is the second version of the build plan for the B2B sourcing marketplace: Alibaba-style sourcing and quotations, Meesho-style simplicity, with the admin handling every quotation between customers and vendors. It adds the 15 improvements you asked for. The repo still holds only the T3 README and icon, so this is a new build. **Nothing exists yet to reuse**; reuse comes from Filament and Spatie packages.

**What changed since v1.** Where v2 differs from an answer you gave earlier, v2 wins.

| # | Area | v1 | v2 |
|---|---|---|---|
| 1 | Quote access | Account required | Guests and registered customers. Guests confirm their email with a one-time code (OTP). Spam is blocked by Turnstile, a honeypot field, rate limits and a blocklist |
| 2 | Editing a live product | Hidden until re-approved | Each edit becomes a new revision. The live version stays up and is swapped in one step on approval |
| 3 | Pricing | Vendor's indicative price shown | Vendor's internal price plus a % and fixed markup gives the customer price. GST and shipping are added in the offer |
| 4 | Quotation PDFs | – | A branded PDF for each offer revision, never changed after sending |
| 5 | Quotation management | Statuses only | Follow-up dates, vendor deadlines with reminders, internal notes, automatic expiry |
| 6 | Offerings | Own terms per offering, stock per product | Each offering type has its own price, MOQ, lead time and inventory |
| 7 | Vendor tools | – | Duplicate a product, preview any revision |
| 8 | Privacy | Data objects + tests | Enforced in the database, in access rules and in every API response |
| 9 | Moderation | Text only | Text, OCR on images, QR codes, documents, YouTube details |
| 10 | Communication | Two message channels | Strict admin relay, contact-free vendor briefs, no direct customer-vendor path |
| 11 | Website | Standard | Premium design system, a design sign-off before building all pages, speed and accessibility targets |
| 12 | Dependencies | Spot checks | A verification gate before every install, recorded in a register |
| 13 | Docker | `docker` group + socket permission | Rootless Docker: no group membership, system socket untouched |
| 14 | Tests | Key flows | An acceptance-test list covering every workflow, access rule and privacy rule |
| 15 | Git | Commit per phase | Commit and local tag per phase, nothing pushed |

**Not in the MVP:** cart, payments, order management, commissions, settlements, shipping integration. Also left for later: GST invoicing, product comparison, bulk upload, RFQ marketplace, multiple languages, mobile app, SMS codes, Meilisearch.

## 0. v2.1 final corrections (approved; these override anything below)
1. **Vendor pricing access**
   - Vendors can see and edit only their own internal prices: offering prices, tiers, sample prices and their own quotation responses.
   - They never see other vendors' prices or responses. They aren't told whether other vendors were asked.
   - They never see markup rules, customer offer lines, margins or final accepted prices.
   - Enforced by row-level security (item 7), policies, field-level rules and test PC-06.
   - The public catalog shows indicative customer prices to everyone. A setting, "Show indicative prices publicly" (on by default), lets the admin switch to "Price on request" if a vendor working out the markup on their own listing becomes a concern.
2. **Validation throughout the quotation workflow** (`QuotationRules`)
   - **On submission:**
     - The product must be published and its vendor approved and not suspended.
     - The offering must exist in the live revision and not be paused.
     - Quantity must be at least the offering's MOQ.
     - Ready to Ship: quantity no more than available stock.
     - Pre-Order: quantity no more than the remaining capacity.
     - White Labeling: quantity no more than the monthly capacity, when one is set.
     - An expected date earlier than the minimum lead time gives a warning.
   - **On assignment:** the vendor must be approved and not suspended.
   - **On vendor response:** the request must still be open, the vendor approved, the response's validity date not in the past, and the MOQ consistent.
   - **On sending an offer:** the validity date must be in the future, and each line must use a response that is still valid. Quantity must be at least the MOQ unless the admin gives a reason to override.
   - **On acceptance:** the offer must be the latest sent revision and not expired, the quotation status must allow acceptance, the supplying vendor must still be approved, and the offering must still be live. If any check fails, the admin must re-quote.
   - Every failed check shows a clear message. Admin overrides are deliberate, need a reason and are written to the audit log.
3. **GST and place of supply are configurable**
   - Nothing is hard-coded. A tax profile in Settings holds:
     - the marketplace's GSTIN(s) and registered state(s);
     - state and union-territory codes (UTGST applies in union territories);
     - the list of GST rates;
     - the default rule.
   - `PlaceOfSupplyResolver` only *suggests* a treatment, from a configurable strategy (for example, the registered bill-to party's state for bill-to/ship-to B2B supplies, or zero-rating for export and SEZ). It shows the basis for its suggestion.
   - The admin confirms or overrides the treatment for each offer, and an override needs a reason.
   - Supported treatments: intra-state (CGST + SGST or UTGST), inter-state (IGST), export (with or without IGST under a Letter of Undertaking), SEZ, and exempt or nil-rated. GST rates are set per line.
   - The screen states that this is not tax advice.
4. **Safe file handling** — each upload goes through these steps in order:
   1. It's held in a private quarantine area.
   2. Its real file type is checked from its content (magic bytes) against an allowlist, and must match its extension.
   3. ClamAV scans it for malware. This uses the official `clamav/clamav` image, which is verified before install.
   4. DOCX and XLSX are ZIP archives, so they get extra limits: number of entries, total uncompressed size and compression ratio. Nested archives, macro-enabled files (`.docm`, `.xlsm`, `vbaProject.bin`) and external links are rejected.
   5. Every page is scanned, within limits of 10 MB and 50 pages. A larger document is rejected, never partly scanned.
   6. The contact-information detector runs on the extracted text.
   - Processing runs in the queue container with CPU, memory and time limits.
   - XML is parsed with network access and external entities switched off (`LIBXML_NONET`), which prevents XXE attacks.
   - Encrypted or password-protected PDFs are rejected.
   - The browser never renders files directly from private storage.
   - Infected or unscannable files are rejected and logged.
5. **Securing tracking links**
   - Each link uses a 256-bit random token, stored only as its SHA-256 hash.
   - Tokens expire after 30 days, are rate-limited and change on renewal.
   - They can be revoked by the customer ("sign out of all links") or the admin, and are revoked automatically when the quotation closes or the guest sets a password.
   - The token sits after the `#` in the link (`/track#t=…`). Browsers never send that part to servers, proxies or in the `Referer` header.
   - A small first-party script sends the token once (POST) and swaps it for a session limited to that quotation, then redirects to a link without the token.
   - Tracking pages:
     - send `Referrer-Policy: no-referrer`, `Cache-Control: no-store` and `noindex`;
     - load no third-party resources.
   - A log filter blanks out anything that looks like a token.
6. **Parallel vendor responses**
   - Requests to several vendors stay open at once, and responses can arrive in any order. The quotation stays workable throughout.
   - The workspace header shows counts for Assigned, Responded, Pending, Overdue, Declined and Withdrawn.
   - Closing a quotation withdraws any requests still open and notifies those vendors.
7. **Row-level security**
   - PostgreSQL row-level security (with `FORCE ROW LEVEL SECURITY`) is on every table holding vendor-owned data:
     - vendors, products, product revisions and all their child tables;
     - inventory and offering controls;
     - quotation vendor requests and quotation responses;
     - vendor-channel messages;
     - vendor-owned media.
   - Each of these tables carries `vendor_id`, so the policies stay simple.
   - Every request and background job sets `app.actor` (system, staff, vendor, customer or public) and `app.vendor_id`. A vendor sees only its own rows; with no context set, nothing is visible.
   - `vendor_quotation_briefs` is a `security_invoker` view, so these rules apply through it too.
   - App-level scopes and policies remain as the first layer of protection.
8. **No duplicates or conflicting changes**
   - **Idempotency keys**, unique per user and action, so a repeated request has no extra effect. They cover quote submission, email-code checks, vendor responses, sending offers, and accepting or rejecting.
   - **Status changes** lock the row (`SELECT … FOR UPDATE`) and only update if `lock_version` hasn't changed. If it has, the user sees "Updated by someone else — refresh".
   - **Database constraints:**
     - one request per quotation and vendor;
     - one offer per quotation and revision number;
     - only one sent offer per quotation at a time;
     - only one working revision per product;
     - unique quotation codes.
   - **Background work:**
     - PDF generation is a unique job that never overwrites an existing PDF.
     - Scheduled jobs use `withoutOverlapping()` so two runs never overlap.
     - Duplicate-quote detection uses advisory locks so two simultaneous submissions can't both pass.
9. **Vendor identity**
   - Vendor names and approved YouTube videos are always shown to customers. The "anonymous identity" setting is dropped.
   - Contact numbers, emails, WhatsApp numbers and business addresses are never shown.
   - If a video's details change after approval, it stays visible and goes back into the review queue. It is hidden automatically only if the new details contain contact information.
10. **Checking dependencies**
    - The versions in this plan are only a starting point.
    - Before each install, compatibility and security are re-checked against official sources:
      - registry metadata;
      - each package's documented requirements;
      - security advisories (`composer audit`, `npm audit`);
      - where each image comes from, and its digest.
    - The evidence is recorded in `docs/dependencies.md`.

## 1. Stack and verified dependencies
Every item below was checked during planning against Packagist, npm, Docker Hub, GitHub or the Arch repos for compatibility (PHP 8.4, Laravel 13, Filament 5, Livewire 4) and licence. Exact versions are locked when each item passes the gate in §2.4.

| PHP package | Version | Licence | Purpose |
|---|---|---|---|
| laravel/framework | 13.45.0 | MIT | Framework |
| filament/filament + media-library and settings plugins | 5.12.4 | MIT | Admin and vendor panels (needs PHP's `intl` extension) |
| livewire/livewire | 4.4.11 | MIT | Interactive parts of the customer site |
| spatie/laravel-permission | 8.5.2 | MIT | Roles and permissions |
| spatie/laravel-medialibrary | 11.23.15 | MIT | Images, documents, resized copies |
| spatie/laravel-activitylog | 5.1.6 | MIT | Audit log |
| spatie/laravel-settings | 3.10.3 | MIT | Settings |
| spatie/laravel-honeypot | 4.7.3 | MIT | Hidden spam-trap fields |
| spatie/laravel-sitemap | 8.2.0 | MIT | sitemap.xml |
| barryvdh/laravel-dompdf (dompdf 3.1.6 is LGPL-2.1) | 3.1.2 | MIT | Quotation PDFs |
| brick/math | 1.0.0 | MIT | Exact money arithmetic |
| pragmarx/google2fa, bacon/bacon-qr-code | 9.1.0, 3.1.1 | MIT, BSD-2 | Admin two-factor login, only if Filament's built-in version needs them |
| pestphp/pest + laravel / livewire / browser plugins | 5.3.7 (5.0.1 / 5.0.0 / 5.2.0) | MIT | Tests |
| larastan/larastan, laravel/pint | 3.15.0, 1.32.3 | MIT | Static analysis, code style |

**Rejected during checks:**
- laravel/fortify: no tagged release supports Laravel 13.
- spatie/laravel-pdf 2.14: no Laravel 13 support.
- mpdf: GPL-2.0-only licence.
- laravel/sail: its containers run as a non-root user, which breaks file ownership under rootless Docker.
- filament-shield: not needed; roles get a small screen of their own.

**npm:** vite 8.4.1, laravel-vite-plugin 3.2.1, tailwindcss and @tailwindcss/vite 4.3.5, @fontsource-variable/inter 5.3.0 (OFL-1.1), playwright 1.65.2 (dev only).

**Container images** (pinned to exact digests at install):
- `php:8.4.23-cli-trixie`.
- `postgres:18.7-alpine`.
- `axllent/mailpit:v1.34.1` (catches all outgoing email in development).
- The official `node` LTS image, for npm and Vite.
- `clamav/clamav`, the official ClamAV image, for malware scanning (v2.1 #4).
- The official `composer` image. Only the Composer binary is copied into the PHP image.

**Inside the PHP image:**
- PHP extensions built from PHP's own source (`docker-php-ext-install`): intl, pdo_pgsql, gd (webp/jpeg/freetype), zip, bcmath, exif, pcntl, opcache. pcov (code coverage, from PECL) is added in the dev image only.
- Moderation tools from Debian's signed package repos: tesseract-ocr with English data, zbar-tools, poppler-utils, libimage-exiftool-perl, qpdf.

**On your machine:**
- `rootlesskit` 3.3.0 from Arch [extra], a signed package.
- `dockerd-rootless.sh` and `dockerd-rootless-setuptool.sh` from moby's git tag `docker-v29.9.2`, which matches your installed dockerd 29.9.2.

## 2. Secure local environment (least privilege)
**2.1 What I found on this machine**
- Your `php` is a static build without `intl`, which Filament requires, so PHP will run in a container.
- You're not in the `docker` group. The system socket is `root:docker 0660` and starts on demand.
- Everything rootless Docker needs is already in place:
  - subuid/subgid range `100000:65536`;
  - `newuidmap` and `newgidmap`;
  - user namespaces;
  - cgroup v2 with cpu, memory and pids delegated to your user;
  - a systemd user session.
- Missing: `rootlesskit` and the two rootless scripts.

**2.2 Setup (rootless Docker)**
1. **One sudo command**, shown to you before it runs, with your password entered through a secure card: `pacman -S --needed rootlesskit`.
   - Networking uses RootlessKit's built-in `gvisor-tap-vsock` driver. That's the 29.9.2 script's default when slirp4netns isn't installed, so nothing else is needed. If that driver turns out not to work, the fallback is the signed `slirp4netns` package.
   - If your local package list is out of date, I'll stop and ask rather than run a full system upgrade.
2. Download both scripts from the `docker-v29.9.2` tag into `~/.local/lib/docker-rootless/` (a folder you own).
   - Record their SHA-256 hashes in `docs/dependencies.md` and read them before running anything.
   - Run `dockerd-rootless-setuptool.sh install`. This starts a Docker daemon for your user only, as a systemd user service, with its socket at `$XDG_RUNTIME_DIR/docker.sock` (inside a folder only you can open).
   - The tool also switches your Docker command's default context to `rootless`. `docker context use default` switches it back.
3. Check:
   - `docker info` lists `rootless`;
   - `/var/run/docker.sock` still has the same owner and mode;
   - `getent group docker` is still empty.

**What I will not do:**
- Add you to the `docker` group (that is equivalent to root).
- Change the socket's mode, ACL or owner.
- Mount any Docker socket into a container.
- Run privileged containers or use host networking.
- Turn on linger (keeping your user services running after logout).

Optional, and left to you: if you never use the system-wide daemon, `systemctl disable --now docker.socket docker.service` switches it off.

**2.3 Container and database hardening**
- **Ports** are only on 127.0.0.1: app 8080, Mailpit 8025, Vite 5174 (5173 is already used by another project on this machine). Postgres and ClamAV aren't exposed at all; use `./dev psql`.
- **Container restrictions:**
  - `no-new-privileges` on every container.
  - All Linux capabilities dropped (`cap_drop: [ALL]`). Postgres gets back only CHOWN, SETUID, SETGID, DAC_OVERRIDE and FOWNER, which its startup script needs.
  - Memory and process limits.
- **Files:**
  - Only the project folder is mounted into containers.
  - The database lives in a named volume.
  - Inside rootless containers, "root" is really your user, so files they create stay yours and nothing in a container has real root.
- **Installs:** Composer and npm (including their install scripts) run inside these containers, so they can only write to the project folder, not your home directory. Their caches are named volumes.
- **Database roles:**
  - `mp_app` owns the app's database.
  - `mp_catalog` can log in but can only read the public catalog tables (§4).
  - Both are created by a Postgres init script. In production the role that runs migrations will also be separate from the one the app runs as (Phase 6).
- **Secrets:** `.env` gets randomly generated passwords, is readable only by you (mode 600) and is gitignored. `.env.example` holds placeholders only.
- **`./dev` helper script:** `up | down | artisan | composer | npm | test | psql | logs | shell`, all run against the rootless Docker.

**2.4 Dependency verification gate.** Every install goes through this, including anything added later. Results are recorded in `docs/dependencies.md`.
1. **Source:** comes from the official publisher and repository, and is not a look-alike name.
2. **Compatibility:** a dry run (`composer require --dry-run` / `npm install --dry-run`) against PHP 8.4, Laravel 13, Filament 5 and Livewire 4.
3. **Licence:** MIT, BSD, Apache-2.0, ISC or OFL; LGPL only for dompdf; never GPL or AGPL.
4. **Maintained:** a release within the last 12 months and no abandonment notice.
5. **Security:** `composer audit` and `npm audit` show no high or critical issues.
6. **Pinned:** lock files committed, images pinned by digest, downloaded scripts checksummed.

## 3. Architecture
```
 Customer site (Blade+Livewire, /)  Vendor panel (Filament, /vendor)  Admin panel (Filament, /admin)
 · public data objects + API       · only own records               · every action permission-checked
   Resources                       · quotation briefs read through  · "Reveal contact" is logged
 · reads through the `catalog`       a database view
   connection (mp_catalog role)
            └────────────────────────────────┬─────────────────────────────────┘
   Domain services (app/Domain): Catalog · Products/Revisions · Pricing · Quotations ·
   Moderation · Messaging · Security        ── background workers + scheduler (scans, PDFs,
                                               catalog updates, reminders, expiry, emails)
            │
   PostgreSQL 18 (roles mp_app, mp_catalog)    Storage: private (originals, documents, PDFs)
                                                · public (approved resized images only)
```
- **One Laravel app** serves Filament at `/admin` and `/vendor` and the customer site at `/`. All three share the `users` table and the web session.
- **One role per account:** staff, vendor or customer.
- **Guest customers** are password-less accounts that they can claim later by setting a password.

```
app/Domain/Catalog/      CatalogProjector, ProductSearch, PublicProductData, PublicVendorData
app/Domain/Products/     RevisionService, RevisionDiff, ContentFingerprint, ProductDuplicator, RenditionPublisher
app/Domain/Pricing/      MarkupResolver, PriceCalculator, GstCalculator, AmountInWords
app/Domain/Quotations/   QuotationWorkflow, SubmissionService, EmailOtp, TrackingLinks, OfferBuilder,
                         QuotationPdf, VendorDeadlines, FollowUps, ExpiryManager
app/Domain/Moderation/   ContactInfoDetector, Redactor, ModerationPipeline, Scanners/{Text,ImageOcr,QrCode,Document,YouTube}
app/Domain/Messaging/    MessageChannels, RelayService
app/Domain/Security/     SpamGuard (Turnstile, honeypot, rate limits, blocklist), SecureFiles
app/Models/  (+ app/Models/Catalog/* read-only, `catalog` connection)    app/Policies/
app/Filament/{Admin,Vendor,Shared}/   app/Livewire/Storefront/   app/Http/Controllers/{Storefront,Api/V1}/
docker/ (Dockerfile, postgres init)   compose.yaml   dev   docs/dependencies.md
```

## 4. Database schema (PostgreSQL 18)
Only key columns are listed. **(P)** marks private contact data, readable only by authorised admins and the record's owner. **(I)** marks internal commercial data, readable only by admins.

**Accounts and access**
- `users`: name, email, phone, password (empty for guests), account_type, is_guest, email_verified_at, status.
- Spatie's role and permission tables, with fine-grained permissions such as:
  - `vendors.view_contact`
  - `customers.view_contact`
  - `pricing.view_margin`
  - `products.approve`
  - `moderation.review`
- `customer_profiles`: company, GSTIN, address, city, state, pincode, country.
- `email_otps`: email, purpose, code_hash, expires_at, attempts, sends, ip_hash, consumed_at.

**Vendors**
- `vendors`:
  - Public: slug, company_name, business_type, description, years_in_business, youtube_video_id.
  - **(P)** owner_name, business_email, mobile, whatsapp, address, city, state, pincode, GSTIN.
  - Workflow: status, rejection_reason, verified_at, suspended_at and reason, source, pending_changes (JSON).
- `category_vendor`.
- Media: logo and private documents.

**Catalog: identity that stays fixed across edits**
- `categories`: two levels, slug, sort order, active, featured, default GST rate, default HSN code, SEO fields.
- `products`:
  - vendor_id; slug, which never changes between versions.
  - status: draft, published, inactive or archived.
  - live_revision_id and working_revision_id.
  - is_featured, views_count, first_published_at; soft deletes.

**Catalog: versioned content.** Each revision has a full set of rows. The spec's table names are kept.
- `product_revisions`:
  - Version tracking: product_id, number, state (draft, pending_approval, approved, rejected, superseded or withdrawn), based_on_revision_id.
  - Content: name, category, subcategory, short and long description (cleaned HTML), unit, country of origin, HSN code, packaging, certifications, tags, youtube_video_id.
  - Review: content_hash, moderation_status, who submitted and reviewed it and when, review_notes (shown to the vendor), internal_review_notes.
- `product_revision_media`: links a revision to the product's media files, with collection and order, so **files are not copied for every revision**.
- `product_specifications` and `product_variants`, both per revision.
- `product_offerings`: per revision, with each type at most once.
  - **(I)** vendor_price_min and vendor_price_max.
  - moq, lead_time_min_days, lead_time_max_days.
  - White labeling: sample_available, **(I)** sample_vendor_price, customization_moq.
  - Pre-order: available_from, estimated_delivery_date, production_specs.
  - Ready to ship: package_quantity.
- `product_offering_price_tiers`: min_qty, max_qty, **(I)** vendor_unit_price.
- `product_customizations`: kind, description, **(I)** vendor_extra_charge.

**Catalog: live data, not versioned.** Changes apply at once, separately for each offering type.
- `product_inventory`: product, offering type, kind (stock, pre-order capacity or production capacity), variant label, **(P)** warehouse label, quantity, low-stock threshold, available_from.
- `product_offering_controls`: product, offering type, is_paused, pause_reason.

**Public catalog copy: the only data `mp_catalog` can read**
- `catalog_products`.
- `catalog_product_offerings`: customer prices, MOQ, lead time, stock status, available quantity or remaining capacity.
- `catalog_vendors`: display name or anonymous label, logo, description, video, verified badge, business type, years in business, categories.
- Plus read access to active categories, banners, CMS pages and FAQs.
- `CatalogProjector` updates these copies when a product is published or deactivated, a vendor is suspended, stock changes, prices are recalculated, or the vendor-identity setting changes.
- `catalog:rebuild` rebuilds everything, and a nightly check compares the copies with the source data.

**Pricing**
- `markup_rules`: scope (global, category, vendor or product) with its id, optional offering type, percentage, fixed amount per unit, active dates, notes, created_by.
- Settings hold the list of GST rates, the marketplace's GSTIN and registered state, and the price-rounding rule.

**Quotations**
- `quotations`:
  - Code `QT-1001…` from a database sequence, assigned only once the email is verified.
  - customer_id, status, source.
  - A snapshot of the contact details: name, company, email, phone, GSTIN.
  - Delivery city, state, pincode and country; expected date; requirements.
  - **(I)** target_budget.
  - Admin tracking: owner, next_follow_up_at, priority, spam_score, flagged_spam, ip_hash, verified_at, closed_at, close_reason.
- `quotation_items`: product, the revision it was based on, category, product name, offering type, variant notes, quantity, unit.
- `quotation_vendor_requests`:
  - vendor; status (pending, responded, declined, withdrawn or overdue).
  - brief: written by the admin, contact details redacted.
  - share_budget, respond_by, reminded_at, extended_count, responded_at, responded_late.
- `quotation_vendor_request_media`: only files the admin chose to share, and only once moderation has cleared them.
- `quotation_responses` **(I)**: the vendor's line prices and tiers, MOQ, lead time, validity, the vendor's shipping cost, terms, notes, entered_by_admin, is_late.
- `quotation_offers`:
  - Identity: revision, number (`QT-1001-R1`), status (draft, sent, superseded, accepted, rejected, expired or withdrawn).
  - Tax: place of supply; tax mode (CGST+SGST, IGST or export).
  - Totals: subtotal, taxable value, CGST, SGST, IGST, round-off, grand total, amount in words.
  - Terms: valid_until, lead time, payment / delivery / other terms, a snapshot of the standard terms.
  - **(I)** total vendor cost and margin.
  - Records: pdf_media_id, pdf_sha256, verification_token, when sent and answered, the customer's note.
- `quotation_offer_lines`: description, offering type, HSN, quantity, unit, **(I)** vendor_unit_cost, **(I)** markup_percent and markup_fixed, customer_unit_price, price_overridden, gst_rate, line_total.
- `quotation_offer_charges`: kind (shipping, packaging, setup, sample or other), **(I)** vendor_cost, customer_amount, gst_rate.
- `quotation_follow_ups`: owner, due_at, channel, note, completed_at, outcome.
- `quotation_messages`: channel (customer or vendor), vendor_request_id, sender, body, relayed_from_id, moderation_status, read_at.
- `quotation_status_history`: from status, to status, actor (empty means the system), reason, customer_visible.
- `quotation_tracking_tokens`: token_hash, expires_at, last_used_at.
- Private media: reference images, specification documents, vendor attachments, offer PDFs.
- **The `vendor_quotation_briefs` database view** is all a vendor can read about a quotation: code, product, offering type, quantity, unit, brief, delivery city and state, expected date, respond_by, status, and the budget only if the admin shared it.

**Moderation and security**
- `moderation_scans`: what was scanned (any type of record), scanner, status, findings (type, excerpt, page, region), tool versions.
- `moderation_reviews`: cleared, rejected or redacted, with reason and reviewer.
- `youtube_videos`: video ID, title, channel, description_hash, status, last_checked_at.
- `spam_blocklist`: email, domain, hashed IP or phone.
- `internal_notes`: attachable to quotations, vendors, customers and products; can be pinned.

**Site and system:** `wishlists`, `banners`, `cms_pages`, `faqs`, `contact_enquiries`, `announcements`, `notifications`, `activity_log` (the spec's audit_logs, which also records contact reveals and PDF downloads), `settings`, queue tables.

**Conventions:**
- Status values are stored as strings and backed by PHP enums.
- Money is `numeric(14,2)`, calculated with brick/math, rounding half up.
- Times are stored in UTC and shown in IST.
- Search uses trigram and full-text indexes on `catalog_products`.

## 5. Privacy and admin mediation
**Level 1: database queries**
- Customer-site read models (`app/Models/Catalog/*`, used by pages and the API) use a separate `catalog` connection that logs in as `mp_catalog`.
- That role is denied access to `vendors`, `users`, `customer_profiles`, `quotations*`, `product_revisions`, `product_inventory` and `markup_rules`. Code that tries to read them fails with `permission denied`.
- The vendor panel reads quotations only through the `vendor_quotation_briefs` view, which contains no customer identity columns.

**Level 2: authorization**
- A policy for every model and action. Super-admins are the only role allowed everything (`Gate::before`).
- Filament screens only load records the user may see (`getEloquentQuery` and `canAccess`). Vendors see only their own records.
- Customers see only their own quotations. Tracking links are signed, expire, and work for one quotation only.
- **Field-level rules:**
  - Vendor and customer contact fields stay hidden behind a "Reveal" button. It needs the matching `*.view_contact` permission, and every use is written to the audit log.
  - Margins and vendor prices need `pricing.view_margin`.
- Files are only served through `SecureFiles`, which checks permission and issues links that expire after 5 minutes.

**Level 3: what responses contain**
- Pages are rendered from public data objects only.
- JSON uses API Resources that list their fields explicitly; any unexpected field fails a test.
- Livewire's public properties hold only those data objects.
- Private model fields are listed in `$hidden`.
- Preview and account pages send `noindex` and `Cache-Control: private, no-store`.
- Security headers are sent, with a full Content Security Policy from Phase 6.

**Who sees what:**
- **Customers:** vendor name, logo, description, video, verified badge, business type, years in business, categories, and customer prices only.
- **Vendors:** the brief with customer details removed, and their own prices only.
- **Admins:** everything, subject to their permissions.
- Vendor names and approved YouTube videos are always shown (v2.1 #9). Contact numbers, emails, WhatsApp numbers and addresses never are.

**Mediation (there is no direct path between customer and vendor)**
- Each quotation has only two message channels: customer↔admin, and vendor↔admin for each vendor request. No route or table connects customer and vendor.
- **Vendor briefs** are written by the admin. Detected contact details are removed automatically, and customer identity fields are never included.
- **Relaying a message** creates a new message from the admin, which the admin can edit before sending and which is scanned. Attachments are relayed only after moderation clears them.
- **Offers** carry the marketplace's branding and number. Vendor attachments, which are often on the vendor's letterhead, stay admin-only unless explicitly shared after clearance.
- **Emails** all come from the marketplace and replies go back to it. Parties are never CC'd or BCC'd to each other, and notification emails never contain the other side's contact details.

## 6. Contact-information moderation
- **Text:** checked as soon as it's saved, on every field a vendor can edit and on customer text that could be forwarded.
  - Before checking, text is normalised: Unicode and spelled-out digits, separators, "at"/"dot" spellings and number-for-letter substitutions.
  - The detector finds Indian and international phone numbers, emails, URLs and domains, WhatsApp / wa.me, Telegram, Instagram and Facebook handles, and **UPI IDs**, which could be used to take payment off-platform.
  - Clear matches are refused by the `NoContactInfo` rule. Borderline ones are flagged for an admin.
- **Images:** each upload is scanned in the background.
  - The file's real type and its dimensions are checked.
  - The image is re-encoded, which removes EXIF data, GPS location and author.
  - Tesseract reads any text (OCR) and the detector checks it.
  - `zbarimg` decodes QR codes and barcodes. Any QR code is flagged, and its contents are checked too.
- **Documents:** only PDF, DOCX and XLSX are accepted.
  - For PDFs, `pdftotext` reads the text layer, and the first pages are rendered with `pdftoppm` for OCR and QR checks.
  - For DOCX and XLSX, the text and any embedded images are extracted and checked.
  - Metadata is removed (with exiftool or qpdf) before a document is shown to anyone else.
- **YouTube:**
  - Only youtube.com and youtu.be links are accepted, stored as a video ID. The video must be public and allow embedding.
  - The title and channel are always checked, using YouTube's oEmbed. The description is also checked if you provide a YouTube Data API key.
  - A daily re-check sends videos whose details changed after approval back for review. They stay visible unless the new details contain contact information; in that case they're hidden until approved again.
  - Videos are embedded through `youtube-nocookie.com` with `rel=0`.
- **Result:**
  - Each item has a status: waiting for scan, clean, flagged, cleared by an admin, or rejected.
  - Nothing can be published, relayed or shared until it is clean or cleared.
  - The Moderation queue shows the evidence: highlighted text, OCR snippets, QR contents, page and region.
  - **An admin still reviews everything by eye before it is first published**, because contact details spoken or shown inside a video can't be detected automatically.

## 7. Pricing, GST and PDF quotations
- **Markup:**
  - The most specific active rule wins, in this order: product + offering type, product, vendor + type, vendor, category + type, category, global + type, global.
  - Customer unit price = vendor price × (1 + percentage) + fixed amount per unit, rounded per the setting (for example to the nearest ₹1).
  - The same applies to price tiers and sample prices.
  - If the vendor gives no price, the customer sees "Price on request".
- **Catalog display:** "₹96 – ₹180 / piece + GST · indicative".
  - Changing a markup rule recalculates catalog prices in the background. Offers already sent never change.
- **Offer builder (admin):**
  - Each line starts from the vendor's response plus the matching markup.
  - The admin can override a price per line; overrides are flagged.
  - The admin can add charges: shipping, packaging, setup or samples, each with a vendor cost and a customer amount.
  - Totals and margin update as the admin edits.
- **GST:**
  - Rates are configurable, starting with 0, 5, 18 and 40%. Each category has a default rate and HSN code, which can be changed per line.
  - The tax treatment is configurable and isn't decided by the delivery state alone (v2.1 #3).
    - `PlaceOfSupplyResolver` suggests one of: intra-state (CGST + SGST or UTGST), inter-state (IGST), export, SEZ or exempt, based on the configured rules.
    - The admin confirms or overrides it per offer, and an override needs a recorded reason.
  - Charges use the main line's rate unless changed.
  - The total includes a round-off and the amount in words in Indian numbering ("Rupees One Lakh … Only").
- **PDF (generated with dompdf):**
  - **Number:** `QT-1001-R2` (quotation code plus offer revision).
  - **Header:** the marketplace's logo, name, address and GSTIN.
  - **Body:** bill-to and ship-to details; items with HSN codes and GST; charges; tax breakdown; totals; amount in words.
  - **Commercial terms:** payment, delivery, lead time, warranty and packaging; the standard terms from Settings; notes specific to this offer.
  - **Footer:** validity date, page numbers, and a `/q/verify/{token}` link to check authenticity.
  - Uses an embedded font (OFL licence) that includes the ₹ sign.
  - **Never changed after sending:** generated once, stored privately with its SHA-256 hash. New terms mean a new revision.
  - The customer and admins can download it (downloads are logged). Vendors never can.

## 8. Workflows
**8.1 Vendor onboarding**
1. The vendor registers at `/vendor/register` in 4 steps: Account, Business, Documents, Review. The application becomes pending, and the documents and logo are scanned.
2. An admin approves (optionally adding the verified badge) or rejects with a reason. A rejected vendor can correct and resubmit.
3. Suspending a vendor removes all its products from the public catalog.
4. An admin can also create a vendor directly. The vendor gets an email invitation to set a password.
5. **Profile changes:**
   - Changes to public fields wait in `pending_changes` for review while the live profile stays as it was.
   - Changes to (P) fields apply at once.

**8.2 Products, revisions, duplicating and preview**
- **New product:** the vendor's draft is revision 1. Submitting it runs moderation and sets it to Pending Approval.
- **First approval:** "Approve & publish" by default, or "Approve" to let the vendor choose when to publish.
- **Editing a live product:**
  1. The vendor works in one working revision, copied from the live one. The live page does not change.
  2. On submission, the admin sees a side-by-side comparison, the moderation findings and a preview.
  3. **Approve:** in a single database transaction, `live_revision_id` switches to the new revision, the old one becomes superseded, the approved images are published and the catalog copy is updated. The URL and slug stay the same.
  4. **Reject:** the live version stays as it is. The vendor sees the notes, edits and resubmits.
  5. The vendor can withdraw a pending revision. Submitting with no changes is refused ("No changes").
- **Applied instantly, no review:** stock, capacity, and pausing an offering.
- **Status labels**, in the spec's terms: Draft, Pending Approval, Approved, Rejected, Published (with an "update pending" or "update rejected" badge when relevant), Inactive.
- **Duplicate:**
  - Creates a new draft product copied from the live or working revision: content, specifications, variants, offerings, price tiers and customization options.
  - Media files are copied. Inventory is not.
  - Only the owning vendor or an admin can duplicate a product, and the copy needs its own approval.
- **Preview** at `/preview/products/{revision}`:
  - It uses the real product page template, built from that revision through a public data object, at current customer prices.
  - Only the owning vendor or an admin can open it.
  - A sticky "Preview · Rev 3 · Pending approval" banner is shown, and search engines are told not to index it (`noindex`).
  - Images come through `SecureFiles`, never from public storage.

**8.3 Submitting a quotation (guest or registered).** Starts from Get Quote (a popup on desktop, a full-screen sheet on mobile) or the Request a Quotation page.
1. **Registered customer with a verified email:** the form is pre-filled, and submitting creates the quotation as `new`.
2. **Registered but unverified:** the customer first enters a one-time code sent by email, inside the same popup.
3. **Guest:**
   - Enters contact details and requirements. The form is protected by Turnstile, a hidden honeypot field and a minimum time to fill it in.
   - The quotation is saved as `pending_verification`, which admins never see, and a 6-digit code is emailed:
     - valid for 10 minutes;
     - 5 attempts;
     - can be resent after 60 seconds;
     - at most 3 sends per 15 minutes.
   - Once the code is entered:
     - The quotation gets its `QT-xxxx` number.
     - It's linked to an existing customer account with that email, or a new password-less guest account is created.
     - It moves to `new`.
   - The confirmation email includes a **tracking link** and a "set a password" link. Its token sits after the `#` in the link, lasts 30 days, can be revoked, and is renewed with a new code (v2.1 #5).
   - If the email belongs to a vendor or staff account, the guest request is refused.
4. **Spam protection:**
   - Rate limits per IP address, email, phone and product.
   - Blocklist checks.
   - The same email asking about the same product again within 15 minutes is merged into the first request.
   - A spam score sends suspicious requests to a review queue; "Mark as spam" adds the sender to the blocklist.
   - Unverified requests are deleted after 24 hours.
   - IP addresses are stored only as a keyed hash (HMAC) and deleted after 90 days.
5. **Accepting or rejecting an offer from a tracking link** needs a fresh email code.

**8.4 Quotation statuses.** These are the spec's 10, plus `pending_verification` and `expired`. Every change goes through `QuotationWorkflow`, which checks it against a fixed list of allowed transitions, records it in a single database step and sends notifications.

| From | To | By |
|---|---|---|
| pending_verification | new | The guest enters the email code |
| new | under_review | Admin |
| under_review or negotiation | assigned_to_vendor | Admin sends briefs to one or more vendors, each with a `respond_by` deadline |
| assigned_to_vendor | vendor_responded | The first vendor response, from the vendor or entered by an admin on their behalf |
| under_review, vendor_responded, negotiation or expired | quote_sent | Admin sends offer R(n). The previous offer is superseded and the PDF is generated |
| quote_sent | negotiation | The customer asks for changes |
| quote_sent | accepted or rejected | The customer (or an admin recording it). Refused if the offer has expired |
| quote_sent or negotiation | expired | The system, when the latest offer's validity runs out |
| accepted | completed | Admin |
| any status that isn't final | cancelled | Admin. The customer can cancel before accepting |

**8.5 Deadlines, follow-ups, notes and expiry (scheduled jobs)**

| Job | Runs | What it does |
|---|---|---|
| Vendor deadlines | every 15 min | Reminds the vendor 12 hours before `respond_by` (configurable). Once the deadline passes, notifies the vendor and the admin owner and marks the request overdue. Late responses are still accepted but flagged. Deadline extensions are logged with a reason |
| Follow-ups | every 15 min | Notifies the owner when a follow-up is due. The dashboard lists follow-ups due today and overdue; each is completed with an outcome |
| Offer expiry | hourly | Reminds the customer 2 days before an offer expires. At expiry, marks the offer and quotation expired. The admin can then revise and resend, or close the quotation |
| Unverified cleanup | hourly | Deletes `pending_verification` requests older than 24 hours |
| YouTube re-check | daily | Re-scans approved videos. Any that changed go back for review, and are hidden only if contact information is found |
| Low stock / capacity | daily | Alerts the vendor |
| Catalog consistency | nightly | Compares the public catalog copy with the source data and fixes differences |

**Internal notes** can be pinned and are visible only to admins. They can be added to quotations, vendors, customers and products.

## 9. Interface requirements
**9.1 Admin panel**
- **Dashboard:** counts, the quotation funnel, and lists of what needs attention: follow-ups due, vendor responses overdue, offers expiring within 3 days, moderation flags, pending approvals, possible spam.
- **Vendors and Vendor Requests:** approve, reject, suspend, verify and invite; review profile changes; reveal contact details (logged); internal notes.
- **Products:** review pending revisions with the comparison, findings and preview; approve & publish, approve or reject; deactivate; feature on the home page; add a product for a vendor; duplicate.
- **Moderation queue.**
- **Categories**, with default GST rate and HSN code.
- **Customers**, with Reveal.
- **Spam & blocklist.**
- **Quotation workspace:**
  - the request and its attachments;
  - vendor briefs, with a preview of what is redacted;
  - assignments with deadlines;
  - vendor responses, with prices side by side;
  - the offer builder (markup, GST, charges, margin), with PDF preview and send;
  - follow-ups and internal notes;
  - both message channels with relay;
  - a timeline of status changes.
- **Pricing:** markup rules, with a test calculator.
- **Content:** banners, CMS pages, FAQs, contact form inbox, announcements.
- **Reports:**
  - quotation funnel;
  - vendor response rate and on-time %;
  - conversion;
  - margin (needs `pricing.view_margin`);
  - products by category and type.
  - Everything can be exported to CSV.
- **Settings:** branding (also used on PDFs), tax details, default validity and deadlines, email-code and spam limits, notifications, vendor identity mode, roles and staff, activity log.

**9.2 Vendor panel**
- **Dashboard.**
- **My Products:** each product shows its status with revision badges. Edit (opens a working revision), submit, withdraw, publish or unpublish, duplicate, preview.
- **Add Product wizard:**
  1. Offering types, shown as three cards; you can choose more than one.
  2. Basics.
  3. Media.
  4. Details.
  5. One terms tab per offering: vendor price, price tiers, MOQ, lead time and the fields specific to that type.
  6. Review.
- **Inventory:** edit stock and capacity for each offering type directly in the list, and pause or resume an offering.
- **Company Profile:** changes to public details go to review.
- **Quotations inbox:** briefs without customer details, a countdown to the deadline, respond with the vendor's own prices or decline, and messages with the admin.
- **Notifications** and **Account**.

**9.3 Customer website: premium and mobile-first.** The spec's 18 pages plus guest quotation tracking.
- **Design system:**
  - Colours: a refined red scale based on the icon's #dc2626, slate neutrals and status colours.
  - Type: self-hosted Inter Variable on a consistent type scale.
  - Spacing on an 8-point grid, corner radius 12–16 px, layered shadows.
  - Reusable Blade components: cards, badges, chips, tabs, bottom sheets, popups, toasts, loading skeletons, empty states.
- **Sourcing features, inspired by Alibaba:**
  - A category mega-menu and navigation by offering type.
  - MOQ and tiered price tables.
  - Badges for sample availability, lead time and customization.
  - A supplier card with verified badge, business type and years in business.
  - "Request a Quotation" calls to action, landing pages explaining each offering type, and a trust strip.
- **Simplicity, inspired by Meesho:**
  - Large visual product cards showing price and MOQ at a glance, with one main action per screen.
  - Filters as chips, opening in a bottom sheet on mobile.
  - A bottom tab bar on mobile (Home, Categories, Request Quote, Wishlist, Account) and a sticky Get Quote bar on product pages.
  - Fast page changes using Livewire's `wire:navigate` with prefetching.
- **Search** suggests products, categories and suppliers as you type, within the selected category.
- **Polish:**
  - Responsive WebP images with blurred placeholders and fixed aspect ratios.
  - Loading skeletons.
  - Subtle animations that respect "reduce motion".
  - Small touches such as the wishlist heart and toast messages.
- **Own identity:** inspired by how these sites work, but no Alibaba or Meesho logos, colours, copy or assets are used.
- **Accessibility:**
  - WCAG 2.2 AA, with axe reporting no serious or critical issues.
  - A quote can be submitted with the keyboard only, and focus stays inside an open popup.
- **Speed:**
  - Lighthouse mobile scores of 90 or more in every category on the home, listing and product pages.
  - LCP 2.5 s or less, and CLS 0.1 or less.
  - At most 100 KB of compressed JavaScript per page.
  - At most 15 database queries per public page, checked by tests.
- **SEO:**
  - Page titles, descriptions and social sharing tags.
  - Structured data (JSON-LD) for products (customer prices only), breadcrumbs and the organisation.
  - `sitemap.xml` and `robots.txt`.
- **Design checkpoint:** before building the remaining pages, I'll share screenshots of a style guide plus Home, Listing, Product and Quote at 390 px and 1440 px wide, and **wait for your go-ahead**.

**9.4 Public JSON API v1** (read-only, rate-limited, on the `catalog` connection)
- Endpoints: `/api/v1/categories`, `/products` (with filters), `/products/{slug}`, `/suppliers/{slug}`, `/search/suggest`.
- Every response uses API Resources with explicit fields.
- Search suggestions use it, and it's ready for the future mobile app. An API for logged-in customers waits until the mobile app.

## 10. Notifications
Email plus in-app, sent in the background. Every email is sent from the marketplace and replies go back to it.
- **Vendors:**
  - registration received; approved, rejected or suspended;
  - profile change reviewed; revision approved or rejected;
  - content flagged by moderation; YouTube video hidden;
  - new brief; deadline reminder; overdue;
  - message from the admin; low stock.
- **Customers:**
  - verification code; quotation received, with tracking link;
  - offer sent or revised, with the PDF; offer about to expire; offer expired;
  - quotation completed or cancelled;
  - message from the admin.
- **Admins:**
  - new vendor application, profile change or submitted revision;
  - moderation flag; new verified quotation;
  - vendor response, decline or overdue;
  - customer accepted, rejected or asked for changes;
  - follow-up due; spam spike; contact form message.

## 11. Implementation phases
**A phase is done when:**
- its acceptance tests pass;
- Pint (code style), Larastan (static analysis), `composer audit` and `npm audit` are clean;
- I've checked it in the browser.

**Then:**
- I make a **local commit and an annotated tag `phase-N`**. Nothing is pushed and no remote is added.
- Staged files are checked for secrets before every commit.
- I post a short status update.

The branch is currently `master` with no commits; before the first commit it is renamed to `main`, which T3 lists as the main branch.

| Phase | What gets built | Tests that must pass |
|---|---|---|
| 0 Secure environment | Rootless Docker (§2); dependency gate and `docs/dependencies.md`; Laravel 13 in the repo root, keeping README and assets; compose stack; Dockerfile with the moderation tools; Postgres roles; `./dev`; base settings (en_IN, INR, IST); README setup steps | OP-01, OP-02 |
| 1 Foundation | Full schema, database roles and grants, **row-level security policies and per-request database context**, the briefs view, models, enums, test factories; roles, permissions and policies; `app:create-admin`; both panels with login, profile and admin two-factor login; customer accounts with email codes; storage and `SecureFiles`; the `catalog` connection and public data objects; activity log; settings; base layout of the customer site | AC-01, AC-02, AC-08, PV-01, PV-02 |
| 2 Moderation + admin core | Detector, scanners, pipeline and Moderation queue, **with ClamAV, file-type checks, archive limits and every-page scanning**; dashboard; vendors (requests, approval, invites, profile changes, Reveal); categories with GST; customers; markup rules; spam and blocklist; CMS, banners, FAQs, contact inbox; settings (including the tax profile), roles, staff and activity log | MD-01–07, VN-01–03, AC-05, AC-07, PC-01, PC-02 |
| 3 Vendor panel + versioning | Registration wizard and status page; vendor dashboard; product wizard with multiple offerings; revisions (draft, submit, withdraw, approve-and-swap, reject, comparison); duplicate; preview; inventory and offering controls; public catalog copy and image publishing; admin product review | PR-01–07, AC-03, PC-04 |
| 4 Premium website | Design system and **design checkpoint**; the 18 pages; search with suggestions; filters; product page with offering switcher; supplier pages in both identity modes; wishlist and account pages; SEO; API v1 | UX-01, UX-02, UX-04, UX-05, PV-03, PV-04, PV-08, PV-09 |
| 5 Quotations, pricing, PDFs | Guest and registered submission (email codes, Turnstile, rate limits, **secure tracking tokens**); the status workflow **with checks at every step, idempotency and concurrency controls**; admin quotation workspace (briefs, redaction, **parallel vendor requests with counts**, deadlines, responses, offer builder, **configurable GST and place of supply**, PDF, follow-ups, notes, expiry, relay); vendor inbox; My Quotations; all notifications and scheduled jobs; reports | QT-01–15, PC-03, PC-05, PC-06, PV-05–07, AC-04, AC-06, UX-03 |
| 6 Hardening + release readiness | Full test suite including mobile and desktop browser tests; at least 90% line coverage on Pricing, Quotations, Moderation, Products and Policies; mutation tests on pricing and the quotation workflow; security review (HTML cleaning, uploads, security headers and CSP, sessions, rate limits); speed and accessibility targets; production image; separate database roles for migrations and the running app; deployment recipe for your chosen host; backups; runbook | The full list, plus OP-03 |

## 12. Acceptance tests
Written in Pest. Browser tests use Pest Browser with Playwright. Chromium for browser tests lives in a separate test stage of the image; whether Playwright supports that image's Debian version is checked by the gate (fallback: a Debian bookworm base for that stage).

**AC: access control**
- AC-01: a role/route table built from the route list, covering every role: guest, customer, guest customer, vendor in each status, each staff role, super-admin. **A route missing from the table fails the build.**
- AC-02: each admin action needs its own permission.
- AC-03: vendor A gets 403/404 on vendor B's products, revisions, previews, inventory, briefs and files.
- AC-04: customer A gets 403/404 on customer B's quotations, offers, PDFs and messages. Tracking links reject tampering, expire, and only open their own quotation.
- AC-05: vendors that aren't approved only see the status page. Suspension cuts access and hides the vendor's catalog.
- AC-06: vendors and staff can't submit quotes, and customers can't open either panel.
- AC-07: Reveal needs `*.view_contact` and writes an audit entry.

**PV: privacy**
- PV-01: `mp_catalog` gets `permission denied` on every private table.
- PV-02: query logs from public requests contain no private columns.
- PV-03: every JSON endpoint and Livewire payload matches its list of allowed fields.
- PV-04: a crawl of all public pages, the sitemap, JSON-LD and sharing tags, as a guest and as a customer. Unique marker values planted for vendor contact details, vendor prices, markup and warehouse never appear.
- PV-05: vendor-panel HTML, Livewire payloads, emails and file lists never contain the customer's marker values: name, company, email, phone, budget.
- PV-06: the customer's PDF contains no vendor identity, vendor prices or margin.
- PV-07: emails contain no contact details of the other party, and Reply-To is the marketplace.
- PV-08: private files can't be reached without permission; signed links expire; public storage holds only approved images with EXIF removed.
- PV-09: vendor names and approved videos appear on public pages. Vendor phone numbers, emails, WhatsApp numbers and addresses never do.

**MD: moderation**
- MD-01: the text detector against a table of disguised phone numbers, emails, URLs, social handles and UPI IDs.
- MD-02: an image showing a phone number is flagged through OCR.
- MD-03: a QR code is flagged, both in an image and on a PDF page.
- MD-04: a PDF with a text layer, a scanned PDF and a DOCX are flagged, and metadata is removed before sharing.
- MD-05: YouTube link format and availability; contact details in the title or description (using faked HTTP responses); a change after approval hides the video.
- MD-06: nothing with unresolved findings can be published, relayed or shared.

**PR: products**
- PR-01: create, submit, approve & publish, and the product appears in the catalog with customer prices.
- PR-02: editing a live product leaves the page unchanged until approval; approval swaps it in one step at the same URL; rejection keeps the live version.
- PR-03: stock and pause changes apply instantly without review.
- PR-04: each offering type has its own price, MOQ, lead time and inventory, with validation per type.
- PR-05: the duplicate rules.
- PR-06: preview access, the banner, `noindex` and images served securely.
- PR-07: status labels, and suspension hiding products.

**PC: pricing**
- PC-01: markup rule order, and percentage plus fixed amount.
- PC-02: rounding; vendor price tiers turned into customer tiers.
- PC-03: GST as CGST + SGST, IGST or export; charges; round-off; amount in words.
- PC-04: recalculating catalog prices when a rule changes, without changing offers already sent.
- PC-05: margin and vendor prices are visible only to the right roles.

**QT: quotations**
- QT-01: a registered customer submits.
- QT-02: guest email code: attempt and resend limits, linking to an account, cleanup after 24 hours.
- QT-03: spam controls: Turnstile (faked), honeypot, rate limits, blocklist, merging duplicates.
- QT-04: every allowed and blocked status change, from the transition table.
- QT-05: vendor deadlines, reminders, overdue, late flag and extensions, using simulated time.
- QT-06: offer and PDF: number, terms, validity, branding, stored hash, older revisions superseded. The PDF text is read with `pdftotext`.
- QT-07: expiry; accepting an expired offer is refused by the server; revise and resend works.
- QT-08: follow-up reminders and the dashboard lists.
- QT-09: internal notes never appear in customer or vendor pages, JSON, PDFs or emails.
- QT-10: no route connects customer and vendor; relayed messages are admin copies with contact details removed.
- QT-11: tracking links, and the email code required before acting from one.

**VN: vendors**
- VN-01: registration, approval or rejection, resubmission.
- VN-02: invitation for an admin-created vendor.
- VN-03: public profile changes are held for review; private ones apply at once.

**UX: customer website**
- UX-01: every public page returns 200 with SEO tags and valid JSON-LD; the sitemap lists only published items.
- UX-02: search and filters return the right results by offering type, customer price, MOQ, category, origin and verified suppliers.
- UX-03: browser tests at 390×844 and 1440×900: quote popup vs full-screen sheet, guest email code, bottom tab bar, filter sheet, offering switcher, sticky Get Quote.
- UX-04: axe finds no serious issues, and a quote can be submitted with the keyboard only. The quote part runs in Phase 5.
- UX-05: query limits are checked by tests; Lighthouse targets are checked in Phase 6.

**OP: operations**
- OP-01: the environment checks in §2.2; no privileged containers, no socket mounts, only localhost ports.
- OP-02: audits clean, licence allowlist passes, lock files and image digests pinned.
- OP-03: every phase has a commit and tag, and the repo has no remote.

**v2.1 additions**
- AC-08: row-level security. With a vendor context set, raw SQL against every vendor-owned table and the briefs view returns only that vendor's rows. With no context set, it returns nothing. Staff and system contexts see everything.
- PC-06: vendors can read and edit their own internal prices. They never see other vendors' prices or responses, markup rules, customer offer lines, margins or accepted prices. This is checked across panel pages, Livewire payloads, exports and emails.
- QT-12: every v2.1 #2 check at submission, assignment, response, offer sending and acceptance. Admin overrides need a reason and are logged.
- QT-13: double submits and replays with the same idempotency key create one record. When two status changes race, exactly one succeeds and the other gets a conflict. Sending the same offer twice creates one offer and one PDF.
- QT-14: tracking tokens are random, stored hashed, expire, and can be revoked and replaced. They never appear in server logs or `Referer` headers. Tracking pages send `no-referrer`, `no-store` and `noindex`.
- QT-15: several vendor requests stay open at once. The workspace counts (assigned, responded, pending, overdue, declined) stay correct whatever order responses arrive in. Closing the quotation withdraws the remaining requests.
- MD-07:
  - ClamAV rejects the standard EICAR malware test file.
  - These are rejected: mismatched or disallowed file types, macro-enabled files, nested or oversized archives, encrypted PDFs, and documents over the page limit.
  - Every page of an allowed document is scanned.

Tests that read the public catalog use `DatabaseTruncation`, because `mp_catalog` has its own database session and wouldn't see uncommitted test data. All other tests use `RefreshDatabase`.

## 13. Assumptions (I'll go with these unless you change them)
- **Guests verify by email code.** SMS or WhatsApp codes come later, because sending SMS in India requires DLT registration.
- **Turnstile:** Cloudflare's test keys in development; you'll need real keys before launch.
- **YouTube:** the Data API key is optional. Without it, only the title and channel are scanned, and the admin's manual review covers the rest.
- **Prices and GST:**
  - Catalog prices are shown excluding GST.
  - GST rates are configurable, not built in.
  - No e-invoicing, since GST invoicing is out of scope.
- **No stock is reserved when a quote is accepted**, because order management is out of scope.
- **Visibility:**
  - Customers see the vendor's name, logo, description, video, verified badge, business type, years in business and categories.
  - Phone, email, WhatsApp, address, GSTIN and documents stay admin-only.
- **Branding:** the placeholder name "Marketplace" and a red primary colour, both changeable in Settings and finalised at the design checkpoint.
- **Hosting** is chosen in Phase 6, using the same container image.

## 14. How to verify
**Environment**
- `docker context inspect rootless` and `docker info` both show rootless mode.
- `stat -c '%U:%G %a' /var/run/docker.sock` still shows `root:docker 660`.
- `id -nG` does not include `docker`.

**Automated**

| Command | What it checks |
|---|---|
| `./dev test --parallel` | Full test suite |
| `./dev test --group=browser` | Browser tests |
| `./dev composer audit` and `./dev npm audit` | Known security issues in dependencies |
| `./dev pint --test` and `./dev phpstan` | Code style and static analysis |
| `./dev test --coverage --min=90` | Coverage of the critical areas |

**Manual walkthrough** (demo data; app at 127.0.0.1:8080, test emails at 127.0.0.1:8025)
1. Register a vendor and approve it.
2. Add a product offered as both White Labeling and Ready to Ship, each with its own prices, MOQ and stock, then publish it.
3. Edit the live product. Confirm the old version stays live, check the comparison and preview, approve, and confirm the swap.
4. Upload an image showing a phone number and a QR code; both should be flagged.
5. Submit a quote as a guest, verify with the email code, and open the tracking link.
6. As an admin:
   - assign the quote to a vendor with a deadline;
   - let the deadline pass using simulated time;
   - have the vendor respond;
   - build an offer with markup, GST and shipping, and send the PDF.
7. As the customer, ask for changes. As the admin, send a revised offer and let it expire. Then revise and resend, and have the customer accept.
8. Confirm the vendor never saw any customer details, and the customer never saw vendor prices or contact details.
9. Check the home, listing, product and quote screens at 390 px and 1440 px.
