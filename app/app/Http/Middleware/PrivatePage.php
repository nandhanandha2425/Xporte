<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Account, sign-in, preview and tracking pages: never cached, never indexed (docs/plan.md §5 level 3).
 * `private:no-referrer` also stops the browser sending the page address onwards, for pages whose URL carries a
 * secret such as a password reset token (v2.1 #5).
 */
class PrivatePage
{
    public function handle(Request $request, Closure $next, ?string $referrer = null): Response
    {
        $response = $next($request);

        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        if ($referrer === 'no-referrer') {
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }

        return $response;
    }
}
