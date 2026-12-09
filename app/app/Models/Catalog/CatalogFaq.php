<?php

namespace App\Models\Catalog;

use Illuminate\Database\Eloquent\Builder;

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

    /** Is_published rows only, matching the row-level security policy the catalog role had on PostgreSQL. */
    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForPublicPages(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }
}
