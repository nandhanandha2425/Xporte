<?php

namespace App\Models;

/** A content page such as About or Terms. */
class CmsPage extends Model
{
    /** @var list<string> */
    protected $fillable = ['slug', 'title', 'body', 'seo_title', 'seo_description', 'is_published', 'published_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }
}
