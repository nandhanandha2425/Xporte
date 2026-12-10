<?php

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/** A two-level product category with default GST rate and HSN code (docs/plan.md §4, §7). */
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    protected $table = 'categories';

    /** @var list<string> */
    protected $fillable = ['parent_id', 'name', 'slug', 'description', 'icon', 'image_path', 'sort_order', 'is_active', 'is_featured', 'default_gst_rate', 'default_hsn_code', 'seo_title', 'seo_description', 'filter_attributes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'default_gst_rate' => 'decimal:2',
            'sort_order' => 'integer',
            'filter_attributes' => 'array',
        ];
    }

    /**
     * A category may not be its own parent.
     *
     * PostgreSQL enforces this with the `categories_not_own_parent` CHECK constraint. MySQL cannot: a CHECK may not
     * reference an auto-increment column, and CREATE TRIGGER needs a privilege shared hosting does not grant. The
     * rule is repeated here so both deployments behave the same (see the migration docblock).
     */
    protected static function booted(): void
    {
        static::saving(function (Category $category): void {
            if ($category->parent_id !== null && (int) $category->parent_id === (int) $category->getKey()) {
                throw ValidationException::withMessages([
                    'parent_id' => 'A category cannot be its own parent.',
                ]);
            }
        });
    }

    /** @return BelongsTo<Category, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /** @return HasMany<Category, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    /** @return BelongsToMany<Vendor, $this> */
    public function vendors(): BelongsToMany
    {
        return $this->belongsToMany(Vendor::class);
    }
}
