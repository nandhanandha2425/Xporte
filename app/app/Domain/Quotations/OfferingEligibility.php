<?php

namespace App\Domain\Quotations;

use App\Domain\Products\InventoryService;
use App\Enums\OfferingType;
use App\Enums\OfferStatus;
use App\Enums\ProductStatus;
use App\Enums\QuotationStatus;
use App\Enums\RevisionState;
use App\Enums\VendorRequestStatus;
use App\Models\Product;
use App\Models\ProductOffering;
use App\Models\ProductRevision;
use App\Models\Quotation;
use App\Models\QuotationOffer;
use App\Models\QuotationOfferLine;
use App\Models\QuotationResponse;
use App\Models\QuotationVendorRequest;
use App\Models\QuotationVendorRequestItem;
use App\Models\Vendor;
use App\Support\Database\DatabaseContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** The eligibility checks from Plan v2.1 §0.2, using current product, vendor and inventory rows. */
final class OfferingEligibility
{
    public function __construct(private readonly DatabaseContext $context) {}

    /**
     * Call inside the submission transaction so the product and vendor cannot change before the request is saved.
     * Free-text sourcing requests have no catalog item and do not use this check.
     *
     * @return array{product_id: int, product_revision_id: int, category_id: ?int, product_name: string, offering_type: string, quantity: int, unit: string, warning: ?string}
     */
    public function forSubmission(string $slug, OfferingType $type, int $quantity, ?CarbonInterface $expectedBy = null): array
    {
        return $this->context->asSystem(function () use ($slug, $type, $quantity, $expectedBy): array {
            $product = Product::query()->where('slug', $slug)->sharedLock()->first();
            if ($product === null || $product->status !== ProductStatus::Published) {
                throw ValidationException::withMessages(['product' => 'This product is no longer published.']);
            }
            $this->requireApprovedVendor($product->vendor_id, 'product', 'The supplier for this product is no longer available.');
            [$revision, $offering] = $this->liveOffering($product, $type, 'offering');

            if ($quantity < $offering->moq) {
                throw ValidationException::withMessages(['quantity' => "This offering requires a minimum quantity of {$offering->moq}."]);
            }
            $this->checkAvailableQuantity($product, $type, $quantity);

            $leadTimeWarning = $expectedBy !== null && $offering->lead_time_min_days !== null
                && $expectedBy->toDateString() < today()->addDays($offering->lead_time_min_days)->toDateString();

            return [
                'product_id' => $product->id,
                'product_revision_id' => $revision->id,
                'category_id' => $revision->subcategory_id ?? $revision->category_id,
                'product_name' => $revision->name,
                'offering_type' => $type->value,
                'quantity' => $quantity,
                'unit' => $revision->unit,
                'warning' => $leadTimeWarning ? 'The requested date is earlier than the minimum lead time for this offering.' : null,
            ];
        });
    }

    public function forAssignment(int $vendorId): void
    {
        $this->context->asSystem(fn () => $this->requireApprovedVendor($vendorId, 'vendor', 'Only approved suppliers can be assigned to a quotation.'));
    }

    /** The workflow locks and authorizes this vendor request before validating the response. */
    public function forResponse(QuotationVendorRequest $request, CarbonInterface $validUntil, ?int $moq = null): void
    {
        if (! in_array($request->status, [VendorRequestStatus::Pending, VendorRequestStatus::Overdue], true)) {
            throw ValidationException::withMessages(['request' => 'This supplier request is no longer open.']);
        }
        $this->context->asSystem(fn () => $this->requireApprovedVendor($request->vendor_id, 'request', 'This supplier can no longer respond to quotations.'));

        if ($validUntil->toDateString() < today()->toDateString()) {
            throw ValidationException::withMessages(['valid_until' => 'The response validity date cannot be in the past.']);
        }
        if ($moq !== null && $moq < 1) {
            throw ValidationException::withMessages(['moq' => 'Enter a positive minimum order quantity.']);
        }
    }

