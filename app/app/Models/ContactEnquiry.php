<?php

namespace App\Models;

use App\Enums\EnquiryStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A contact form message. Staff-only. */
class ContactEnquiry extends Model
{
    protected $table = 'contact_enquiries';

    /** @var list<string> */
    protected $fillable = ['name', 'email', 'phone', 'company', 'subject', 'message', 'ip_hash'];

    /** @var list<string> */
    protected $hidden = ['ip_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => EnquiryStatus::class,
            'handled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
