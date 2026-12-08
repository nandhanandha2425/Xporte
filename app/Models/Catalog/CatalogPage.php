<?php

namespace App\Models\Catalog;

use Illuminate\Database\Eloquent\Builder;

/**
 * A published content page. Rows that are not live are invisible to the catalog role.
 *
 * On PostgreSQL the row-level security policy on `cms_pages` restricts the catalog role to `is_published` rows. On
 * MySQL there is no such policy, so the same predicate is applied here through `forPublicPages()`; a draft page
 * therefore still answers 404 rather than leaking its body.
 */
class CatalogPage extends CatalogModel
{
    protected $table = 'cms_pages';

    public $incrementing = true;

    public const ?string CREATED_AT = 'created_at';

    /** @var list<string> */
    public const array COLUMNS = ['id', 'slug', 'title', 'body', 'seo_title', 'seo_description', 'is_published', 'published_at', 'updated_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'published_at' => 'datetime'];
    }

    /**
     * The public view of this table: published rows only, newest first.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForPublicPages(Builder $query): Builder
    {
        return $query->select(self::COLUMNS)->where('is_published', true);
    }
}