    public function forResponseLine(QuotationVendorRequestItem $item, ?int $moq, ?int $responseMoq = null): void
    {
        if ($moq !== null && $moq < ($responseMoq ?? 1)) {
            throw ValidationException::withMessages(['moq' => 'The line minimum must be at least the response minimum order quantity.']);
        }
        if ($item->product_id === null) {
            return;
        }

        $this->context->asSystem(function () use ($item, $moq, $responseMoq): void {
            $product = Product::query()->whereKey($item->product_id)->where('vendor_id', $item->vendor_id)->sharedLock()->first();
            [, $offering] = $this->liveOffering($product, $item->offering_type, 'request');
            $minimum = $moq ?? $responseMoq;
            if ($minimum !== null && $minimum < $offering->moq) {
                throw ValidationException::withMessages(['moq' => "The offered minimum cannot be below the current listing minimum of {$offering->moq}."]);
            }
        });
    }

    /**
     * The workflow audits the returned reasons as part of the send transaction.
     *
     * @return list<array{line_id: int, minimum_order: int, override_reason: string}>
     */
    public function forSending(QuotationOffer $offer): array
    {
        if ($offer->valid_until === null || $offer->valid_until->toDateString() <= today()->toDateString()) {
            throw ValidationException::withMessages(['valid_until' => 'Choose an offer validity date in the future.']);
        }

        return $this->checkOfferLines($offer, sending: true);
    }

    /** The workflow holds the quotation lock while validating and accepting the current sent offer. */
    public function forAcceptance(Quotation $quotation, QuotationOffer $offer): void
    {
        if ($quotation->status !== QuotationStatus::QuoteSent || $offer->quotation_id !== $quotation->id
            || $offer->status !== OfferStatus::Sent || $offer->valid_until === null
            || $offer->valid_until->toDateString() < today()->toDateString()
            || (int) $quotation->offers()->whereNotNull('sent_at')->max('revision') !== $offer->revision) {
            throw ValidationException::withMessages(['offer' => 'Only the latest, unexpired offer can be accepted. Request a new quotation if the offer has changed or expired.']);
        }

        $this->checkOfferLines($offer, sending: false);
    }

    private function checkAvailableQuantity(Product $product, OfferingType $type, int $quantity): void
    {
        // Inventory writes lock the product before updating these rows. Sum variants in the same way as the catalog.
        $quantities = $product->inventory()->where('offering_type', $type)
            ->where('kind', InventoryService::kindForOffering($type))->pluck('quantity');
        if ($type === OfferingType::WhiteLabeling && $quantities->isEmpty()) {
            return;
        }
        if ($quantity > $quantities->sum()) {
            throw ValidationException::withMessages(['quantity' => match ($type) {
                OfferingType::ReadyToShip => 'The requested quantity exceeds available stock.',
                OfferingType::PreOrder => 'The requested quantity exceeds the remaining pre-order capacity.',
                OfferingType::WhiteLabeling => 'The requested quantity exceeds monthly production capacity.',
            }]);
        }
    }

