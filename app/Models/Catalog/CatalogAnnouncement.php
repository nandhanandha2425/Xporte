<?php

namespace App\Models\Catalog;

use Illuminate\Database\Eloquent\Builder;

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

    /** Live window rows only, matching the row-level security policy the catalog role had on PostgreSQL. */
    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForPublicPages(Builder $query): Builder
    {
        return $query->where('is_active', true)->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }
}
