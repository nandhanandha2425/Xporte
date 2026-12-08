<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Catalog\CatalogPage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Content pages written by admins (About Us, Terms of Use, Privacy Policy and any other published page). Bodies are
 * cleaned when saved and cleaned again here, so HTML written straight into the database cannot reach the browser.
 * About, terms and privacy have fixed addresses that work before an admin publishes them: About falls back to a
 * description of how the marketplace works, and terms and privacy to a notice that they are being prepared.
 */
final class ContentPageController
{
    /** Pages with their own address. /pages/{slug} redirects to it, so each page has one URL. */
    public const array FIXED = ['about' => 'storefront.about', 'terms' => 'storefront.terms', 'privacy' => 'storefront.privacy'];

    public function __invoke(Request $request, string $slug): View|RedirectResponse
    {
        if ($request->routeIs('storefront.pages.show') && isset(self::FIXED[$slug])) {
            return redirect()->route(self::FIXED[$slug], status: 301);
        }

        // Published only: on PostgreSQL the catalog role cannot see drafts; this keeps the same behaviour on MySQL.
        $page = CatalogPage::query()
            ->forPublicPages()
            ->where('slug', $slug)
            ->first(['slug', 'title', 'body', 'seo_title', 'seo_description', 'published_at', 'updated_at']);

        if ($page === null) {
            abort_unless(isset(self::FIXED[$slug]), 404);

            return view('storefront.pages.fallback', ['slug' => $slug]);
        }

        $canonical = isset(self::FIXED[$slug]) ? route(self::FIXED[$slug]) : route('storefront.pages.show', ['slug' => $slug]);

        return view('storefront.pages.show', [
            'title' => $page->title,
            'seoTitle' => $page->seo_title ?? $page->title,
            'description' => $page->seo_description
                ?? Str::limit(Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', $page->body)), ENT_QUOTES | ENT_HTML5)), 300),
            'body' => Str::sanitizeHtml($page->body),
            'updatedAt' => $page->updated_at ?? $page->published_at,
            'canonical' => $canonical,
        ]);
    }
}
