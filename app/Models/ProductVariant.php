<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A variant attribute (for example Colour) and its values, per revision. */
class ProductVariant extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['revision_id', 'vendor_id', 'attribute', 'values', 'sort_order'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'values' => 'array',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<ProductRevision, $this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(ProductRevision::class, 'revision_id');
    }
}
