<?php

namespace App\Models;

use App\Enums\BusinessType;
use App\Enums\VendorSource;
use App\Enums\VendorStatus;
use App\Models\Concerns\BelongsToVendor;
use App\Models\Concerns\GuardsPrivilegedColumns;
use Database\Factories\VendorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/** A supplier company (docs/plan.md §4, §8.1). Contact fields (P) are hidden and never shown to customers (v2.1 #9); public profile changes wait in pending_changes for review.
 *
 * @property array<int|string, mixed> $pending_changes
 */
class Vendor extends Model implements HasMedia
{
    /** @use HasFactory<VendorFactory> */
    use BelongsToVendor, GuardsPrivilegedColumns, HasFactory, InteractsWithMedia;

    /** Private contact fields, shown only through the logged "Reveal contact" action (AC-07). */
    public const array CONTACT_FIELDS = ['owner_name', 'business_email', 'mobile', 'whatsapp', 'address_line1', 'address_line2', 'city', 'state_code', 'pincode', 'gstin'];

    /** Vendor rows are their own tenant: the owner column is the primary key. */
    protected function vendorScopeColumn(): string
    {
        return 'id';
    }

    /** @var list<string> */
    protected $fillable = ['company_name', 'business_type', 'description', 'year_established', 'youtube_video_id', 'owner_name', 'business_email', 'mobile', 'whatsapp', 'address_line1', 'address_line2', 'city', 'state_code', 'pincode', 'gstin', 'country_code', 'pending_changes'];

    /** @var list<string> */
    protected $hidden = ['owner_name', 'business_email', 'mobile', 'whatsapp', 'address_line1', 'address_line2', 'city', 'state_code', 'pincode', 'gstin', 'rejection_reason', 'pending_changes', 'suspension_reason'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'business_type' => BusinessType::class,
            'status' => VendorStatus::class,
            'source' => VendorSource::class,
            'year_established' => 'integer',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'invited_at' => 'datetime',
            'pending_changes' => 'array',
            'pending_changes_submitted_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return BelongsToMany<Category, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isApproved(): bool
    {
        return $this->status === VendorStatus::Approved;
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('logo')->singleFile();
        $this->addMediaCollection('documents');
    }
}
