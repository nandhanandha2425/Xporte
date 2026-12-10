<?php

namespace App\Http\Controllers\Storefront;

use App\Support\Storefront\DisplayCurrency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

/** POST /currency: remembers the currency a visitor wants catalog prices shown in, then returns to the page. */
final class CurrencyController
{
    public function __invoke(Request $request, DisplayCurrency $currency): RedirectResponse
    {
        $data = $request->validate(['currency' => ['required', 'string', Rule::in($currency->options())]]);

        // A year-long cookie holding only a currency code; it carries nothing about the visitor.
        Cookie::queue(Cookie::make(DisplayCurrency::COOKIE, $data['currency'], 60 * 24 * 365, sameSite: 'lax'));

        return back(fallback: route('home'));
    }
}
