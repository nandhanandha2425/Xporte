<?php

namespace App\Models;

/** Records a submitted idempotency key so a repeated request has no further effect (v2.1 #8).
 *
 * @property array<int|string, mixed>|null $result
 */
class IdempotencyKey extends Model
{
    /** @var list<string> */
    protected $fillable = ['scope', 'action', 'key', 'request_hash', 'status', 'result', 'expires_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'result' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}
