<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\PublicOfferingData;
use App\Domain\Catalog\PublicProductData;
use App\Domain\Security\QuotationSpamGuard;
use App\Enums\OfferingType;
use App\Models\Catalog\CatalogProduct;
use App\Models\User;
use App\Settings\CatalogSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class QuoteController
{
    public function __invoke(Request $request, CatalogSettings $settings, QuotationSpamGuard $spam): View
    {
        $slug = $request->query('product');
        $selectedType = $request->query('offering');
        $type = is_string($selectedType) ? OfferingType::tryFrom($selectedType) : null;

        $product = is_string($slug) && $slug !== ''
            ? PublicProductData::fromModel(
                CatalogProduct::query()->forPublicPages(withOfferings: true)->where('slug', $slug)->firstOrFail(),
                $settings->show_indicative_prices_publicly,
            )
            : null;

        $offering = collect($product->offerings ?? [])->first(
            fn (PublicOfferingData $item): bool => $item->type === $type,
        ) ?? ($product->offerings[0] ?? null);

        $inDialog = $request->query('dialog') === '1';
        $user = $request->user();
        $buyer = $user instanceof User && $user->isCustomer() ? $user : null;
        $canSubmit = $user === null || $buyer?->isActive() === true;

        return view($inDialog ? 'storefront.quote.form' : 'storefront.quote.show', [
            'product' => $product,
            'offering' => $offering,
            'inDialog' => $inDialog,
            'requestKey' => (string) Str::uuid(),
            'formStarted' => $canSubmit ? $spam->started(QuoteSubmissionController::scope($request, $spam)) : null,
            'buyer' => $buyer,
            'siteKey' => $user === null ? $spam->siteKey() : null,
            'canSubmit' => $canSubmit,
        ]);
    }
}
