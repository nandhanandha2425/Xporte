{{--
    Search and sharing tags for a public page (docs/plan.md §9.3, UX-01): description, canonical link, robots rule, Open
    Graph and Twitter tags, and JSON-LD. Breadcrumbs are a list of [name, url] pairs; the last one is the page itself.
    JSON is encoded with every HTML-significant character escaped, so no value can close the script element.
--}}
@props([
    'title',
    'description',
    'canonical' => null,
    'image' => null,
    'type' => 'website',
    'indexable' => true,
    'breadcrumbs' => [],
    'structuredData' => [],
])
@php
    $siteName = app(\App\Settings\GeneralSettings::class)->site_name ?: config('app.name');
    $image ??= asset('images/storefront/sourcing-warehouse.webp');
    $graphs = array_values($structuredData);
    if ($breadcrumbs !== []) {
        $position = 0;
        $graphs[] = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(function (array $crumb) use (&$position, $canonical): array {
                return array_filter([
                    '@type' => 'ListItem',
                    'position' => ++$position,
                    'name' => $crumb[0],
                    'item' => $crumb[1] ?? $canonical,
                ], fn ($value) => $value !== null);
            }, array_values($breadcrumbs)),
        ];
    }
@endphp
<meta name="description" content="{{ $description }}">
@if ($canonical)
    <link rel="canonical" href="{{ $canonical }}">
@endif
@unless ($indexable)
    <meta name="robots" content="noindex, follow">
@endunless
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:type" content="{{ $type }}">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
@if ($canonical)
    <meta property="og:url" content="{{ $canonical }}">
@endif
<meta property="og:image" content="{{ $image }}">
<meta name="twitter:card" content="summary_large_image">
@foreach ($graphs as $graph)
    <script type="application/ld+json">{!! json_encode($graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
@endforeach
