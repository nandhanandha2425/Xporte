<?php

namespace App\Domain\Products;

use App\Models\ProductRevision;

/**
 * Deterministic SHA-256 hash of a product revision's content, specifications, variants, media links and offerings.
 * Used to detect "No changes" when submitting an edited live product (docs/plan.md §8.2).
 */
final class ContentFingerprint
{
    public function compute(ProductRevision $revision): string
    {
        $revision->loadMissing([
            'specifications',
            'variants',
            'mediaLinks',
            'offerings.priceTiers',
            'offerings.customizations',
        ]);

        $content = [];
        foreach (ProductRevision::CONTENT_FIELDS as $field) {
            $value = $revision->getAttribute($field);
            if ($field === 'certifications' || $field === 'tags') {
                $items = array_values(array_map('strval', (array) $value));
                sort($items);
                $content[$field] = $items;
            } elseif (is_string($value)) {
                $content[$field] = trim($value);
            } else {
                $content[$field] = $value;
            }
        }

        $specs = $revision->specifications
            ->sortBy(['sort_order', 'name', 'value'])
            ->map(fn ($s): array => [
                'group' => (string) ($s->group ?? ''),
                'name' => trim((string) $s->name),
                'value' => trim((string) $s->value),
                'sort_order' => (int) $s->sort_order,
            ])
            ->values()
            ->all();

        $variants = $revision->variants
            ->sortBy(['sort_order', 'attribute'])
            ->map(function ($v): array {
                $opts = array_values(array_map('strval', (array) $v->values));

                return [
                    'attribute' => trim((string) $v->attribute),
                    'values' => $opts,
                    'sort_order' => (int) $v->sort_order,
                ];
            })
            ->values()
            ->all();

        $media = $revision->mediaLinks
            ->sortBy(['collection', 'sort_order', 'media_id'])
            ->map(fn ($link): array => [
                'media_id' => (int) $link->media_id,
                'collection' => (string) $link->collection,
                'sort_order' => (int) $link->sort_order,
                'is_primary' => (bool) $link->is_primary,
                'alt_text' => trim((string) ($link->alt_text ?? '')),
            ])
            ->values()
            ->all();

        $offerings = $revision->offerings
            ->sortBy(fn ($o): string => $o->offering_type->value)
            ->map(function ($o): array {
                $tiers = $o->priceTiers
                    ->sortBy('min_qty')
                    ->map(fn ($t): array => [
                        'min_qty' => (int) $t->min_qty,
                        'max_qty' => $t->max_qty !== null ? (int) $t->max_qty : null,
                        'vendor_unit_price' => $this->decimal($t->vendor_unit_price),
                    ])
                    ->values()
                    ->all();

                $customizations = $o->customizations
                    ->sortBy(['sort_order', 'kind', 'description'])
                    ->map(fn ($c): array => [
                        'kind' => $c->kind->value,
                        'description' => trim((string) $c->description),
                        'vendor_extra_charge' => $this->decimal($c->vendor_extra_charge),
                        'charge_basis' => $c->charge_basis->value,
                        'min_qty' => $c->min_qty !== null ? (int) $c->min_qty : null,
                        'sort_order' => (int) $c->sort_order,
                    ])
                    ->values()
                    ->all();

                return [
                    'offering_type' => $o->offering_type->value,
                    'vendor_price_min' => $this->decimal($o->vendor_price_min),
                    'vendor_price_max' => $this->decimal($o->vendor_price_max),
                    'moq' => (int) $o->moq,
                    'lead_time_min_days' => $o->lead_time_min_days !== null ? (int) $o->lead_time_min_days : null,
                    'lead_time_max_days' => $o->lead_time_max_days !== null ? (int) $o->lead_time_max_days : null,
                    'sample_available' => (bool) $o->sample_available,
                    'sample_vendor_price' => $this->decimal($o->sample_vendor_price),
                    'customization_moq' => $o->customization_moq !== null ? (int) $o->customization_moq : null,
                    'available_from' => $o->available_from?->toDateString(),
                    'estimated_delivery_date' => $o->estimated_delivery_date?->toDateString(),
                    'production_specs' => trim((string) ($o->production_specs ?? '')),
                    'package_quantity' => $o->package_quantity !== null ? (int) $o->package_quantity : null,
                    'notes' => trim((string) ($o->notes ?? '')),
                    'price_tiers' => $tiers,
                    'customizations' => $customizations,
                ];
            })
            ->values()
            ->all();

        $payload = [
            'content' => $content,
            'specifications' => $specs,
            'variants' => $variants,
            'media' => $media,
            'offerings' => $offerings,
        ];

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function decimal(mixed $value): ?string
    {
        return $value === null ? null : number_format((float) $value, 2, '.', '');
    }
}
