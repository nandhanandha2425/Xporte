<?php

use App\Settings\CatalogSettings;
use App\Support\Database\DatabaseContext;
use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshDatabaseWithCatalog;
use Tests\TestCase;

/*
 * Display currency (reference feature): visitors can see catalog prices in a currency an admin has set a rate for.
 * It is display only: filters stay in rupees, and the choice is a cookie holding just the currency code.
 */

uses(RefreshDatabaseWithCatalog::class);

function setDisplayRates(array $rates): void
{
    app(DatabaseContext::class)->asSystem(function () use ($rates): void {
        $settings = app(CatalogSettings::class);
        $settings->display_rates = $rates;
        $settings->save();
    });
}

/** A request as a visitor with this currency cookie makes it: every real request starts with fresh scoped services. */
function visitor(TestCase $test, ?string $currency = null): TestCase
{
    app()->forgetScopedInstances();

    return $currency === null ? $test : $test->withCookie('currency', $currency);
}

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    Storage::fake('public');
    $this->seed(DemoCatalogSeeder::class);
});

it('shows rupees only, with no currency menu, until an admin sets a rate', function () {
    visitor($this)->get('/products')->assertOk()->assertSee('₹132 – ₹185')->assertDontSee('name="currency"', false)->assertDontSee('indicative rates');
    // A visitor cannot choose a currency that has no rate.
    $this->from('/products')->post('/currency', ['currency' => 'USD'])->assertSessionHasErrors('currency')->assertCookieMissing('currency');
});

it('shows prices in the chosen currency, with a note, and keeps rupee filters in rupees', function () {
    setDisplayRates(['USD' => '84.00', 'EUR' => '91.00', 'bad' => '1', 'GBP' => '0', 'INR' => '1']);

    $page = visitor($this)->get('/products')->assertOk()->assertSee(['name="currency"', '<option value="USD"', '<option value="EUR"'], false);
    expect($page->getContent())->not->toContain('<option value="GBP"')->not->toContain('<option value="bad"')->not->toContain('<option value="INR" selected>USD');

    $response = $this->from('/products')->post('/currency', ['currency' => 'USD'])->assertRedirect('/products')->assertCookie('currency', 'USD');
    $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'currency');
    expect($cookie->getExpiresTime())->toBeGreaterThan(now()->addDays(300)->getTimestamp());

    visitor($this, 'USD')->get('/products')->assertOk()
        ->assertSee(['$1.57 – $2.20', 'Shown in USD at indicative rates. Quotations are confirmed in INR.'])
        ->assertDontSee('₹132');
    $slug = DB::table('catalog_products')->where('name', 'Heavy cotton canvas tote bag, 12 oz')->value('slug');
    visitor($this, 'USD')->get("/products/{$slug}")->assertOk()->assertSee(['Shown in USD', '$1.80 – $1.99'])->assertDontSee('₹151')
        // Search engines and the API keep rupees.
        ->assertSee('"priceCurrency":"INR"', false);
    expect(visitor($this, 'USD')->getJson('/api/v1/products')->json('data.0.price.currency'))->toBe('INR');

    // The price filter is in rupees whatever the display currency, so its chip says so.
    visitor($this, 'USD')->get('/products?min_price=100')->assertSee(['From ₹100', 'Price per unit (₹)']);

    // A cookie holding an unknown or no-longer-configured currency falls back to rupees.
    visitor($this, 'JPY')->get('/products')->assertSee('₹132 – ₹185');
    setDisplayRates([]);
    visitor($this, 'USD')->get('/products')->assertSee('₹132 – ₹185')->assertDontSee('name="currency"', false);
});
