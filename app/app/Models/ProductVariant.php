<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use App\Models\Concerns\HasJsonDefaults;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A variant attribute (for example Colour) and its values, per revision.
 *
 * @property array<int|string, mixed> $values
 */
class ProductVariant extends Model
{
    /** @var array<string, mixed> JSON columns MySQL cannot default in the schema. */
    protected array $jsonDefaults = ['values' => []];

    use BelongsToVendor, HasJsonDefaults;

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
