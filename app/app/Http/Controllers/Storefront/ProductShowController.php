<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\PublicProductData;
use App\Models\Catalog\CatalogProduct;
use App\Settings\CatalogSettings;
use Illuminate\Contracts\View\View;

final class ProductShowController
{
    public function __invoke(string $slug, CatalogSettings $settings): View
    {
        $row = CatalogProduct::query()
            ->forPublicPages(withOfferings: true)
            ->where('slug', $slug)
            ->firstOrFail();

        $showPrices = $settings->show_indicative_prices_publicly;
        $product = PublicProductData::fromModel($row, $showPrices);

        return view('storefront.products.show', [
            'product' => $product,
            'showPrices' => $showPrices,
            'structuredData' => $this->structuredData($product),
        ]);
    }

    /** @return array<string, mixed> */
    private function structuredData(PublicProductData $product): array
    {
        $canonical = route('storefront.products.show', ['slug' => $product->slug]);
        $entry = [
            '@type' => 'Product',
            'name' => $product->name,
            'url' => $canonical,
        ];

        if ($product->shortDescription !== null) {
            $entry['description'] = $product->shortDescription;
        }

        if ($product->images !== []) {
            $entry['image'] = array_map(fn (array $image): string => url($image['url']), $product->images);
        }

        if ($product->priceMin !== null) {
            $entry['offers'] = [
                '@type' => 'AggregateOffer',
                'lowPrice' => $product->priceMin,
                'highPrice' => $product->priceMax ?? $product->priceMin,
                'priceCurrency' => 'INR',
            ];
        }

        return ['@context' => 'https://schema.org', ...$entry];
    }
}
