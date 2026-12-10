<?php

namespace App\Domain\Catalog;

use App\Enums\OfferingType;

/**
 * Product filters for the listing pages and the API (docs/plan.md §9.3–9.4), parsed from raw query values. Every value
 * is checked and clipped here, so the website and the API apply the same rules: control characters are removed, text
 * is shortened, malformed numbers are ignored and unknown sorts fall back to "recommended".
 */
final readonly class ProductFilters
{
    /** @var list<string> */
    public const array SORTS = ['recommended', 'newest', 'moq', 'price_asc', 'price_desc'];

    public const int MAX_ATTRIBUTES = 8;

    public const int MAX_ATTRIBUTE_VALUES = 10;

    public function __construct(
        public string $search = '',
        public string $category = '',
        public string $supplier = '',
        public ?OfferingType $offering = null,
        public string $origin = '',
        public bool $verified = false,
        public int $maxMoq = 0,
        public string $minPrice = '',
        public string $maxPrice = '',
        public string $sort = 'recommended',
        public string $certification = '',
        /** @var array<string, list<string>> attribute key => lowercase values (any one may match); see FilterAttributes */
        public array $attributes = [],
    ) {}

    /**
     * @param  array<array-key, mixed>  $query  raw query parameters
     * @param  bool  $withPrices  whether indicative prices are public; price filters and sorts need them
     */
    public static function fromQuery(array $query, bool $withPrices): self
    {
        $text = static function (string $key, int $limit) use ($query): string {
            $value = $query[$key] ?? null;
            if (! is_string($value)) {
                return '';
            }

            return trim(preg_replace('/[\x00-\x1f\x7f]/u', ' ', mb_scrub(mb_substr($value, 0, $limit))) ?? '');
        };
        $price = static function (string $key) use ($query, $withPrices): string {
            $value = $query[$key] ?? null;

            return $withPrices && is_string($value) && preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $value) === 1 ? $value : '';
        };

        $maxMoq = $query['max_moq'] ?? null;
        $origin = strtoupper($text('origin', 2));
        $sort = $text('sort', 20);
        $priceSort = in_array($sort, ['price_asc', 'price_desc'], true);

        $attributes = [];
        foreach ($query as $name => $raw) {
            if (! is_string($name) || preg_match('/^a_([a-z0-9_]{1,40})$/D', $name, $match) !== 1 || count($attributes) >= self::MAX_ATTRIBUTES) {
                continue;
            }
            $values = FilterAttributes::values(is_array($raw) ? implode(',', array_filter($raw, 'is_string')) : (is_string($raw) ? $raw : ''));
            if ($values !== []) {
                $attributes[$match[1]] = array_slice($values, 0, self::MAX_ATTRIBUTE_VALUES);
            }
        }

        return new self(
            search: $text('q', 120),
            category: $text('category', 140),
            supplier: $text('supplier', 140),
            offering: OfferingType::tryFrom($text('offering', 20)),
            origin: preg_match('/^[A-Z]{2}$/D', $origin) === 1 ? $origin : '',
            verified: ($query['verified'] ?? null) === '1',
            maxMoq: is_string($maxMoq) && preg_match('/^\d{1,10}$/D', $maxMoq) === 1 ? min((int) $maxMoq, 2147483647) : 0,
            minPrice: $price('min_price'),
            maxPrice: $price('max_price'),
            sort: in_array($sort, self::SORTS, true) && ($withPrices || ! $priceSort) ? $sort : 'recommended',
            certification: $text('cert', 60),
            attributes: $attributes,
        );
    }

    /** A copy with a fixed category, supplier or sourcing type, as on category, supplier and sourcing-type pages. */
    public function with(?string $category = null, ?string $supplier = null, ?OfferingType $offering = null): self
    {
        return new self(
            search: $this->search,
            category: $category ?? $this->category,
            supplier: $supplier ?? $this->supplier,
            offering: $offering ?? $this->offering,
            origin: $this->origin,
            verified: $this->verified,
            maxMoq: $this->maxMoq,
            minPrice: $this->minPrice,
            maxPrice: $this->maxPrice,
            sort: $this->sort,
            certification: $this->certification,
            attributes: $this->attributes,
        );
    }

    public function invalidPriceRange(): bool
    {
        return $this->minPrice !== '' && $this->maxPrice !== '' && (float) $this->minPrice > (float) $this->maxPrice;
    }

    /** Whether a filter applies to individual offerings: sourcing type, order quantity or price. */
    public function filtersOfferings(): bool
    {
        return $this->offering !== null || $this->maxMoq > 0 || $this->minPrice !== '' || $this->maxPrice !== '';
    }

    /** @return array<string, string> the filters as query parameters, leaving out empty values and defaults */
    public function toQuery(): array
    {
        $attributes = [];
        foreach ($this->attributes as $key => $values) {
            $attributes['a_'.$key] = implode(',', $values);
        }

        return array_filter([
            'q' => $this->search,
            'category' => $this->category,
            'supplier' => $this->supplier,
            'offering' => $this->offering->value ?? '',
            'origin' => $this->origin,
            'verified' => $this->verified ? '1' : '',
            'max_moq' => $this->maxMoq > 0 ? (string) $this->maxMoq : '',
            'min_price' => $this->minPrice,
            'max_price' => $this->maxPrice,
            'cert' => $this->certification,
            ...$attributes,
            'sort' => $this->sort === 'recommended' ? '' : $this->sort,
        ], fn (string $value): bool => $value !== '');
    }
}
