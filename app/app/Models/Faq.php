<?php

namespace App\Models;

/** A frequently asked question. */
class Faq extends Model
{
    /** @var list<string> */
    protected $fillable = ['question', 'answer', 'topic', 'sort_order', 'is_published'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
