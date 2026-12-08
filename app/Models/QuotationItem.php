<?php

namespace App\Models;

use App\Enums\OfferingType;
use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A product line the customer asked about. */
class QuotationItem extends Model
{
    use BelongsToCustomer;

    /** @var list<string> */
    protected $fillable = ['quotation_id', 'customer_id', 'product_id', 'product_revision_id', 'category_id', 'product_name', 'offering_type', 'variant_notes', 'quantity', 'unit', 'notes', 'sort_order'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'offering_type' => OfferingType::class,
            'quantity' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductRevision, $this> */
    public function productRevision(): BelongsTo
    {
        return $this->belongsTo(ProductRevision::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
