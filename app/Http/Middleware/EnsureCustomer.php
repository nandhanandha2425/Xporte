<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Customer-only areas of the website. Vendor and staff accounts are refused (AC-06); with `customer:verified`,
 * customers who have not confirmed their email are sent to the email code page first.
 */
class EnsureCustomer
{
    public function handle(Request $request, Closure $next, ?string $requirement = null): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->isCustomer() && $user->isActive(), 403, 'This area is for buyer accounts.');

        if ($requirement === 'verified' && $user->email_verified_at === null) {
            return redirect()->route('verification.notice');
        }

        return $next($request);
    }
}
