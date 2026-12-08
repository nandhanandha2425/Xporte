<?php

namespace App\Domain\Pricing;

use App\Enums\MarkupScope;
use App\Enums\OfferingType;
use App\Models\MarkupRule;
use App\Support\Database\SearchDialect;
use Illuminate\Support\Carbon;

final class MarkupResolver
{
    public function resolve(
        ?OfferingType $type,
        ?int $productId = null,
        ?int $vendorId = null,
        ?int $categoryId = null,
        ?Carbon $at = null,
    ): ?MarkupRule {
        $at ??= now();

        // Sorting by scope first means a product rule always beats a vendor rule.
        return MarkupRule::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $at))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $at))
            ->where(fn ($query) => $type === null
                ? $query->whereNull('offering_type')
                : $query->whereNull('offering_type')->orWhere('offering_type', $type))
            ->where(function ($query) use ($productId, $vendorId, $categoryId): void {
                $query->where('scope', MarkupScope::Global);
                foreach (['product_id' => $productId, 'vendor_id' => $vendorId, 'category_id' => $categoryId] as $column => $id) {
                    if ($id !== null) {
                        $query->orWhere($column, $id);
                    }
                }
            })
            ->orderByRaw("CASE scope WHEN 'product' THEN 0 WHEN 'vendor' THEN 1 WHEN 'category' THEN 2 ELSE 3 END")
            ->orderByRaw('offering_type IS NULL')
            ->orderByRaw(SearchDialect::orderNullsLast('starts_at', 'desc'))
            ->orderByDesc('id')
            ->first();
    }
}
