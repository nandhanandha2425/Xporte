<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\ProductSearch;
use App\Enums\OfferingType;
use App\Models\Catalog\CatalogCategory;
use App\Models\Catalog\CatalogPage;
use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogVendor;
use Carbon\CarbonInterface;
use Illuminate\Http\Response;
use XMLWriter;

/**
 * sitemap.xml (docs/plan.md §9.3, UX-01): the public pages, every category and sourcing-type page, published content
 * pages, and every published product and supplier from the public catalog copy, which holds nothing else. Written
 * with PHP's XMLWriter rather than spatie/laravel-sitemap, which would add a crawler and HTTP client this does not
 * need (docs/dependencies.md). One file holds up to 50,000 addresses, the protocol's limit.
 */
final class SitemapController
{
    private const int MAX_URLS = 50_000;

    public function __invoke(ProductSearch $search): Response
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $count = 0;
        $add = function (string $url, ?CarbonInterface $modified = null) use ($xml, &$count): void {
            if ($count >= self::MAX_URLS) {
                return;
            }
            $count++;
            $xml->startElement('url');
            $xml->writeElement('loc', $url);
            if ($modified !== null) {
                $xml->writeElement('lastmod', $modified->toAtomString());
            }
            $xml->endElement();
        };

        foreach (['home', 'storefront.products.index', 'storefront.categories.index', 'storefront.suppliers.index', 'storefront.become-supplier', 'storefront.about', 'storefront.faqs', 'storefront.contact'] as $route) {
            $add(route($route));
        }
        foreach (OfferingType::cases() as $type) {
            $add(route('storefront.offerings.show', ['offering' => $type->slug()]));
        }
        $search->categories()->each(fn (CatalogCategory $category) => $add(route('storefront.categories.show', ['slug' => $category->slug])));

        // Terms and privacy are listed once published; until then their placeholder is kept out of search results.
        // Published only. PostgreSQL hid drafts through row-level security; on MySQL the scope does it.
        $pages = CatalogPage::query()->forPublicPages()->where('slug', '!=', 'about')->orderBy('slug')->get(['slug', 'updated_at']);
        foreach ($pages as $page) {
            $route = ContentPageController::FIXED[$page->slug] ?? null;
            $add($route !== null ? route($route) : route('storefront.pages.show', ['slug' => $page->slug]), $page->updated_at);
        }

        CatalogVendor::query()->select(['vendor_id', 'slug', 'updated_at'])
            ->orderBy('vendor_id')->limit(self::MAX_URLS - $count)->cursor()
            ->each(fn (CatalogVendor $vendor) => $add(route('storefront.suppliers.show', ['slug' => $vendor->slug]), $vendor->updated_at));
        CatalogProduct::query()->select(['product_id', 'slug', 'updated_at'])
            ->orderBy('product_id')->limit(self::MAX_URLS - $count)->cursor()
            ->each(fn (CatalogProduct $product) => $add(route('storefront.products.show', ['slug' => $product->slug]), $product->updated_at));

        $xml->endElement();
        $xml->endDocument();

        return response($xml->outputMemory(), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
