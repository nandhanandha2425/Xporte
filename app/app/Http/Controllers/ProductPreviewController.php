<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\PreviewProductBuilder;
use App\Enums\VendorStatus;
use App\Models\ProductRevision;
use App\Models\User;
use App\Settings\CatalogSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Private preview of any product revision using the public product page template (docs/plan.md §8.2, PR-04).
 */
class ProductPreviewController extends Controller
{
    public function __invoke(Request $request, ProductRevision $revision, PreviewProductBuilder $builder): View
    {
        /** @var User $user */
        $user = $request->user();
        $revision->loadMissing(['product', 'vendor']);
        abort_if($user->isVendor() && $user->vendorStatus() !== VendorStatus::Approved, 403);
        Gate::forUser($user)->authorize('preview', $revision->product);

        return view('storefront.products.show', [
            'product' => $builder->build($revision, $user),
            'previewBanner' => sprintf(
                'Preview · Rev %d · %s',
                $revision->number,
                $revision->state->getLabel(),
            ),
            'showPrices' => app(CatalogSettings::class)->show_indicative_prices_publicly,
        ]);
    }
}