    private function requireApprovedVendor(int $vendorId, string $field, string $message): void
    {
        $vendor = Vendor::query()->whereKey($vendorId)->sharedLock()->first(['id', 'status']);
        if ($vendor?->isApproved() !== true) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /** @return array{ProductRevision, ProductOffering} */
    private function liveOffering(?Product $product, ?OfferingType $type, string $field): array
    {
        if ($product === null || $product->status !== ProductStatus::Published || $type === null) {
            throw ValidationException::withMessages([$field => 'This product or sourcing option is no longer available.']);
        }

        $revision = $product->liveRevision()->first(['id', 'product_id', 'state', 'name', 'category_id', 'subcategory_id', 'unit']);
        $offering = $revision?->offerings()->where('offering_type', $type)
            ->first(['id', 'offering_type', 'moq', 'lead_time_min_days']);

        if ($revision?->state !== RevisionState::Approved || $offering === null
            || $product->offeringControls()->where('offering_type', $type)->where('is_paused', true)->exists()) {
            throw ValidationException::withMessages([$field => 'This sourcing option is no longer available. Choose an active offering.']);
        }

        return [$revision, $offering];
    }

    /** @return list<array{line_id: int, minimum_order: int, override_reason: string}> */
    private function checkOfferLines(QuotationOffer $offer, bool $sending): array
    {
        return $this->context->asSystem(function () use ($offer, $sending): array {
            $lines = $offer->lines()->with(['responseLine.response.request', 'responseLine.requestItem'])->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['offer' => 'The offer needs at least one priced line.']);
            }

            $products = $this->lockOfferProducts($lines);
            $vendorIds = $lines->pluck('supplier_vendor_id')->filter()->unique()->sort();
            foreach ($vendorIds as $vendorId) {
                $this->requireApprovedVendor((int) $vendorId, 'offer', 'A supplier on this offer is no longer approved. Request a replacement offer.');
            }

            $overrides = [];
            foreach ($lines as $line) {
                [$response, $item] = $this->responseSource($line, $offer);
                if ($sending && (! $response->is_current || $response->valid_until->toDateString() < $offer->valid_until?->toDateString())) {
                    throw ValidationException::withMessages(['offer' => 'Every line needs a current supplier response that is still valid.']);
                }
                $minimum = max(1, $response->moq ?? 1, $line->responseLine->moq ?? 1);
                if ($item->product_id !== null) {
                    $product = $products->get($item->product_id);
                    [, $offering] = $this->liveOffering($product, $item->offering_type, 'offer');
                    $minimum = max($minimum, $offering->moq);
                    if ($product !== null) {
                        $quantity = $lines->filter(fn (QuotationOfferLine $entry): bool => $entry->responseLine?->requestItem?->product_id === $product->id
                            && $entry->offering_type === $offering->offering_type)->sum('quantity');
                        $this->checkAvailableQuantity($product, $offering->offering_type, (int) $quantity);
                    }
                }
                if ($line->quantity < $minimum) {
                    $reason = trim((string) $line->moq_override_reason);
                    if ($reason === '') {
                        throw ValidationException::withMessages(['offer' => "Explain why this line is below the applicable minimum of {$minimum}."]);
                    }
                    $overrides[] = ['line_id' => $line->id, 'minimum_order' => $minimum, 'override_reason' => $reason];
                }
            }

            return $overrides;
        });
    }

    /**
     * Acquire product locks first, in a fixed order, as product and supplier updates also lock products first.
     *
     * @param  Collection<int, QuotationOfferLine>  $lines
     * @return Collection<int, Product>
     */
    private function lockOfferProducts(Collection $lines): Collection
    {
        $productIds = $lines->map(fn (QuotationOfferLine $line): ?int => $line->responseLine?->requestItem?->product_id)
            ->filter()->unique()->values();

        return Product::query()->whereIn('id', $productIds)->orderBy('id')->sharedLock()->get()->keyBy('id');
    }

    /** @return array{QuotationResponse, QuotationVendorRequestItem} */
    private function responseSource(QuotationOfferLine $line, QuotationOffer $offer): array
    {
        $response = $line->responseLine?->response;
        $request = $response?->request;
        $item = $line->responseLine?->requestItem;

        if ($response === null || $request === null || $item === null || $line->supplier_vendor_id === null
            || $request->quotation_id !== $offer->quotation_id || $request->id !== $item->request_id
            || $item->quotation_item_id !== $line->quotation_item_id || $item->offering_type !== $line->offering_type
            || $request->vendor_id !== $line->supplier_vendor_id) {
            throw ValidationException::withMessages(['offer' => 'Every line must use a supplier response for the same quotation item and sourcing option.']);
        }

        return [$response, $item];
    }
}
