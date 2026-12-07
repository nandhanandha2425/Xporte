<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    private const string TURNSTILE = 'https://challenges.cloudflare.com';

    public function handle(Request $request, Closure $next, string $context = 'page'): Response
    {
        $panel = $request->routeIs('filament.admin.*', 'filament.vendor.*');
        $previousCspMode = config('livewire.csp_safe');
        if ($context === 'livewire-script') {
            // Livewire appends -csp to the version query string when rendering its CSP-safe bundle.
            $version = $request->query('id');
            config(['livewire.csp_safe' => is_string($version) && str_ends_with($version, '-csp')]);
        } else {
            config(['livewire.csp_safe' => ! $panel]);
        }

        $nonce = $context === 'page' ? Vite::useCspNonce() : null;

        try {
            $response = $next($request);
        } finally {
            config(['livewire.csp_safe' => $previousCspMode]);
        }

        if ($nonce === null) {
            return $response;
        }

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        // A page may choose a stricter policy (password reset, tracking: no-referrer). Browsers apply the last
        // Referrer-Policy value they receive, so the default is only added when the page has not set one.
        if (! $headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->contentSecurityPolicy($request, $nonce, $panel));
        }
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function contentSecurityPolicy(Request $request, string $nonce, bool $panel): string
    {
        $directives = [
            'default-src' => "'self'",
            'base-uri' => "'self'",
            'form-action' => "'self'",
            'frame-ancestors' => "'none'",
            'object-src' => "'none'",
            'script-src-attr' => "'none'",
            'connect-src' => "'self'",
            'font-src' => "'self'",
        ];

        if ($panel) {
            // Filament 5 nonces its script tags, but Alpine expressions and Livewire @script effects require eval.
            // Panel templates also use unnonced styles and attributes. Upload previews use data URLs and blob workers.
            $directives['script-src'] = "'self' 'nonce-{$nonce}' 'unsafe-eval'";
            $directives['style-src'] = "'self' 'unsafe-inline'";
            $directives['img-src'] = "'self' data: blob:";
            $directives['worker-src'] = "'self' blob:";
            $directives['frame-src'] = "'none'";
        } else {
            $directives['script-src'] = "'self' 'nonce-{$nonce}'";
            $directives['style-src'] = "'self' 'nonce-{$nonce}'";
            $directives['style-src-attr'] = "'none'";
            $directives['img-src'] = "'self'";
            $directives['worker-src'] = "'none'";
            // Storefront navigation retains the initial document's policy when a product or supplier loads.
            $directives['frame-src'] = 'https://www.youtube-nocookie.com';

            // Guests can open the quotation dialog from the shared storefront layout.
            if ($request->user() === null && (filled(config('marketplace.turnstile.site_key')) || app()->environment('local', 'testing'))) {
                $directives['script-src'] .= ' '.self::TURNSTILE;
                $directives['frame-src'] .= ' '.self::TURNSTILE;
            }

            if (app()->environment('local') && Vite::isRunningHot()) {
                foreach (['script-src', 'style-src', 'img-src', 'font-src', 'connect-src'] as $directive) {
                    $directives[$directive] .= ' http://127.0.0.1:5174';
                }
                $directives['connect-src'] .= ' ws://127.0.0.1:5174';
            }
        }

        $policy = [];
        foreach ($directives as $directive => $sources) {
            $policy[] = $directive.' '.$sources;
        }

        return implode('; ', $policy);
    }
}
