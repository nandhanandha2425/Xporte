<?php

namespace App\Domain\Catalog;

use App\Models\Catalog\CatalogCategory;
use App\Models\Category;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Filterable product attributes such as material, fabric, fit and season.
 *
 * Suppliers describe products with free-text specifications and variants. The catalog copy stores each of them as a
 * normalised attribute ({"material": ["cotton", "linen"]}) so listings can filter on them. A category's admin-defined
 * filters say which attributes to offer and which options to show; the options are matched case-insensitively.
 */
final class FilterAttributes
{
    private const int MAX_VALUE_LENGTH = 60;

    private const int MAX_VALUES = 10;

    /** "Fabric weight" becomes "fabric_weight". Returns '' when nothing usable is left. */
    public static function key(string $label): string
    {
        return substr(Str::slug($label, '_'), 0, 40);
    }

    /**
     * "Cotton, Linen; Silk" becomes ["cotton", "linen", "silk"]: lowercase, trimmed, de-duplicated and clipped.
     *
     * @return list<string>
     */
    public static function values(string $raw): array
    {
        $values = [];
        foreach (preg_split('/[,;|]/u', $raw) ?: [] as $part) {
            $value = mb_strtolower(trim(preg_replace('/[\x00-\x1f\x7f]/u', ' ', $part) ?? ''));
            if ($value !== '' && mb_strlen($value) <= self::MAX_VALUE_LENGTH) {
                $values[$value] = $value;
            }
        }

        return array_slice(array_values($values), 0, self::MAX_VALUES);
    }

    /**
     * Every specification and variant of a product as attributes, for the catalog copy.
     *
     * @param  array<array-key, array{label: string, value: string}>  $specifications
     * @param  array<array-key, array{label: string, options: list<string>}>  $variants
     * @return array<string, list<string>>
     */
    public static function extract(array $specifications, array $variants): array
    {
        $attributes = [];
        $add = function (string $label, string $raw) use (&$attributes): void {
            $key = self::key($label);
            if ($key === '') {
                return;
            }
            $merged = array_values(array_unique([...($attributes[$key] ?? []), ...self::values($raw)]));
            if ($merged !== []) {
                $attributes[$key] = array_slice($merged, 0, self::MAX_VALUES);
            }
        };

        foreach (array_slice($specifications, 0, 60) as $spec) {
            $add($spec['label'], $spec['value']);
        }
        foreach (array_slice($variants, 0, 20) as $variant) {
            $add($variant['label'], implode(',', $variant['options']));
        }

        return $attributes;
    }

    /**
     * Filter names admins have defined on any category (Material, Fit…), to suggest as specification names.
     *
     * @return list<string>
     */
    public static function knownLabels(): array
    {
        $labels = [];
        foreach (Category::query()->whereNotNull('filter_attributes')->pluck('filter_attributes') as $definitions) {
            foreach ((array) $definitions as $definition) {
                if (is_array($definition) && is_string($definition['label'] ?? null) && trim($definition['label']) !== '') {
                    $labels[trim($definition['label'])] = true;
                }
            }
        }
        ksort($labels);

        return array_map('strval', array_keys($labels));
    }

    /**
     * The filters offered for a category: those of its top-level category, each with its key, label and options.
     *
     * @param  Collection<int, CatalogCategory>  $categories  every active category
     * @return list<array{key: string, label: string, options: list<string>}>
     */
    public static function definitions(?CatalogCategory $category, Collection $categories): array
    {
        $root = $category;
        if ($root?->parent_id !== null) {
            $root = $categories->firstWhere('id', $root->parent_id) ?? $root;
        }

        $definitions = [];
        $configured = $root instanceof CatalogCategory ? (array) $root->filter_attributes : [];
        foreach ($configured as $definition) {
            if (! is_array($definition) || ! is_string($definition['label'] ?? null)) {
                continue;
            }
            $key = self::key($definition['label']);
            $options = array_values(array_filter(array_map('strval', array_filter((array) ($definition['options'] ?? []), 'is_scalar')), fn (string $option): bool => trim($option) !== ''));
            if ($key !== '' && $options !== []) {
                $definitions[] = ['key' => $key, 'label' => trim($definition['label']), 'options' => $options];
            }
        }

        return $definitions;
    }
}
