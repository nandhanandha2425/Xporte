<?php

namespace App\Http\Middleware;

use App\Enums\VendorStatus;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireApprovedVendor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->isVendor() && $user->vendorStatus() !== VendorStatus::Approved
            && ! $request->routeIs('filament.vendor.pages.dashboard', 'filament.vendor.auth.logout')) {
            return redirect()->route('filament.vendor.pages.dashboard');
        }

        return $next($request);
    }
}
