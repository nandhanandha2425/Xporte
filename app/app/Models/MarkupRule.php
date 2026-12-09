<?php

namespace App\Models;

use App\Enums\MarkupScope;
use App\Enums\OfferingType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A markup rule: percentage plus fixed amount per unit on the vendor price (docs/plan.md §7). Staff-only. */
class MarkupRule extends Model
{
    /** @var list<string> */
    protected $fillable = ['scope', 'category_id', 'vendor_id', 'product_id', 'offering_type', 'percent', 'fixed_amount', 'starts_at', 'ends_at', 'is_active', 'notes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scope' => MarkupScope::class,
            'offering_type' => OfferingType::class,
            'percent' => 'decimal:4',
            'fixed_amount' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
