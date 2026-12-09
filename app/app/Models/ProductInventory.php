<?php

namespace App\Models;

use App\Enums\InventoryKind;
use App\Enums\OfferingType;
use App\Models\Concerns\BelongsToVendor;
use Database\Factories\ProductInventoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Live stock or capacity for one offering type (docs/plan.md §4), changed instantly without review. The warehouse label (P) is never public. */
class ProductInventory extends Model
{
    use BelongsToVendor;

    /** @use HasFactory<ProductInventoryFactory> */
    use HasFactory;

    protected $table = 'product_inventory';

    /** @var list<string> */
    protected $fillable = ['product_id', 'vendor_id', 'offering_type', 'kind', 'variant_label', 'warehouse_label', 'quantity', 'low_stock_threshold', 'available_from'];

    /** @var list<string> */
    protected $hidden = ['warehouse_label'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'offering_type' => OfferingType::class,
            'kind' => InventoryKind::class,
            'quantity' => 'integer',
            'low_stock_threshold' => 'integer',
            'available_from' => 'date',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
