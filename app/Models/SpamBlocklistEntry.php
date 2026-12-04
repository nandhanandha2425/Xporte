<?php

namespace App\Models;

use App\Enums\BlocklistKind;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A blocked email, domain, hashed IP or hashed phone. */
class SpamBlocklistEntry extends Model
{
    protected $table = 'spam_blocklist';

    /** @var list<string> */
    protected $fillable = ['kind', 'value', 'reason', 'created_by', 'expires_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => BlocklistKind::class,
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
