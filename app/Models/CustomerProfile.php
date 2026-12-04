<?php

namespace App\Models;

use Database\Factories\CustomerProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer's company and billing details (docs/plan.md §4). Private to the customer and staff. */
class CustomerProfile extends Model
{
    /** @use HasFactory<CustomerProfileFactory> */
    use HasFactory;

    public const array CONTACT_FIELDS = ['company_name', 'gstin', 'address_line1', 'address_line2', 'city', 'state_code', 'pincode', 'country_code'];

    /** @var list<string> */
    protected $fillable = ['company_name', 'gstin', 'address_line1', 'address_line2', 'city', 'state_code', 'pincode', 'country_code'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
