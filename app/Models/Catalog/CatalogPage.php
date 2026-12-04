<?php

namespace App\Models\Catalog;

/** A published content page. Rows that are not live are invisible to the catalog role. */
class CatalogPage extends CatalogModel
{
    protected $table = 'cms_pages';

    public $incrementing = true;

    public const ?string CREATED_AT = 'created_at';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'published_at' => 'datetime'];
    }
}
