<?php

namespace Tests\Support;

use Illuminate\Routing\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * AC-01: the expected result of every route for every persona (docs/plan.md §12). Results are written as the status
 * code, plus the redirect path for redirects ("302 /login"). Routes are keyed by name, or by method and URI when
 * unnamed. tests/Feature/Access/RouteAccessTest.php fails when a route has no entry here, or an entry has no route.
 */
final class RouteAccessMatrix
{
    private const array CUSTOMERS = ['customer', 'customer_unverified', 'customer_guest', 'customer_suspended'];

    private const array BUYERS = ['guest', 'customer', 'customer_unverified', 'customer_guest'];

    /** Vendors that may sign in to the supplier panel: every status except suspended (AC-05). */
    private const array PANEL_VENDORS = ['vendor_draft', 'vendor_pending', 'vendor_approved', 'vendor_rejected'];

    private const array VENDORS = [...self::PANEL_VENDORS, 'vendor_suspended'];

    /** Staff roles with the dashboard permission and two-factor sign-in set up. */
    private const array DASHBOARD_STAFF = ['staff_super_admin', 'staff_admin', 'staff_sales', 'staff_catalog', 'staff_support'];

    private const array STAFF = [...self::DASHBOARD_STAFF, 'staff_no_role', 'staff_no_mfa', 'staff_suspended'];

