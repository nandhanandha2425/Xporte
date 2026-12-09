<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Accounts\SavedProducts;
use App\Domain\Catalog\PublicProductData;
use App\Models\Catalog\CatalogProduct;
use App\Models\User;
use App\Settings\CatalogSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Wishlist (/wishlist): the products a customer saved, most recent first. Only products that are still published are
 * shown. The heart on product cards and pages posts to toggle(); with JavaScript it answers in JSON instead of
 * reloading the page.
 */
final class WishlistController
{
    public function index(Request $request, SavedProducts $saved, CatalogSettings $settings): View
    {
        $customer = $request->user();
        abort_unless($customer instanceof User, 403);

        $showPrices = $settings->show_indicative_prices_publicly;
        $ids = $saved->productIds($customer);
        $order = array_flip($ids);
        $products = $ids === [] ? [] : array_values(CatalogProduct::query()
            ->forPublicPages()
            ->whereIn('product_id', $ids)
            ->get()
            ->sortBy(fn (CatalogProduct $product): int => $order[$product->product_id] ?? PHP_INT_MAX)
            ->map(fn (CatalogProduct $product): PublicProductData => PublicProductData::fromModel($product, $showPrices))
            ->all());

        return view('storefront.wishlist', [
            'products' => $products,
            'showPrices' => $showPrices,
            'limit' => SavedProducts::LIMIT,
        ]);
    }

    public function toggle(Request $request, string $slug, SavedProducts $saved): JsonResponse|RedirectResponse
    {
        $customer = $request->user();
        abort_unless($customer instanceof User, 403);

        $product = CatalogProduct::query()->where('slug', $slug)->firstOrFail(['product_id', 'slug', 'name']);
        $isSaved = $saved->toggle($customer, $product);
        $message = $isSaved ? 'Saved to your wishlist.' : 'Removed from your wishlist.';

        return $request->expectsJson()
            ? response()->json(['saved' => $isSaved, 'message' => $message])
            : back(fallback: route('storefront.products.show', ['slug' => $product->slug]))->with('status', $message);
    }
}
