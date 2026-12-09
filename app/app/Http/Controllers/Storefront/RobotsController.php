<?php

namespace App\Http\Controllers\Storefront;

use Illuminate\Http\Response;

/**
 * robots.txt. In production it keeps crawlers out of the panels, account pages, previews, private files and the
 * API, and points them to the sitemap. Every other environment asks crawlers to stay away entirely, so a staging or
 * development copy never ends up in search results.
 */
final class RobotsController
{
    public function __invoke(): Response
    {
        $lines = app()->isProduction()
            ? [
                'User-agent: *',
                ...array_map(fn (string $path): string => 'Disallow: '.$path, ['/admin', '/vendor', '/account', '/wishlist', '/preview/', '/files/', '/api/']),
                '',
                'Sitemap: '.route('sitemap'),
            ]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