    /** @return array<string, array<string, string>> route key => persona => expected result */
    public static function expectations(): array
    {
        $signedInElsewhere = self::outcomes('', [
            '200' => ['guest'],
            '302 /account' => self::CUSTOMERS,
            '302 /vendor' => self::VENDORS,
            '302 /admin' => self::STAFF,
        ]);

        return [
            // Customer website.
            'home' => self::everyone('200'),
            'storefront.products.index' => self::everyone('200'),
            'storefront.products.show' => self::everyone('404'),
            'storefront.categories.index' => self::everyone('200'),
            'storefront.categories.show' => self::everyone('404'),
            'storefront.offerings.show' => self::everyone('200'),
            'storefront.currency' => self::everyone('302 /'), // an unknown currency goes back with an error
            'storefront.offerings.legacy' => self::everyone('301 /custom-manufacturing'),
            'storefront.suppliers.index' => self::everyone('200'),
            'storefront.suppliers.show' => self::everyone('404'),
            'storefront.quote' => self::everyone('200'),
            'storefront.quote.store' => self::outcomes('403', ['302 /' => self::BUYERS]),
            'storefront.quote.verify' => self::outcomes('403', ['404' => self::BUYERS]),
            'storefront.quote.verify.submit' => self::outcomes('403', ['404' => self::BUYERS]),
            'storefront.quote.resend' => self::outcomes('403', ['404' => self::BUYERS]),
            'storefront.quote.received' => self::everyone('404'),
            'storefront.quote.track' => self::everyone('200'),
            'storefront.quote.track.exchange' => self::everyone('302 /track'),
            'storefront.quote.track.revoke' => self::everyone('302 /track'),
            'storefront.quote.track.renew' => self::everyone('302 /track'),
            'storefront.quote.track.renew.verify' => self::everyone('302 /track'),
            'storefront.quote.track.messages.store' => self::everyone('404'),
            'storefront.quote.track.offers.pdf' => self::everyone('404'),
            'storefront.quote.track.offers.decision.send' => self::everyone('404'),
            'storefront.quote.track.offers.decision.verify' => self::everyone('404'),
            'storefront.quotations.index' => self::outcomes('403', [
                '302 /login' => ['guest'], '200' => ['customer', 'customer_guest'], '302 /verify-email' => ['customer_unverified'],
            ]),
            'storefront.quotations.show' => self::outcomes('403', [
                '302 /login' => ['guest'], '404' => ['customer', 'customer_guest'], '302 /verify-email' => ['customer_unverified'],
            ]),
            'storefront.quotations.decide' => self::outcomes('403', [
                '302 /login' => ['guest'], '404' => ['customer', 'customer_guest'], '302 /verify-email' => ['customer_unverified'],
            ]),
            'storefront.quotations.messages.store' => self::outcomes('403', [
                '302 /login' => ['guest'], '404' => ['customer', 'customer_guest'], '302 /verify-email' => ['customer_unverified'],
            ]),
            'storefront.quotations.verify' => self::everyone('404'),
            'quotation-offers.pdf' => self::outcomes('403', [
                '302 /login' => ['guest'], '404' => ['customer', 'customer_guest'], '302 /verify-email' => ['customer_unverified'],
            ]),
            'storefront.become-supplier' => self::everyone('200'),
            // About, terms and privacy answer before an admin publishes them; other content pages exist only once published.
            'storefront.about' => self::everyone('200'),
            'storefront.terms' => self::everyone('200'),
            'storefront.privacy' => self::everyone('200'),
            'storefront.pages.show' => self::everyone('404'),
            'storefront.faqs' => self::everyone('200'),
            'storefront.contact' => self::everyone('200'),
            'storefront.contact.store' => self::everyone('302 /'), // an empty message fails validation and goes back
            'sitemap' => self::everyone('200'),
            'robots' => self::everyone('200'),
            'storefront.wishlist' => self::outcomes('403', [
                '302 /login' => ['guest'],
                '200' => ['customer', 'customer_guest'],
                '302 /verify-email' => ['customer_unverified'],
            ]),
            'storefront.wishlist.toggle' => self::outcomes('403', [
                '302 /login' => ['guest'],
                '404' => ['customer', 'customer_guest'], // no such product
                '302 /verify-email' => ['customer_unverified'],
            ]),

            // Public catalog API v1: the same answer for everyone, signed in or not.
            'api.v1.categories.index' => self::everyone('200'),
            'api.v1.products.index' => self::everyone('200'),
            'api.v1.products.show' => self::everyone('404'),
            'api.v1.suppliers.show' => self::everyone('404'),
            'api.v1.search.suggest' => self::everyone('200'),
            'login' => $signedInElsewhere,
            'register' => $signedInElsewhere,
            'password.request' => $signedInElsewhere,
            'password.reset' => $signedInElsewhere,
            'verification.notice' => self::outcomes('403', [
                '302 /login' => ['guest'],
                '200' => ['customer_unverified'],
                '302 /account' => ['customer', 'customer_guest'],
            ]),
            'account' => self::outcomes('403', [
                '302 /login' => ['guest'],
                '200' => ['customer', 'customer_guest'],
                '302 /verify-email' => ['customer_unverified'],
            ]),
            'logout' => self::outcomes('302 /', ['302 /login' => ['guest']]),
            // An unknown file is not found for everyone signed in; SecureFilesTest covers real files and signatures.
            'files.show' => self::outcomes('404', ['302 /login' => ['guest']]),
            'products.preview' => self::outcomes('404', ['302 /login' => ['guest']]),

            // Admin panel: staff only, with two-factor sign-in (docs/plan.md §2, AC-01).
            'filament.admin.auth.login' => self::outcomes('302 /admin', ['200' => ['guest']]),
            'filament.admin.auth.password-reset.request' => self::outcomes('302 /admin', ['200' => ['guest']]),
            'filament.admin.auth.password-reset.reset' => self::everyone('403'), // unsigned link
            'filament.admin.auth.logout' => self::outcomes('403', [
                '302 /admin/login' => ['guest', ...self::DASHBOARD_STAFF, 'staff_no_role', 'staff_no_mfa'],
            ]),
            'filament.admin.pages.dashboard' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '200' => self::DASHBOARD_STAFF,
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]),
            'filament.admin.resources.moderation.index' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '200' => ['staff_super_admin', 'staff_admin', 'staff_catalog'],
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]),
            'filament.admin.resources.vendors.index' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '200' => self::DASHBOARD_STAFF,
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]),
            'filament.admin.resources.customers.index' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '200' => ['staff_super_admin', 'staff_admin', 'staff_sales', 'staff_support'],
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]),
            'filament.admin.resources.quotations.index' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '200' => ['staff_super_admin', 'staff_admin', 'staff_sales', 'staff_support'],
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]),
            'filament.admin.resources.quotations.view' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '404' => ['staff_super_admin', 'staff_admin', 'staff_sales', 'staff_support'],
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]),
            'filament.admin.offers.preview' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '404' => ['staff_super_admin', 'staff_admin', 'staff_sales'],
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]),
            'filament.admin.offers.pdf' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '404' => ['staff_super_admin', 'staff_admin', 'staff_sales'],
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]),
            'filament.admin.resources.categories.index' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '200' => ['staff_super_admin', 'staff_admin', 'staff_catalog'],
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]),
            'filament.admin.resources.markup-rules.index' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '200' => ['staff_super_admin', 'staff_admin', 'staff_sales'],
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]),
            'filament.admin.pages.settings.catalog' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '200' => ['staff_super_admin'],
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]),
            'filament.admin.pages.settings.tax' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '200' => ['staff_super_admin'],
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]),
            ...self::phaseTwoAdminRoutes(),
            'filament.admin.auth.profile' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '200' => [...self::DASHBOARD_STAFF, 'staff_no_role'],
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]),
            'filament.admin.auth.multi-factor-authentication.set-up-required' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '302 /admin/profile' => [...self::DASHBOARD_STAFF, 'staff_no_role'],
                '200' => ['staff_no_mfa'],
            ]),

            // Supplier panel: vendor accounts that are not suspended.
            'filament.vendor.auth.login' => self::outcomes('302 /vendor', ['200' => ['guest']]),
            'filament.vendor.auth.register' => self::outcomes('302 /vendor', ['200' => ['guest']]),
            'filament.vendor.auth.password-reset.request' => self::outcomes('302 /vendor', ['200' => ['guest']]),
            'filament.vendor.auth.password-reset.reset' => self::everyone('403'), // unsigned link
            'filament.vendor.auth.logout' => self::outcomes('403', ['302 /vendor/login' => ['guest', ...self::PANEL_VENDORS]]),
            'filament.vendor.pages.dashboard' => self::outcomes('403', ['302 /vendor/login' => ['guest'], '200' => self::PANEL_VENDORS]),
            'filament.vendor.pages.company' => self::outcomes('403', [
                '302 /vendor/login' => ['guest'],
                '200' => ['vendor_approved'],
                '302 /vendor' => ['vendor_draft', 'vendor_pending', 'vendor_rejected'],
            ]),
            'filament.vendor.resources.inventory.index' => self::outcomes('403', [
                '302 /vendor/login' => ['guest'],
                '200' => ['vendor_approved'],
                '302 /vendor' => ['vendor_draft', 'vendor_pending', 'vendor_rejected'],
            ]),
            'filament.vendor.resources.products.index' => self::outcomes('403', [
                '302 /vendor/login' => ['guest'],
                '200' => ['vendor_approved'],
                '302 /vendor' => ['vendor_draft', 'vendor_pending', 'vendor_rejected'],
            ]),
            'filament.vendor.resources.products.create' => self::outcomes('403', [
                '302 /vendor/login' => ['guest'],
                '200' => ['vendor_approved'],
                '302 /vendor' => ['vendor_draft', 'vendor_pending', 'vendor_rejected'],
            ]),
            'filament.vendor.resources.products.edit' => self::outcomes('403', [
                '302 /vendor/login' => ['guest'],
                '404' => ['vendor_approved'],
                '302 /vendor' => ['vendor_draft', 'vendor_pending', 'vendor_rejected'],
            ]),
            'filament.vendor.resources.quotation-briefs.index' => self::outcomes('403', [
                '302 /vendor/login' => ['guest'],
                '200' => ['vendor_approved'],
                '302 /vendor' => ['vendor_draft', 'vendor_pending', 'vendor_rejected'],
            ]),
            'filament.vendor.resources.quotation-briefs.view' => self::outcomes('403', [
                '302 /vendor/login' => ['guest'],
                '404' => ['vendor_approved'],
                '302 /vendor' => ['vendor_draft', 'vendor_pending', 'vendor_rejected'],
            ]),
            'filament.vendor.auth.profile' => self::outcomes('403', [
                '302 /vendor/login' => ['guest'],
                '200' => ['vendor_approved'],
                '302 /vendor' => ['vendor_draft', 'vendor_pending', 'vendor_rejected'],
            ]),

            // Filament export and import downloads: staff-only tables, so no one else can see a record.
            'filament.exports.download' => self::outcomes('404', ['401' => ['guest']]),
            'filament.imports.failed-rows.download' => self::outcomes('404', ['401' => ['guest']]),

            // Livewire endpoints and scripts.
            'default-livewire.update' => self::everyone('404'), // not a Livewire request
            'livewire.upload-file' => self::everyone('401'), // unsigned
            'livewire.preview-file' => self::everyone('401'), // unsigned
            'GET livewire-*/livewire.js' => self::everyone('200'),
            'GET livewire-*/livewire.min.js.map' => self::everyone('200'),
            'GET livewire-*/livewire.csp.min.js.map' => self::everyone('200'),
            'GET livewire-*/js/{component}.js' => self::everyone('404'),
            'GET livewire-*/css/{component}.css' => self::everyone('404'),
            'GET livewire-*/css/{component}.global.css' => self::everyone('404'),

            'GET up' => self::everyone('200'),
        ];
    }

    public static function key(Route $route): string
    {
        return $route->getName() ?? $route->methods()[0].' '.(string) preg_replace('/^livewire-[0-9a-f]+/', 'livewire-*', $route->uri());
    }

    /** @return array<string, array<string, string>> */
    private static function phaseTwoAdminRoutes(): array
    {
        $content = ['staff_super_admin', 'staff_admin', 'staff_support'];
        $routes = [
            'resources.activity-log.index' => ['staff_super_admin', 'staff_admin'],
            'resources.announcements.index' => $content,
            'resources.banners.index' => $content,
            'resources.blocklist.index' => ['staff_super_admin', 'staff_admin'],
            'resources.contact-enquiries.index' => $content,
            'resources.faqs.index' => $content,
            'resources.pages.index' => $content,
            'resources.roles.index' => ['staff_super_admin'],
            'resources.staff.index' => ['staff_super_admin', 'staff_admin'],
            'pages.reports' => ['staff_super_admin', 'staff_admin', 'staff_sales'],
            'pages.settings.brand' => ['staff_super_admin'],
            'pages.settings.quotations' => ['staff_super_admin'],
            'pages.settings.security' => ['staff_super_admin'],
            'resources.products.index' => self::DASHBOARD_STAFF,
            'resources.products.create' => ['staff_super_admin', 'staff_admin', 'staff_catalog'],
        ];
        $rules = [
            'filament.admin.resources.products.view' => self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '404' => self::DASHBOARD_STAFF,
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]),
        ];
        foreach ($routes as $name => $roles) {
            $rules['filament.admin.'.$name] = self::outcomes('403', [
                '302 /admin/login' => ['guest'],
                '200' => $roles,
                '302 /admin/multi-factor-authentication/set-up' => ['staff_no_mfa'],
            ]);
        }

        return $rules;
    }

    /** A request path for the route, with sample values for its parameters (none of them refer to real records). */
    public static function uri(Route $route): string
    {
        return '/'.ltrim((string) preg_replace_callback('/\{([^}:?]+)(?::[^}]+)?\??\}/', fn (array $match) => match ($match[1]) {
            'media' => '00000000-0000-4000-8000-000000000000',
            'export', 'import', 'revision', 'record' => '999999',
            'component' => 'missing-component',
            'offering' => 'custom-manufacturing',
            'filename' => 'missing.png',
            default => 'sample-'.$match[1],
        }, $route->uri()), '/');
    }

    /** @param  TestResponse<Response>  $response */
    public static function outcome(TestResponse $response): string
    {
        $status = (string) $response->getStatusCode();
        if (! $response->isRedirect()) {
            return $status;
        }

        $path = parse_url((string) $response->headers->get('Location'), PHP_URL_PATH);

        return $status.' '.(is_string($path) && $path !== '' ? $path : '/');
    }

    /** @return array<string, string> */
    private static function everyone(string $outcome): array
    {
        return array_fill_keys(Personas::ALL, $outcome);
    }

    /**
     * @param  array<int|string, list<string>>  $exceptions  outcome => personas (PHP turns keys such as '200' into ints)
     * @return array<string, string>
     */
    private static function outcomes(string $otherwise, array $exceptions): array
    {
        $outcomes = self::everyone($otherwise);
        foreach ($exceptions as $outcome => $personas) {
            foreach ($personas as $persona) {
                $outcomes[$persona] = (string) $outcome;
            }
        }

        return $outcomes;
    }
}
