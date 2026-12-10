<?php

namespace App\Models\Catalog;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An active category, read through the catalog role (inactive categories are invisible to it). */
class CatalogCategory extends CatalogModel
{
    protected $table = 'categories';

    public $incrementing = true;

    public const ?string CREATED_AT = 'created_at';

    /** The columns public pages read (PublicCategoryData), plus the keys that link categories. */
    public const array COLUMNS = ['id', 'parent_id', 'slug', 'name', 'description', 'icon', 'is_featured', 'seo_title', 'seo_description', 'filter_attributes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_featured' => 'boolean', 'filter_attributes' => 'array', 'sort_order' => 'integer', 'default_gst_rate' => 'decimal:2'];
    }

    /** @return BelongsTo<CatalogCategory, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<CatalogCategory, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }
}
