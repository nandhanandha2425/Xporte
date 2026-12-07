<?php

use App\Domain\Security\QuotationSpamGuard;
use App\Enums\QuotationStatus;
use App\Jobs\SendQuotationReceipt;
use App\Models\EmailOtp;
use App\Models\Quotation;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Database\DatabaseContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\SentCodes;

uses(RefreshDatabase::class);

function quotationInput(?User $buyer = null): array
{
    $scope = $buyer ? 'user:'.$buyer->id : 'guest:'.app(QuotationSpamGuard::class)->hash('session', session()->getId());

    return [
        'key' => (string) Str::uuid(),
        'started' => app(QuotationSpamGuard::class)->started($scope),
        'challenge' => 'provider-returned-test-token',
        'product_name' => 'Industrial packing crates',
        'quantity' => 80,
        'destination' => '27',
        'requirements' => 'Stackable crates for warehouse deliveries.',
        'name' => 'Test Buyer',
        'email' => $buyer?->email ?? 'phase5-guest@example.test',
        'phone' => '9000000001',
    ];
}

it('creates one quotation for an authenticated verified buyer and isolates it from another account', function () {
    Bus::fake([SendQuotationReceipt::class]);
    $buyer = User::factory()->create();
    $this->actingAs($buyer)->get('/request-quote')->assertOk()->assertSee($buyer->email);
    $payload = quotationInput($buyer);

    $this->travel(3)->seconds();
    $this->postJson('/request-quote', $payload)->assertOk()->assertJsonPath('next', '/request-quote/received?dialog=1');
    $this->postJson('/request-quote', $payload)->assertOk();
    $this->postJson('/request-quote', [...$payload, 'quantity' => 90])->assertConflict();

    $quote = app(DatabaseContext::class)->asSystem(fn () => Quotation::query()->sole());
    expect($quote->status)->toBe(QuotationStatus::New)
        ->and($quote->code)->toMatch('/^QT-\d+$/')
        ->and($quote->customer_id)->toBe($buyer->id);
    $this->get('/account/quotations')->assertOk()->assertSee($quote->code);
    $this->get('/account/quotations/'.$quote->code)->assertOk()->assertSee('Industrial packing crates');
    $this->actingAs(User::factory()->create())->get('/account/quotations/'.$quote->code)->assertNotFound();
});

it('verifies a guest email, makes the quotation available only afterward and safely replays verification', function () {
    Notification::fake();
    Bus::fake([SendQuotationReceipt::class]);
    Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true])]);
    $this->get('/request-quote')->assertOk();
    $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    $payload = quotationInput();
    $this->travel(3)->seconds();

    $this->postJson('/request-quote', $payload)->assertOk()->assertJsonPath('next', '/request-quote/verify?dialog=1');
    $quote = app(DatabaseContext::class)->asSystem(fn () => Quotation::query()->sole());
    expect($quote->status)->toBe(QuotationStatus::PendingVerification)->and($quote->code)->toBeNull();
    $this->get('/request-quote/verify?dialog=1')->assertOk()->assertSee('Check your email');
    $code = SentCodes::latestFor($payload['email']);
    expect($code)->not->toBeNull();
    $badCode = $code === '000000' ? '000001' : '000000';
    $attempt = ['key' => (string) Str::uuid(), 'code' => $badCode];
    $this->postJson('/request-quote/verify', $attempt)->assertUnprocessable();
    $this->postJson('/request-quote/verify', $attempt)->assertUnprocessable();
    $attempts = app(DatabaseContext::class)->asSystem(fn () => EmailOtp::query()->sole()->attempts);
    expect($attempts)->toBe(1);

    $verification = ['key' => (string) Str::uuid(), 'code' => $code];
    $this->postJson('/request-quote/verify', $verification)->assertOk();
    $this->postJson('/request-quote/verify', $verification)->assertOk();
    $this->get('/request-quote/received?dialog=1')->assertOk()->assertSee('Quotation request received');

    $active = app(DatabaseContext::class)->asSystem(fn () => Quotation::query()->with('customer')->sole());
    expect($active->status)->toBe(QuotationStatus::New)->and($active->customer?->is_guest)->toBeTrue();
    Bus::assertDispatchedTimes(SendQuotationReceipt::class, 1);
});

it('rejects non-buyers and guest submissions that fail server-side verification', function () {
    Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => false])]);
    $this->get('/request-quote')->assertOk();
    $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    $payload = quotationInput();
    $this->travel(3)->seconds();
    $this->postJson('/request-quote', $payload)->assertUnprocessable()->assertJsonValidationErrors('challenge');

    $vendor = User::factory()->vendor(Vendor::factory()->create())->create();
    $this->actingAs($vendor)->postJson('/request-quote', $payload)->assertForbidden();
    expect(app(DatabaseContext::class)->asSystem(fn () => Quotation::query()->count()))->toBe(0);
});
