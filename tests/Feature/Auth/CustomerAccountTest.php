<?php

use App\Livewire\Storefront\Account\Profile;
use App\Livewire\Storefront\Auth\ForgotPassword;
use App\Livewire\Storefront\Auth\Login;
use App\Livewire\Storefront\Auth\Register;
use App\Livewire\Storefront\Auth\ResetPassword;
use App\Livewire\Storefront\Auth\VerifyEmail;
use App\Models\User;
use App\Settings\SecuritySettings;
use Illuminate\Auth\Notifications\ResetPassword as ResetNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\Support\SentCodes;

uses(RefreshDatabase::class);

it('registers, verifies and saves a buyer profile', function () {
    Notification::fake();

    Livewire::test(Register::class)
        ->set([
            'name' => 'Test Buyer',
            'email' => 'Buyer@Example.com',
            'company_name' => 'Original Business',
            'password' => 'FixturePassword84',
            'password_confirmation' => 'FixturePassword84',
            'terms' => true,
        ])->call('register')->assertHasNoErrors()->assertRedirectToRoute('verification.notice');

    $buyer = User::query()->where('email', 'buyer@example.com')->firstOrFail();
    $this->assertAuthenticatedAs($buyer);
    expect($buyer->email_verified_at)->toBeNull()
        ->and($buyer->customerProfile->company_name)->toBe('Original Business');
    $this->get(route('account'))->assertRedirect(route('verification.notice'));

    Livewire::test(VerifyEmail::class)
        ->set('code', (string) SentCodes::latestFor($buyer->email))
        ->call('verify')->assertHasNoErrors()->assertRedirectToRoute('account');

    expect($buyer->fresh()->email_verified_at)->not->toBeNull();
    $this->get(route('account'))->assertOk()->assertSee('Original Business');

    Livewire::test(Profile::class)->set([
        'name' => 'Verified Buyer',
        'company_name' => 'Updated Business',
        'state_code' => '33',
        'pincode' => '600001',
    ])->call('saveProfile')->assertHasNoErrors();

    $buyer->refresh();
    expect($buyer->name)->toBe('Verified Buyer')
        ->and($buyer->customerProfile->company_name)->toBe('Updated Business')
        ->and($buyer->customerProfile->state_code)->toBe('33');
});

it('signs in a buyer using case-insensitive email', function () {
    $buyer = User::factory()->create(['email' => 'buyer@example.com']);
    Livewire::test(Login::class)->set(['email' => 'BUYER@EXAMPLE.COM', 'password' => 'password'])
        ->call('authenticate')->assertHasNoErrors()->assertRedirect(route('account'));
    $this->assertAuthenticatedAs($buyer);
});

it('refuses buyer sign-in for vendor, staff and suspended accounts', function (string $account) {
    $user = User::factory()->{$account}()->create();
    Livewire::test(Login::class)->set(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate')->assertHasErrors(['email']);
    $this->assertGuest();
})->with(['vendor', 'staff', 'suspended']);

it('lets a guest buyer claim their account with a single-use password reset link', function () {
    Notification::fake();
    $buyer = User::factory()->guest()->create();

    Livewire::test(ForgotPassword::class)->set('email', $buyer->email)
        ->call('sendLink')->assertHasNoErrors()->assertSee('If an account exists');

    $notification = Notification::sent($buyer, ResetNotification::class)->sole();
    expect($notification->token)->toBeString()->not->toBeEmpty();

    Livewire::withQueryParams(['email' => $buyer->email])
        ->test(ResetPassword::class, ['token' => $notification->token])
        ->set(['password' => 'GuestNewPassword84', 'password_confirmation' => 'GuestNewPassword84'])
        ->call('resetPassword')->assertHasNoErrors()->assertRedirectToRoute('login');

    $buyer->refresh();
    expect($buyer->is_guest)->toBeFalse()
        ->and(Hash::check('GuestNewPassword84', $buyer->password))->toBeTrue()
        ->and(Password::broker()->tokenExists($buyer, $notification->token))->toBeFalse();
});

it('shows the configured email verification code expiry window', function () {
    $buyer = User::factory()->unverified()->create();
    $this->actingAs($buyer);

    $settings = app(SecuritySettings::class);
    $settings->otp_ttl_minutes = 7;
    Livewire::test(VerifyEmail::class)->assertSee('It expires in 7 minutes.');

    $settings->otp_ttl_minutes = 1;
    Livewire::test(VerifyEmail::class)->assertSee('It expires in 1 minute.');
});
