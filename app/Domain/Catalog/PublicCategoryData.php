<?php

namespace App\Domain\Catalog;

use App\Models\Catalog\CatalogCategory;

/** A category as the public website and API show it (docs/plan.md §5 level 3). Every field is listed explicitly. */
final readonly class PublicCategoryData
{
    /** @param list<PublicCategoryData> $children */
    public function __construct(
        public string $slug,
        public string $name,
        public ?string $description,
        public ?string $icon,
        public bool $isFeatured,
        public ?string $seoTitle,
        public ?string $seoDescription,
        public array $children = [],
    ) {}

    public static function fromModel(CatalogCategory $category, bool $withChildren = false): self
    {
        return new self(
            slug: $category->slug,
            name: $category->name,
            description: $category->description,
            icon: $category->icon,
            isFeatured: (bool) $category->is_featured,
            seoTitle: $category->seo_title,
            seoDescription: $category->seo_description,
            children: $withChildren
                ? array_values($category->children->map(fn (CatalogCategory $child) => self::fromModel($child))->all())
                : [],
        );
    }

    /** @param list<PublicCategoryData> $children */
    public function withChildren(array $children): self
    {
        return new self($this->slug, $this->name, $this->description, $this->icon, $this->isFeatured, $this->seoTitle, $this->seoDescription, $children);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'icon' => $this->icon,
            'is_featured' => $this->isFeatured,
            'seo_title' => $this->seoTitle,
            'seo_description' => $this->seoDescription,
            'children' => array_map(fn (self $child) => $child->toArray(), $this->children),
        ];
    }
}
