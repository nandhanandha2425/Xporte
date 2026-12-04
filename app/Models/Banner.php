<?php

namespace App\Models;

use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/** A home page banner. */
class Banner extends Model implements HasMedia
{
    use InteractsWithMedia;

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

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('desktop');
        $this->addMediaCollection('mobile');
    }
}
