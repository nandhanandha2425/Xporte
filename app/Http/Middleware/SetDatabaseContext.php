<?php

namespace App\Http\Middleware;

use App\Support\Database\DatabaseContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the row-level security context for the signed-in user (docs/plan.md v2.1 #7) and restores the previous
 * context once the response has been sent. Runs in the `web` group and in both Filament panels, after the session
 * has started. Signing in or out during the request updates the context through the Login and Logout listeners.
 */
class SetDatabaseContext
{
    public function __construct(private readonly DatabaseContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->context->beginRequest();
        $this->context->forUser($request->user());

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->context->endRequest();
    }
}
