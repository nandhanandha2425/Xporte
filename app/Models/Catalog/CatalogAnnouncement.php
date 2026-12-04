<?php

namespace App\Models\Catalog;

/** A live announcement for website visitors. Rows that are not live are invisible to the catalog role. */
class CatalogAnnouncement extends CatalogModel
{
    protected $table = 'announcements';

    public $incrementing = true;

    public const ?string CREATED_AT = 'created_at';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
