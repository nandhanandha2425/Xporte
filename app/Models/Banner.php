<?php

namespace App\Models;

/** A home page banner. */
class Banner extends Model
{
    /** @var list<string> */
    protected $fillable = ['title', 'subtitle', 'image_path', 'mobile_image_path', 'link_url', 'cta_label', 'placement', 'sort_order', 'is_active', 'starts_at', 'ends_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}
