<?php

use App\Filament\Shared\Auth\AccountAppAuthentication;
use App\Models\User;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PragmaRX\Google2FAQRCode\Google2FA;
use Tests\Concerns\RefreshDatabaseWithCatalog;
use Tests\Support\SentCodes;

uses(RefreshDatabaseWithCatalog::class)->group('browser');

it('signs a buyer in on mobile and removes account access when they sign out', function (): void {
    $buyer = User::factory()->create(['email' => 'browser-buyer@example.test']);

    visit('/account')->resize(390, 844)
        ->assertPathIs('/login')
        ->fill('#field-email', $buyer->email)
        ->fill('#field-password', 'password')
        ->keys('#field-password', 'Enter')
        ->waitForText('Signed in as')
        ->assertSee($buyer->email)
        ->assertPathIs('/account')
        ->press('[aria-label="Your account"] button[type="submit"]')
        ->waitForText('Sign in')
        ->navigate('/account')
        ->assertPathIs('/login');
});

it('signs an approved supplier into the Supplier Centre', function (): void {
    $supplier = User::factory()->vendor()->create(['email' => 'browser-supplier@example.test']);

    visit('/vendor/login')->resize(1440, 900)
        ->assertScript('typeof window.Livewire', 'object')
        ->fill('input[type="email"]', $supplier->email)
        ->fill('input[type="password"]', 'password')
        ->press('#form button[type="submit"]')
        ->waitForText('Total products')
        ->assertPathIs('/vendor')
        ->assertNoJavaScriptErrors();
});

it('requires a second factor before granting staff access', function (bool $useRecoveryCode): void {
    $authenticator = app(AccountAppAuthentication::class);
    $recoveryCode = Str::random(10).'-'.Str::random(10);
    $staff = User::factory()->staff()->create([
        'email' => 'browser-staff@example.test',
        'app_authentication_secret' => $authenticator->generateSecret(),
        'app_authentication_recovery_codes' => [Hash::make($recoveryCode)],
    ]);

    $page = visit('/admin/login')->resize(1440, 900)
        ->fill('input[type="email"]', $staff->email)
        ->fill('input[type="password"]', 'password')
        ->press('#form button[type="submit"]')
        ->waitForText('Verify your identity')
        ->assertPathIs('/admin/login');

    expect(app(DatabaseContext::class)->asSystem(fn () => $staff->fresh()->last_login_at))->toBeNull();

    if ($useRecoveryCode) {
        $page->press('Use a recovery code instead')
            ->waitForText('Or, enter a recovery code')
            ->fill('input[type="password"][autocomplete="one-time-code"]', $recoveryCode)
            ->press('#multiFactorChallengeForm button[type="submit"]');
    } else {
        $page->fill('input[autocomplete="one-time-code"][inputmode="numeric"]', $authenticator->getCurrentCode($staff));
    }

    $page->waitForText('Dashboard')
        ->assertPathIs('/admin');

    $stored = app(DatabaseContext::class)->asSystem(fn () => $staff->fresh());
    expect($stored->last_login_at)->not->toBeNull()
        ->and($stored->getAppAuthenticationRecoveryCodes())->toHaveCount($useRecoveryCode ? 0 : 1);
})->with([
    'authenticator app' => [false],
    'single-use recovery code' => [true],
]);

it('registers a buyer and confirms their email OTP under strict CSP', function (): void {
    Notification::fake();

    $page = visit('/register')->resize(390, 844)
        ->fill('#field-name', 'Riya Patel')
        ->fill('#field-email', 'riya-browser@example.test')
        ->fill('#field-password', 'StrongFixturePass84')
        ->fill('#field-password_confirmation', 'StrongFixturePass84')
        ->check('input[type="checkbox"]')
        ->press('Create account')
        ->waitForText('Confirm your email')
        ->assertPathIs('/verify-email')
        ->assertSee('Send a new code in')
        ->assertNoJavaScriptErrors();

    $code = (string) SentCodes::latestFor('riya-browser@example.test');
    expect($code)->toHaveLength(6);

    $page->fill('#field-code', $code)
        ->press('Confirm email')
        ->waitForText('Signed in as')
        ->assertPathIs('/account')
        ->assertNoJavaScriptErrors();
});

it('lets staff enroll an authenticator app on /admin/multi-factor-authentication/set-up with a valid local avatar', function (): void {
    $staff = User::factory()->staff()->create([
        'name' => 'Asha Menon',
        'email' => 'browser-enroll@example.test',
        'app_authentication_secret' => null,
        'app_authentication_recovery_codes' => null,
    ]);

    $page = visit('/admin/login')->resize(1440, 900)
        ->fill('input[type="email"]', $staff->email)
        ->fill('input[type="password"]', 'password')
        ->press('#form button[type="submit"]')
        ->waitForText('Set up two-factor authentication')
        ->assertPathIs('/admin/multi-factor-authentication/set-up')
        ->assertNoJavaScriptErrors();

    $avatarLoaded = $page->script(<<<'JS'
        () => {
            const img = document.querySelector('img[src^="data:image/svg+xml"]');
            return Boolean(img && img.complete && img.naturalWidth > 0 && !document.querySelector('img[src*="ui-avatars.com"]'));
        }
        JS);
    expect($avatarLoaded)->toBeTrue();

    $page->press('Set up')
        ->waitForText('Scan this QR code')
        ->assertNoJavaScriptErrors();

    $secret = $page->script(<<<'JS'
        () => {
            const match = document.body.innerText.match(/\b[A-Z2-7]{16,64}\b/);
            return match ? match[0] : '';
        }
        JS);
    expect($secret)->toBeString()->not->toBeEmpty();

    $qrLoaded = $page->script(<<<'JS'
        () => {
            const qr = document.querySelector('img[alt*="QR code"], img[alt*="QR"]');
            return Boolean(qr && qr.src.startsWith('data:image/') && qr.complete && qr.naturalWidth > 0);
        }
        JS);
    expect($qrLoaded)->toBeTrue();

    $totp = (new Google2FA)->getCurrentOtp((string) $secret);

    $page->fill('input[autocomplete="one-time-code"]', $totp)
        ->fill('input[type="password"]', 'password')
        ->press('Next')
        ->waitForText('Please save the following recovery codes in a safe place.')
        ->press('Enable authenticator app')
        ->waitForText('Continue')
        ->press('Continue')
        ->waitForText('Dashboard')
        ->assertPathIs('/admin')
        ->assertNoJavaScriptErrors();

    $stored = app(DatabaseContext::class)->asSystem(fn () => $staff->fresh());
    expect($stored->getAppAuthenticationSecret())->not->toBeNull()
        ->and($stored->getAppAuthenticationRecoveryCodes())->toHaveCount(8);
});
