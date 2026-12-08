# LGPL Components & Corresponding-Source Offer

This marketplace uses `dompdf/dompdf` (LGPL-2.1), `dompdf/php-font-lib` (LGPL-2.1-or-later), and `dompdf/php-svg-lib` (LGPL-3.0-or-later) via `barryvdh/laravel-dompdf` (MIT) to render verified customer quotation PDFs completely offline.

## Deployment Model vs. Distribution

- **Hosted SaaS / Single-Operator VPS deployment:** Running the marketplace web application behind a reverse proxy for public users without distributing the container image or PHP source archive is network interaction, not software distribution, under LGPL-2.1 / LGPL-3.0.
- **Image or Appliance Distribution:** If the built container image (`marketplace/php-prod`) or application archive is distributed externally (for example, to a client hosting their own instance), the operator MUST satisfy LGPL §4 / §6 requirements:
  1. Ship the root [`NOTICE`](../NOTICE) file alongside the deployment archive/image (`/app/NOTICE` or release bundle).
  2. Preserve the unmodified Composer packages and `composer.lock` pinning exact upstream tarballs (`dist.url` + `dist.reference` + `dist.shasum`).
  3. Supply either the complete source archive of those three LGPL packages with any release bundle or fulfil written requests within three years using the archived release artifact matching `composer.lock` in git history.

## Retrieving Exact Upstream Source for Shipped Versions

Operators can verify and archive the exact upstream dist/source bundles referenced by `composer.lock` at release time:

```bash
php -r '
$lock = json_decode(file_get_contents("composer.lock"), true);
foreach ($lock["packages"] as $pkg) {
    if (str_starts_with($pkg["name"], "dompdf/")) {
        printf("%s %s (%s) -> %s\n", $pkg["name"], $pkg["version"], implode(",", $pkg["license"]), $pkg["source"]["url"]);
    }
}
'
```

See also [docs/dependencies.md](dependencies.md) for verified versions and review dates of all container images, PHP/Node packages, and OS tools.
