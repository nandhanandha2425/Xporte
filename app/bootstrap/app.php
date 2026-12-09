<?php

use App\Enums\AccountType;
use App\Http\Middleware\EnsureCustomer;
use App\Http\Middleware\PrivatePage;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetDatabaseContext;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        // Row-level security context for the signed-in user (docs/plan.md v2.1 #7). It must run after the session has
        // started and before route model binding loads any protected row.
        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [SetDatabaseContext::class, AuthenticateSession::class]);
        // The public API has no session, so it always runs as the public actor.
        $middleware->api(append: [SetDatabaseContext::class]);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetDatabaseContext::class);

        $middleware->alias([
            'customer' => EnsureCustomer::class,
            'private' => PrivatePage::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(function (Request $request): string {
            $user = $request->user();

            return match ($user instanceof User ? $user->account_type : null) {
                AccountType::Staff => '/admin',
                AccountType::Vendor => '/vendor',
                default => route('account'),
            };
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['code', 'challenge', 'started', 'tracking_token', 'token', 'verification_code']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
