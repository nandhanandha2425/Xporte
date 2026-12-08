<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Enums\RevisionState;
use App\Models\Concerns\BelongsToVendor;
use App\Models\Concerns\GuardsPrivilegedColumns;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/** A product's identity, fixed across edits: slug, vendor and status (docs/plan.md §4, §8.2). Content lives in revisions; status, publishing and featuring change only through staff or system services. */
class Product extends Model implements HasMedia
{
    /** @use HasFactory<ProductFactory> */
    use BelongsToVendor, GuardsPrivilegedColumns, HasFactory, InteractsWithMedia, SoftDeletes;

    /** @var list<string> */
    protected $fillable = ['vendor_id', 'slug', 'working_revision_id', 'duplicated_from_id'];

    /**
     * Publishing, featuring and approval are staff decisions (see the `products` guard trigger in
     * 2026_12_04_121400_enable_row_level_security.php). Vendors create products as drafts.
     *
     * @var list<string>
     */
    protected array $guardedColumns = [
        'status', 'live_revision_id', 'is_featured', 'featured_at', 'first_published_at', 'published_at',
        'deactivated_at', 'deactivation_reason', 'views_count',
    ];

    /** @var array<string, mixed> */
    protected array $guardedOnInsert = [
        'status' => 'draft',
        'live_revision_id' => null,
        'is_featured' => false,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ProductStatus::class,
            'is_featured' => 'boolean',
            'featured_at' => 'datetime',
            'views_count' => 'integer',
            'first_published_at' => 'datetime',
            'published_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return HasMany<ProductRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(ProductRevision::class);
    }

    /** @return BelongsTo<ProductRevision, $this> */
    public function liveRevision(): BelongsTo
    {
        return $this->belongsTo(ProductRevision::class, 'live_revision_id');
    }

    /** @return BelongsTo<ProductRevision, $this> */
    public function workingRevision(): BelongsTo
    {
        return $this->belongsTo(ProductRevision::class, 'working_revision_id');
    }

    /** @return HasMany<ProductInventory, $this> */
    public function inventory(): HasMany
    {
        return $this->hasMany(ProductInventory::class);
    }

    /** @return HasMany<ProductOfferingControl, $this> */
    public function offeringControls(): HasMany
    {
        return $this->hasMany(ProductOfferingControl::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function duplicatedFrom(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'duplicated_from_id');
    }

    public function displayStatus(): string
    {
        return match ($this->status) {
            ProductStatus::Published => 'Published',
            ProductStatus::Inactive => 'Inactive',
            ProductStatus::Archived => 'Archived',
            default => $this->live_revision_id !== null
                ? 'Approved'
                : match ($this->workingRevision?->state) {
                    RevisionState::PendingApproval => 'Pending approval',
                    RevisionState::Rejected => 'Rejected',
                    default => 'Draft',
                },
        };
    }

    public function updateBadge(): ?string
    {
        if ($this->live_revision_id === null) {
            return null;
        }

        return match ($this->workingRevision?->state) {
            RevisionState::PendingApproval => 'Update pending',
            RevisionState::Rejected => 'Update rejected',
            RevisionState::Draft => 'Update draft',
            default => null,
        };
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('images');
        $this->addMediaCollection('documents');
    }
}
