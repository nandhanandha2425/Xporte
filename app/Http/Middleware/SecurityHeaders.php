<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Symfony\Component\HttpFoundation\Response;

/** Restrict browser capabilities even when a route exits early (docs/plan.md §5 level 3). */
class SecurityHeaders
{
    private const string TURNSTILE = 'https://challenges.cloudflare.com';

    private const string VITE_HOT = 'http://127.0.0.1:5174';

    public function handle(Request $request, Closure $next): Response
    {
        $panel = $request->is('admin', 'admin/*', 'vendor', 'vendor/*');
        $nonce = Vite::useCspNonce();
        $previousMode = config('livewire.csp_safe', false);
        config(['livewire.csp_safe' => $this->usesCspSafeLivewire($request, $panel)]);

        try {
            $response = $next($request);
        } finally {
            config(['livewire.csp_safe' => $previousMode]);
        }

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        if (! $headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', $request->is(
                'track', 'track/*', 'request-quote', 'request-quote/*', 'reset-password/*', 'q/verify/*',
                'admin/password-reset/reset', 'vendor/password-reset/reset',
            ) ? 'no-referrer' : 'strict-origin-when-cross-origin');
        }
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->policy($response, $panel, $nonce));
        }
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function usesCspSafeLivewire(Request $request, bool $panel): bool
    {
        // The two Livewire bundles share a route. Livewire adds -csp to the storefront bundle's version query.
        if ($request->is(ltrim(EndpointResolver::scriptPath(), '/'), ltrim(EndpointResolver::scriptPath(minified: true), '/'))) {
            $version = $request->query->all()['id'] ?? '';

            return is_string($version) && str_ends_with($version, '-csp');
        }

        return ! $panel;
    }

    private function policy(Response $response, bool $panel, string $nonce): string
    {
        $directives = [
            "default-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "object-src 'none'",
        ];
        if ($response->isRedirection() || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            return implode('; ', $directives);
        }

        $scripts = ["'nonce-{$nonce}'", "'strict-dynamic'", "'self'"];
        $styles = ["'self'"];
        $fonts = ["'self'"];
        $connections = ["'self'"];
        $frames = ["'none'"];
        $images = ["'self'"];
        $media = ["'self'"];
        $workers = ["'none'"];
        $styleAttributes = ["'none'"];

        if ($panel) {
            // Filament's Alpine expressions require evaluation, and its generated layout uses inline styling.
            $scripts[] = "'unsafe-eval'";
            $styles[] = "'unsafe-inline'";
            $styleAttributes = ["'unsafe-inline'"];
            $images = [...$images, 'data:', 'blob:'];
            $media = [...$media, 'blob:'];
            $workers = ["'self'", 'blob:'];
        } else {
            $scripts[] = self::TURNSTILE;
            $styles[] = "'nonce-{$nonce}'";
            $frames = [self::TURNSTILE, 'https://www.youtube-nocookie.com'];
            // Public product cards use inlined WebP placeholders from the image pipeline.
            $images[] = 'data:';
            if (app()->isLocal() && Vite::isRunningHot()) {
                $scripts[] = self::VITE_HOT;
                $styles[] = self::VITE_HOT;
                $fonts[] = self::VITE_HOT;
                $images[] = self::VITE_HOT;
                $connections[] = 'ws://127.0.0.1:5174';
                $connections[] = self::VITE_HOT;
            }
        }

        return implode('; ', [
            ...$directives,
            'script-src '.implode(' ', $scripts),
            "script-src-attr 'none'",
            'style-src '.implode(' ', $styles),
            'style-src-attr '.implode(' ', $styleAttributes),
            'font-src '.implode(' ', $fonts),
            'connect-src '.implode(' ', $connections),
            'frame-src '.implode(' ', $frames),
            'img-src '.implode(' ', $images),
            'media-src '.implode(' ', $media),
            'worker-src '.implode(' ', $workers),
        ]);
    }
}
