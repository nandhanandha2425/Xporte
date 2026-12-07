<?php

namespace App\Domain\Products;

use App\Enums\ProductStatus;
use App\Enums\UserStatus;
use App\Enums\VendorStatus;
use App\Models\Product;
use App\Models\ProductInventory;
use App\Notifications\LowInventory;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

final class LowInventoryAlerts
{
    public function __construct(private readonly DatabaseContext $context) {}

    public function notify(): void
    {
        $day = now((string) config('marketplace.display_timezone'))->toDateString();

        $this->context->asSystem(function () use ($day): void {
            $due = ProductInventory::query()
                ->where(fn ($query) => $query->whereNull('low_notice_on')->orWhere('low_notice_on', '<', $day))
                ->where(fn ($query) => $query->where('quantity', 0)->orWhereColumn('quantity', '<=', 'low_stock_threshold'))
                ->whereHas('product', fn ($query) => $query->where('status', ProductStatus::Published));

            $due->eachById(function (ProductInventory $candidate) use ($day, $due): void {
                DB::transaction(function () use ($candidate, $day, $due): void {
                    $product = Product::query()->sharedLock()->find($candidate->product_id);
                    $live = $product?->liveRevision;
                    $vendor = $product?->vendor;
                    if ($product === null || $live === null || $vendor?->status !== VendorStatus::Approved
                        || ! $live->offerings()->where('offering_type', $candidate->offering_type)->exists()
                        || $product->offeringControls()->where('offering_type', $candidate->offering_type)->where('is_paused', true)->exists()) {
                        return;
                    }

                    $inventory = (clone $due)->lockForUpdate()->find($candidate->id);
                    if ($inventory === null) {
                        return;
                    }
                    $recipients = $vendor->users()->where('status', UserStatus::Active)->get();
                    if ($recipients->isEmpty()) {
                        return;
                    }

                    $inventory->forceFill(['low_notice_on' => $day])->save();
                    Notification::send($recipients, new LowInventory($live->name, $inventory->kind, $inventory->quantity));
                });
            });
        });
    }
}
