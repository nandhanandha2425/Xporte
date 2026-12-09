<?php

namespace App\Models;

use App\Enums\ModerationStatus;
use App\Enums\RevisionState;
use App\Models\Concerns\BelongsToVendor;
use App\Models\Concerns\HasJsonDefaults;
use Database\Factories\ProductRevisionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One version of a product's content (docs/plan.md §8.2). The live revision stays published while a working revision is edited and reviewed.
 *
 * @property array<int|string, mixed> $certifications
 * @property array<int|string, mixed> $tags
 */
class ProductRevision extends Model
{
    /** @var array<string, mixed> JSON columns MySQL cannot default in the schema. */
    protected array $jsonDefaults = ['certifications' => [], 'tags' => []];

    /** @use HasFactory<ProductRevisionFactory> */
    use BelongsToVendor, HasFactory, HasJsonDefaults;

    /** The vendor-editable content columns, copied when a working revision is created or a product duplicated. */
    public const array CONTENT_FIELDS = ['name', 'category_id', 'subcategory_id', 'short_description', 'description', 'unit', 'country_of_origin', 'hsn_code', 'packaging_details', 'certifications', 'tags', 'youtube_video_id'];

    /** @var list<string> */
    protected $fillable = ['product_id', 'vendor_id', 'number', 'based_on_revision_id', 'name', 'category_id', 'subcategory_id', 'short_description', 'description', 'unit', 'country_of_origin', 'hsn_code', 'packaging_details', 'certifications', 'tags', 'youtube_video_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'state' => RevisionState::class,
            'moderation_status' => ModerationStatus::class,
            'number' => 'integer',
            'certifications' => 'array',
            'tags' => 'array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
            'superseded_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'subcategory_id');
    }

    /** @return BelongsTo<ProductRevision, $this> */
    public function basedOn(): BelongsTo
    {
        return $this->belongsTo(ProductRevision::class, 'based_on_revision_id');
    }

    /** @return HasMany<ProductRevisionMedia, $this> */
    public function mediaLinks(): HasMany
    {
        return $this->hasMany(ProductRevisionMedia::class, 'revision_id');
    }

    /** @return HasMany<ProductSpecification, $this> */
    public function specifications(): HasMany
    {
        return $this->hasMany(ProductSpecification::class, 'revision_id');
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class, 'revision_id');
    }

    /** @return HasMany<ProductOffering, $this> */
    public function offerings(): HasMany
    {
        return $this->hasMany(ProductOffering::class, 'revision_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
