<?php

use App\Auth\Roles;
use App\Domain\Security\QuotationSpamGuard;
use App\Enums\BlocklistKind;
use App\Filament\Admin\Resources\QuotationResource\Pages\ViewQuotation;
use App\Jobs\SendQuotationReceipt;
use App\Models\Quotation;
use App\Models\SpamBlocklistEntry;
use App\Models\User;
use App\Models\Vendor;
use App\Settings\SecuritySettings;
use App\Support\Database\DatabaseContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\SentCodes;

uses(RefreshDatabase::class);

function spamTestPayload(?User $buyer = null, array $overrides = []): array
{
    $scope = $buyer ? 'user:'.$buyer->id : 'guest:'.app(QuotationSpamGuard::class)->hash('session', session()->getId());

    return array_replace([
        'key' => (string) Str::uuid(),
        'started' => app(QuotationSpamGuard::class)->started($scope),
        'challenge' => 'provider-returned-test-token',
        'product_name' => 'Corrugated steel drums',
        'quantity' => 50,
        'destination' => '33',
        'requirements' => 'Food-grade internal coating required.',
        'name' => 'Asha Buyer',
        'email' => 'asha.buyer@example.test',
        'phone' => '+919876543210',
        'company' => 'Asha Logistics Pvt Ltd',
    ], $overrides);
}

it('blocks honeypot, sub-two-second submissions, and rate-limited senders (QT-03)', function (): void {
    Notification::fake();
    Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true])]);
    $this->get('/request-quote')->assertOk();
    $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());

    $scope = 'guest:'.app(QuotationSpamGuard::class)->hash('session', session()->getId());
    $started = app(QuotationSpamGuard::class)->started($scope);

    // Too fast (< 2 seconds since form token issued)
    $this->postJson('/request-quote', spamTestPayload(overrides: ['started' => $started]))
        ->assertUnprocessable()->assertJsonValidationErrors('quote');
    expect(Quotation::query()->count())->toBe(0);

    // Honeypot filled
    $this->travel(3)->seconds();
    $this->postJson('/request-quote', spamTestPayload(overrides: ['started' => $started, 'website' => 'https://bot-link.invalid']))
        ->assertUnprocessable()->assertJsonValidationErrors('quote');
    expect(Quotation::query()->count())->toBe(0);

    // Email rate limit enforced
    $settings = app(SecuritySettings::class);
    $settings->quote_email_limit_per_hour = 2;
    $settings->save();

    $email = 'rate-limit-buyer@example.test';
    for ($i = 1; $i <= 2; $i++) {
        $this->postJson('/request-quote', spamTestPayload(overrides: [
            'started' => $started,
            'email' => $email,
            'phone' => '+9198000000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            'product_name' => 'Item '.$i,
        ]))->assertOk();
    }

    $this->postJson('/request-quote', spamTestPayload(overrides: [
        'started' => $started,
        'email' => $email,
        'phone' => '+919800000099',
        'product_name' => 'Item 3',
    ]))->assertUnprocessable()->assertJsonValidationErrors('quote');

    expect(Quotation::query()->count())->toBe(2);
});

it('merges duplicate submissions within the 15-minute window instead of creating duplicates (QT-03)', function (): void {
    $buyer = User::factory()->create();
    test()->actingAs($buyer);
    $this->get('/request-quote')->assertOk();

    $first = spamTestPayload($buyer, [
        'product_name' => 'Precision CNC housing',
        'requirements' => 'Anodised black finish.',
    ]);
    $this->travel(3)->seconds();
    $this->postJson('/request-quote', $first)->assertOk();

    $second = spamTestPayload($buyer, [
        'started' => $first['started'],
        'product_name' => 'precision cnc housing',
        'requirements' => 'Include 10 spares for tolerance check.',
    ]);
    $this->postJson('/request-quote', $second)->assertOk();

    $quote = Quotation::query()->sole();
    expect($quote->requirements)->toContain('Anodised black finish.', 'Include 10 spares for tolerance check.');
});

