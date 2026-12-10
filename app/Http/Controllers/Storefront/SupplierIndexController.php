<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\PublicVendorData;
use App\Models\Catalog\CatalogProduct;
use App\Models\Catalog\CatalogVendor;
use App\Support\Database\SearchDialect;
use Illuminate\Contracts\View\View;

/**
 * Suppliers (/suppliers): every approved supplier as a card, verified suppliers and those with the most products
 * first. A card's cover is a photo of one of the supplier's published products, and its play button opens the
 * supplier's approved video. Cards link to the supplier's profile, which lists their products. Read from the public
 * catalog copy only, so no contact details can appear.
 */
final class SupplierIndexController
{
    private const int PER_PAGE = 12;

    public function __invoke(): View
    {
        $suppliers = CatalogVendor::query()
            ->orderByDesc('is_verified')
            ->orderByDesc('product_count')
            ->orderBy('display_name')
            ->orderBy('vendor_id')
            ->paginate(self::PER_PAGE, CatalogVendor::COLUMNS);

        // One query for the covers: each supplier's featured or newest product that has a photo.
        $covers = [];
        $ids = $suppliers->getCollection()->pluck('vendor_id')->all();
        if ($ids !== []) {
            $products = CatalogProduct::query()
                ->select(['product_id', 'vendor_id', 'name', 'images'])
                ->whereIn('vendor_id', $ids)
                ->orderByDesc('is_featured')
                ->orderByRaw(SearchDialect::orderNullsLast('published_at', 'desc'))
                ->orderBy('product_id')
                ->get();
            foreach ($products as $product) {
                $image = ((array) $product->images)[0] ?? null;
                if (! isset($covers[$product->vendor_id]) && is_array($image) && is_string($image['url'] ?? null)) {
                    $covers[$product->vendor_id] = [
                        'url' => $image['url'],
                        'placeholder' => is_string($image['placeholder'] ?? null) ? $image['placeholder'] : null,
                        'width' => isset($image['width']) ? (int) $image['width'] : null,
                        'height' => isset($image['height']) ? (int) $image['height'] : null,
                    ];
                }
            }
        }

        return view('storefront.suppliers.index', [
            'suppliers' => $suppliers->through(fn (CatalogVendor $vendor): array => [
                'supplier' => PublicVendorData::fromModel($vendor),
                'cover' => $covers[$vendor->vendor_id] ?? null,
            ]),
        ]);
    }
}
