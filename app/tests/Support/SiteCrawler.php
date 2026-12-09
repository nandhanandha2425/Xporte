<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Crawls the customer website from a set of starting addresses, following every same-site link in pages and every
 * address in sitemaps, the way a search engine or a curious visitor would (PV-04, UX-01). The admin and supplier
 * panels, sign-out, private files and build assets are not followed.
 */
final class SiteCrawler
{
    private const array SKIP = ['/admin', '/vendor', '/logout', '/files/', '/storage/', '/build/', '/livewire', '/up'];

    /**
     * @param  list<string>  $start  paths such as "/" or "/products?q=tote"
     * @return array<string, TestResponse<Response>> every response, keyed by path
     */
    public static function crawl(TestCase $test, array $start, int $limit = 300): array
    {
        $base = rtrim((string) config('app.url'), '/');
        $queue = $start;
        $responses = [];

        while ($queue !== []) {
            $path = array_shift($queue);
            if (isset($responses[$path])) {
                continue;
            }
            if (count($responses) >= $limit) {
                throw new RuntimeException("The crawl reached {$limit} addresses. Raise the limit or check for a link loop.");
            }

            $response = $test->get($path);
            $responses[$path] = $response;

            foreach (self::links($response) as $link) {
                $target = self::internalPath($link, $base);
                if ($target !== null && ! isset($responses[$target])) {
                    $queue[] = $target;
                }
            }
        }

        return $responses;
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<string>
     */
    private static function links(TestResponse $response): array
    {
        if ($response->isRedirect()) {
            return [(string) $response->headers->get('Location')];
        }

        $content = (string) $response->getContent();
        $type = (string) $response->headers->get('Content-Type');
        if (str_contains($type, 'xml')) {
            preg_match_all('~<loc>([^<]+)</loc>~', $content, $matches);

            return $matches[1];
        }
        if (str_contains($type, 'html')) {
            preg_match_all('~\bhref="([^"]*)"~', $content, $matches);

            return array_map(fn (string $href): string => html_entity_decode($href, ENT_QUOTES | ENT_HTML5), $matches[1]);
        }

        return [];
    }

    private static function internalPath(string $url, string $base): ?string
    {
        if (str_starts_with($url, $base.'/') || $url === $base) {
            $url = substr($url, strlen($base)) ?: '/';
        }
        if (! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return null;
        }

        $url = explode('#', $url, 2)[0];
        foreach (self::SKIP as $prefix) {
            if (str_starts_with($url, $prefix)) {
                return null;
            }
        }

        return $url === '' ? '/' : $url;
    }
}
