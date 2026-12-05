<?php

namespace App\Domain\Products;

use App\Enums\OfferingType;
use App\Models\Category;
use App\Models\ProductRevision;

/**
 * Produces a side-by-side structured comparison between the live revision and a pending revision
 * for admin product review (docs/plan.md §8.2, §9.1).
 */
final class RevisionDiff
{
    /**
     * @return list<array{section: string, label: string, before: string, after: string, changed: bool}>
     */
    public function compare(?ProductRevision $baseline, ProductRevision $candidate, bool $showCosts): array
    {
        $candidate->loadMissing(['category', 'subcategory', 'specifications', 'variants', 'mediaLinks.media', 'offerings.priceTiers', 'offerings.customizations']);
        $baseline?->loadMissing(['category', 'subcategory', 'specifications', 'variants', 'mediaLinks.media', 'offerings.priceTiers', 'offerings.customizations']);

        $rows = [];
        $labels = [
            'name' => 'Product name',
            'category_id' => 'Category',
            'subcategory_id' => 'Subcategory',
            'short_description' => 'Short description',
            'description' => 'Description',
            'unit' => 'Unit',
            'country_of_origin' => 'Country of origin',
            'hsn_code' => 'HSN code',
            'packaging_details' => 'Packaging details',
            'certifications' => 'Certifications',
            'tags' => 'Tags',
            'youtube_video_id' => 'YouTube video ID',
        ];

        foreach ($labels as $field => $label) {
            $before = $this->formatField($baseline, $field);
            $after = $this->formatField($candidate, $field);
            $rows[] = [
                'section' => 'Details',
                'label' => $label,
                'before' => $before,
                'after' => $after,
                'changed' => $baseline !== null && $before !== $after,
            ];
        }

        $beforeSpecs = $this->formatSpecs($baseline);
        $afterSpecs = $this->formatSpecs($candidate);
        $rows[] = ['section' => 'Specifications', 'label' => 'Specifications', 'before' => $beforeSpecs, 'after' => $afterSpecs, 'changed' => $baseline !== null && $beforeSpecs !== $afterSpecs];

        $beforeVariants = $this->formatVariants($baseline);
        $afterVariants = $this->formatVariants($candidate);
        $rows[] = ['section' => 'Variants', 'label' => 'Variants', 'before' => $beforeVariants, 'after' => $afterVariants, 'changed' => $baseline !== null && $beforeVariants !== $afterVariants];

        $beforeMedia = $this->formatMedia($baseline);
        $afterMedia = $this->formatMedia($candidate);
        $rows[] = ['section' => 'Media', 'label' => 'Files & images', 'before' => $beforeMedia, 'after' => $afterMedia, 'changed' => $baseline !== null && $beforeMedia !== $afterMedia];

        $beforeOfferings = $baseline?->offerings->keyBy(fn ($o): string => $o->offering_type->value) ?? collect();
        $afterOfferings = $candidate->offerings->keyBy(fn ($o): string => $o->offering_type->value);

        foreach (OfferingType::cases() as $type) {
            $beforeText = $this->formatOffering($beforeOfferings->get($type->value), $showCosts);
            $afterText = $this->formatOffering($afterOfferings->get($type->value), $showCosts);
            if ($beforeText !== '—' || $afterText !== '—') {
                $rows[] = [
                    'section' => 'Offerings',
                    'label' => $type->getLabel(),
                    'before' => $beforeText,
                    'after' => $afterText,
                    'changed' => $baseline !== null && $beforeText !== $afterText,
                ];
            }
        }

        return $rows;
    }

    private function formatField(?ProductRevision $revision, string $field): string
    {
        if ($revision === null) {
            return '—';
        }

        if ($field === 'category_id') {
            $category = $revision->category_id !== null ? ($revision->category ?? Category::query()->find($revision->category_id)) : null;

            return $category instanceof Category ? $category->name : '—';
        }

        if ($field === 'subcategory_id') {
            $sub = $revision->subcategory_id !== null ? ($revision->subcategory ?? Category::query()->find($revision->subcategory_id)) : null;

            return $sub instanceof Category ? $sub->name : '—';
        }

        $value = $revision->getAttribute($field);
        if (is_array($value)) {
            $items = array_values(array_filter(array_map('strval', $value), fn (string $v): bool => $v !== ''));

            return $items === [] ? '—' : implode(', ', $items);
        }

        if ($field === 'description' && is_string($value)) {
            $plain = trim(strip_tags($value));

            return $plain === '' ? '—' : $plain;
        }

        $text = is_scalar($value) ? trim((string) $value) : '';

        return $text === '' ? '—' : $text;
    }

    private function formatSpecs(?ProductRevision $revision): string
    {
        if ($revision === null || $revision->specifications->isEmpty()) {
            return '—';
        }

        return $revision->specifications
            ->sortBy(['sort_order', 'id'])
            ->map(fn ($s): string => ($s->group ? "[{$s->group}] " : '')."{$s->name}: {$s->value}")
            ->implode('; ');
    }

    private function formatVariants(?ProductRevision $revision): string
    {
        if ($revision === null || $revision->variants->isEmpty()) {
            return '—';
        }

        return $revision->variants
            ->sortBy(['sort_order', 'id'])
            ->map(fn ($v): string => "{$v->attribute}: ".implode(', ', array_map('strval', (array) $v->values)))
            ->implode('; ');
    }

    private function formatMedia(?ProductRevision $revision): string
    {
        if ($revision === null || $revision->mediaLinks->isEmpty()) {
            return '—';
        }

        return $revision->mediaLinks
            ->sortBy(['collection', 'sort_order', 'id'])
            ->map(fn ($l): string => "#{$l->media_id} ({$l->collection}".($l->is_primary ? ', primary' : '').', '.($l->media?->moderation_status->getLabel() ?? 'unknown').')')
            ->implode('; ');
    }

    private function formatOffering(mixed $offering, bool $showCosts): string
    {
        if ($offering === null) {
            return '—';
        }

        $parts = ['MOQ '.$offering->moq];
        if ($showCosts) {
            $parts[] = 'Price '.($offering->vendor_price_min !== null
                ? '₹'.$offering->vendor_price_min.($offering->vendor_price_max !== null ? '–₹'.$offering->vendor_price_max : '')
                : 'On request');
        }
        if ($offering->lead_time_min_days !== null || $offering->lead_time_max_days !== null) {
            $parts[] = 'Lead '.($offering->lead_time_min_days ?? '?').'–'.($offering->lead_time_max_days ?? '?').'d';
        }
        if ($offering->sample_available) {
            $parts[] = $showCosts && $offering->sample_vendor_price !== null ? 'Sample ₹'.$offering->sample_vendor_price : 'Sample available';
        }
        if ($offering->priceTiers->isNotEmpty()) {
            $parts[] = $offering->priceTiers->count().' tier(s)';
        }
        if ($offering->customizations->isNotEmpty()) {
            $parts[] = $offering->customizations->count().' custom option(s)';
        }

        return implode(' · ', $parts);
    }
}
