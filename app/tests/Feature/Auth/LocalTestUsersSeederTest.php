<?php

use App\Auth\Roles;
use App\Enums\AccountType;
use App\Enums\UserStatus;
use App\Enums\VendorStatus;
use App\Livewire\Storefront\Auth\Login;
use App\Models\Catalog\CatalogVendor;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\LocalTestUsersSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\Concerns\RefreshDatabaseWithCatalog;

uses(RefreshDatabaseWithCatalog::class);

it('refuses to run outside the local environment', function (): void {
    expect(fn () => $this->seed(LocalTestUsersSeeder::class))
        ->toThrow(RuntimeException::class, 'local development only');
});

it('idempotently seeds local admin, vendor, and customer accounts that can sign in', function (): void {
    app()->detectEnvironment(fn () => 'local');

    try {
        $this->seed(LocalTestUsersSeeder::class);
        $this->seed(LocalTestUsersSeeder::class);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    expect(User::query()->count())->toBe(3)
        ->and(Vendor::query()->count())->toBe(1)
        ->and(CustomerProfile::query()->count())->toBe(1);

    $admin = User::query()->where('email', LocalTestUsersSeeder::ADMIN_EMAIL)->firstOrFail();
    expect($admin->account_type)->toBe(AccountType::Staff)
        ->and($admin->status)->toBe(UserStatus::Active)
        ->and($admin->hasRole(Roles::SUPER_ADMIN))->toBeTrue()
        ->and($admin->getAppAuthenticationSecret())->toBeNull()
        ->and($admin->canAccessPanel(Filament::getPanel('admin')))->toBeTrue()
        ->and(Auth::validate(['email' => LocalTestUsersSeeder::ADMIN_EMAIL, 'password' => LocalTestUsersSeeder::TEST_PASSWORD]))->toBeTrue();

    $vendorUser = User::query()->where('email', LocalTestUsersSeeder::VENDOR_EMAIL)->firstOrFail();
    expect($vendorUser->account_type)->toBe(AccountType::Vendor)
        ->and($vendorUser->status)->toBe(UserStatus::Active)
        ->and($vendorUser->vendorStatus())->toBe(VendorStatus::Approved)
        ->and($vendorUser->getAppAuthenticationSecret())->toBeNull()
        ->and($vendorUser->canAccessPanel(Filament::getPanel('vendor')))->toBeTrue()
        ->and(CatalogVendor::query()->where('slug', 'test-supplier')->exists())->toBeTrue()
        ->and(Auth::validate(['email' => LocalTestUsersSeeder::VENDOR_EMAIL, 'password' => LocalTestUsersSeeder::TEST_PASSWORD]))->toBeTrue();

    $customer = User::query()->where('email', LocalTestUsersSeeder::USER_EMAIL)->firstOrFail();
    expect($customer->account_type)->toBe(AccountType::Customer)
        ->and($customer->status)->toBe(UserStatus::Active)
        ->and($customer->is_guest)->toBeFalse()
        ->and($customer->email_verified_at)->not->toBeNull()
        ->and($customer->customerProfile()->first()?->company_name)->toBe('Test Buyer Co');

    Livewire::test(Login::class)
        ->set(['email' => LocalTestUsersSeeder::USER_EMAIL, 'password' => LocalTestUsersSeeder::TEST_PASSWORD])
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect(route('account'));

    $this->assertAuthenticatedAs($customer);
    $this->get(route('account'))->assertOk()->assertSee('Test Buyer Co');
});
