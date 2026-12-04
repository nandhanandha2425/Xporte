<?php

namespace App\Models\Catalog;

/** A live home page banner. Rows that are not live are invisible to the catalog role. */
class CatalogBanner extends CatalogModel
{
    protected $table = 'banners';

    public $incrementing = true;

    public const ?string CREATED_AT = 'created_at';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
