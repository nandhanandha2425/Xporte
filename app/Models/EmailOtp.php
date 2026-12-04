<?php

namespace App\Models;

use App\Enums\OtpPurpose;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A one-time email code (docs/plan.md §8.3). Only a keyed hash of the code is stored. */
class EmailOtp extends Model
{
    /** @var list<string> */
    protected $fillable = ['email', 'purpose', 'subject_type', 'subject_id', 'code_hash', 'expires_at', 'attempts', 'sends', 'last_sent_at', 'ip_hash', 'consumed_at'];

    /** @var list<string> */
    protected $hidden = ['code_hash', 'ip_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'purpose' => OtpPurpose::class,
            'expires_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'consumed_at' => 'datetime',
            'attempts' => 'integer',
            'sends' => 'integer',
        ];
    }

    /** @return MorphTo<EloquentModel, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
