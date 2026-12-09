<?php

namespace App\Models;

use App\Enums\VendorRequestStatus;
use App\Models\Concerns\BelongsToVendor;
use App\Models\Concerns\ReadOnlyModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * All a vendor can read about a quotation (docs/plan.md §4): the vendor_quotation_briefs view, built from
 * vendor-safe snapshot columns only.
 *
 * On PostgreSQL the row-level security of `quotation_vendor_requests` applies through the view
 * (security_invoker). On MySQL the view has no such option, so BelongsToVendor restricts the rows instead.
 *
 * @property-read int $id
 * @property-read int $vendor_id
 * @property-read VendorRequestStatus $status
 * @property-read Carbon $respond_by
 */
class VendorQuotationBrief extends Model
{
    use BelongsToVendor, ReadOnlyModel;

    protected $table = 'vendor_quotation_briefs';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => VendorRequestStatus::class,
            'expected_by' => 'date',
            'shared_budget' => 'decimal:2',
            'respond_by' => 'datetime',
            'assigned_at' => 'datetime',
            'reminded_at' => 'datetime',
            'extended_count' => 'integer',
            'responded_at' => 'datetime',
            'responded_late' => 'boolean',
            'declined_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'items_count' => 'integer',
        ];
    }

    /** @return HasMany<QuotationVendorRequestItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuotationVendorRequestItem::class, 'request_id');
    }
}
