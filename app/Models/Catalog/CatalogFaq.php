<?php

namespace App\Models\Catalog;

/** A published FAQ. Rows that are not live are invisible to the catalog role. */
class CatalogFaq extends CatalogModel
{
    protected $table = 'faqs';

    public $incrementing = true;

    public const ?string CREATED_AT = 'created_at';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'sort_order' => 'integer'];
    }
}
