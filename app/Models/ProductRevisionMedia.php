<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Links a revision to one of the product's media files, so files are not copied for every revision. */
class ProductRevisionMedia extends Model
{
    use BelongsToVendor;

    protected $table = 'product_revision_media';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['revision_id', 'vendor_id', 'media_id', 'collection', 'sort_order', 'is_primary', 'alt_text'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<ProductRevision, $this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(ProductRevision::class, 'revision_id');
    }

    /** @return BelongsTo<Media, $this> */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}
