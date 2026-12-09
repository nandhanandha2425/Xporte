<?php

namespace App\Policies;

use App\Auth\Permissions as P;
use App\Models\Banner;
use App\Models\Media;
use App\Models\Product;
use App\Models\ProductRevision;
use App\Models\Quotation;
use App\Models\QuotationOffer;
use App\Models\User;
use App\Models\Vendor;

/**
 * Who may open a stored file through SecureFiles (docs/plan.md §5 level 2, PV-08). Owners open their own files;
 * staff need the permission that matches what the file belongs to. Offer PDFs are never available to vendors (§7).
 */
class MediaPolicy extends Policy
{
    public static function staffAbilities(): array
    {
        return [
            'viewVendorFile' => P::VENDORS_VIEW,
            'viewProductFile' => P::PRODUCTS_VIEW,
            'viewQuotationFile' => P::QUOTATIONS_VIEW,
            'viewOfferPdf' => P::QUOTATIONS_DOWNLOAD_PDF,
            'viewContentFile' => P::CONTENT_VIEW,
        ];
    }

    public function view(User $user, Media $media): bool
    {
        if ($this->ownsVendorRecord($user, $media->vendor_id) || $this->ownsCustomerRecord($user, $media->customer_id)) {
            return true;
        }

        $ability = match ($media->model_type) {
            (new Vendor)->getMorphClass() => 'viewVendorFile',
            (new Product)->getMorphClass(), (new ProductRevision)->getMorphClass() => 'viewProductFile',
            (new Quotation)->getMorphClass() => 'viewQuotationFile',
            (new QuotationOffer)->getMorphClass() => 'viewOfferPdf',
            (new Banner)->getMorphClass() => 'viewContentFile',
            default => null,
        };

        return $ability !== null && $this->staffMay($user, $ability);
    }

    public function viewVendorFile(User $user): bool
    {
        return $this->staffMay($user, 'viewVendorFile');
    }

    public function viewProductFile(User $user): bool
    {
        return $this->staffMay($user, 'viewProductFile');
    }

    public function viewQuotationFile(User $user): bool
    {
        return $this->staffMay($user, 'viewQuotationFile');
    }

    public function viewOfferPdf(User $user): bool
    {
        return $this->staffMay($user, 'viewOfferPdf');
    }

    public function viewContentFile(User $user): bool
    {
        return $this->staffMay($user, 'viewContentFile');
    }
}
