<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Catalog\CatalogFaq;
use Illuminate\Contracts\View\View;

/** Become a Supplier (/become-a-supplier): how selling works, what buyers see, and the supplier FAQs. */
final class BecomeSupplierController
{
    public function __invoke(): View
    {
        return view('storefront.become-supplier', [
            'faqs' => array_values(FaqController::query(FaqController::SUPPLIER_TOPIC)->limit(8)->get()
                ->map(fn (CatalogFaq $faq): array => ['question' => $faq->question, 'answer' => $faq->answer])
                ->all()),
        ]);
    }
}
