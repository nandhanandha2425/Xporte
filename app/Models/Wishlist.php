<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A product a customer saved. */
class Wishlist extends Model
{
    use BelongsToCustomer;

    public const ?string UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['customer_id', 'product_id'];

    /** @return BelongsTo<User, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