it('lets admin mark a quotation as spam and blocks future submissions from that sender (QT-03)', function (): void {
    Notification::fake();
    Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true])]);
    $this->get('/request-quote')->assertOk();
    $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());

    $payload = spamTestPayload(overrides: [
        'email' => 'spammer@example.test',
        'phone' => '+919811122233',
    ]);
    $this->travel(3)->seconds();
    $this->postJson('/request-quote', $payload)->assertOk();
    $this->postJson('/request-quote/verify', [
        'key' => (string) Str::uuid(),
        'code' => SentCodes::latestFor($payload['email']),
    ])->assertOk();

    $quotation = Quotation::query()->sole();
    $admin = User::factory()->staff(Roles::ADMIN)->create();
    Filament::setCurrentPanel('admin');
    test()->actingAs($admin);
    app(DatabaseContext::class)->forUser($admin);

    Livewire::test(ViewQuotation::class, ['record' => $quotation->getRouteKey()])
        ->assertActionVisible('markAsSpam')
        ->callAction('markAsSpam', ['reason' => 'Repeated unsolicited blast'])
        ->assertHasNoActionErrors()
        ->assertNotified();

    expect($quotation->fresh()->flagged_spam)->toBeTrue()
        ->and(SpamBlocklistEntry::query()->where('kind', BlocklistKind::Email)->where('value', 'spammer@example.test')->exists())->toBeTrue();

    // Subsequent guest attempt from the same blocked address is refused.
    auth()->logout();
    $this->get('/request-quote')->assertOk();
    $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    $blockedPayload = spamTestPayload(overrides: [
        'email' => 'spammer@example.test',
        'phone' => '+919844455566',
    ]);
    $this->travel(3)->seconds();
    $this->postJson('/request-quote', $blockedPayload)->assertUnprocessable()->assertJsonValidationErrors('quote');

    // Existing vendor accounts still remain unaffected and non-buyers cannot submit.
    $vendor = User::factory()->vendor(Vendor::factory()->create())->create();
    test()->actingAs($vendor);
    $this->postJson('/request-quote', spamTestPayload($vendor))->assertForbidden();
});

it('enforces OTP resend cooldown and send limits and reuses an existing verified customer record cleanly (QT-02)', function (): void {
    Notification::fake();
    Bus::fake([SendQuotationReceipt::class]);
    Http::fake(['https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true])]);

    $existing = User::factory()->create(['email' => 'returning-buyer@example.test']);

    $this->get('/request-quote')->assertOk();
    $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    $payload = spamTestPayload(overrides: ['email' => 'returning-buyer@example.test']);
    $this->travel(3)->seconds();

    $this->postJson('/request-quote', $payload)->assertOk()->assertJsonPath('next', '/request-quote/verify?dialog=1');

    // Immediate resend triggers cooldown (429 TooSoon).
    $this->postJson('/request-quote/resend')->assertStatus(429);

    // Advance past 60s cooldown twice (initial send + 2 resends = max 3 sends per 15 minutes).
    $this->travel(65)->seconds();
    $this->postJson('/request-quote/resend')->assertOk();
    $this->travel(65)->seconds();
    $this->postJson('/request-quote/resend')->assertOk();

    // 4th send within the 15-minute window hits TooManySends (429).
    $this->travel(65)->seconds();
    $this->postJson('/request-quote/resend')->assertStatus(429);

    $this->postJson('/request-quote/verify', [
        'key' => (string) Str::uuid(),
        'code' => SentCodes::latestFor($payload['email']),
    ])->assertOk()->assertJsonPath('next', '/request-quote/received?dialog=1');

    expect(User::query()->where('email', 'returning-buyer@example.test')->count())->toBe(1)
        ->and(Quotation::query()->sole()->customer_id)->toBe($existing->id);
});
