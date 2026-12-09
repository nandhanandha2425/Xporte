<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Catalog\CatalogFaq;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Frequently asked questions (/faqs), grouped by the topic admins give them, in their display order. */
final class FaqController
{
    /** FAQs with this topic also appear on the Become a supplier page. */
    public const string SUPPLIER_TOPIC = 'suppliers';

    public function __invoke(): View
    {
        $byTopic = [];
        foreach (self::query()->get() as $faq) {
            $topic = Str::ucfirst(trim((string) $faq->topic)) ?: 'General';
            $byTopic[$topic][] = ['question' => $faq->question, 'answer' => $faq->answer];
        }

        $groups = [];
        foreach ($byTopic as $topic => $faqs) {
            // The position keeps anchors unique when two topics differ only in punctuation.
            $groups[] = ['topic' => (string) $topic, 'anchor' => 'faq-'.(Str::slug((string) $topic) ?: 'topic').'-'.(count($groups) + 1), 'faqs' => $faqs];
        }

        return view('storefront.faqs', ['groups' => $groups]);
    }

    /**
     * Published FAQs, optionally for one topic (matched without regard to case).
     *
     * @return Builder<CatalogFaq>
     */
    public static function query(?string $topic = null): Builder
    {
        return CatalogFaq::query()
            ->forPublicPages()
            ->select(['id', 'question', 'answer', 'topic', 'sort_order'])
            ->when($topic !== null, fn (Builder $query) => $query->whereRaw('lower(topic) = ?', [Str::lower((string) $topic)]))
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
