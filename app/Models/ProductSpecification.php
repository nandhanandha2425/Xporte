<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A specification row of one revision. */
class ProductSpecification extends Model
{
    use BelongsToVendor;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['revision_id', 'vendor_id', 'group', 'name', 'value', 'sort_order'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<ProductRevision, $this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(ProductRevision::class, 'revision_id');
    }
}
