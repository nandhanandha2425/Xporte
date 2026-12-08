<?php

namespace Database\Seeders;

use App\Auth\PermissionSync;
use App\Auth\Roles;
use App\Domain\Catalog\CatalogProjector;
use App\Enums\AccountType;
use App\Enums\BusinessType;
use App\Enums\UserStatus;
use App\Enums\VendorSource;
use App\Enums\VendorStatus;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Database\DatabaseContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Creates ready-to-use local testing accounts for Admin (/admin), Vendor (/vendor), and Buyer/User (/login).
 *
 * Refuses to run outside the `local` environment and is NOT registered in DatabaseSeeder so tests and production
 * never receive fixed-password accounts.
 */
class LocalTestUsersSeeder extends Seeder
{
    public const string ADMIN_EMAIL = 'admin@marketplace.test';

    public const string VENDOR_EMAIL = 'vendor@marketplace.test';

    public const string USER_EMAIL = 'user@marketplace.test';

    public const string TEST_PASSWORD = 'TestPass1234';

    private const string VENDOR_SLUG = 'test-supplier';

    public function run(
        DatabaseContext $context,
        PermissionSync $permissions,
        CatalogProjector $projector,
    ): void {
        if (! app()->isLocal()) {
            throw new RuntimeException('LocalTestUsersSeeder is for local development only.');
        }

        $permissions->sync();

        $vendor = $context->asSystem(fn () => DB::transaction(function (): Vendor {
            $this->upsertAdmin();
            $vendor = $this->upsertApprovedVendor();
            $this->upsertVendorUser($vendor);
            $this->upsertCustomer();

            return $vendor;
        }));

        $projector->syncVendor($vendor);

        $this->command?->info('Local test accounts ready:');
        $this->command?->table(
            ['Role', 'Sign-in URL', 'Email', 'Password'],
            [
                ['Admin (super_admin)', url('/admin/login'), self::ADMIN_EMAIL, self::TEST_PASSWORD],
                ['Vendor (approved)', url('/vendor/login'), self::VENDOR_EMAIL, self::TEST_PASSWORD],
                ['User (buyer)', url('/login'), self::USER_EMAIL, self::TEST_PASSWORD],
            ],
        );
    }

    private function upsertAdmin(): User
    {
        $user = $this->findOrNewUser(self::ADMIN_EMAIL);
        $user->fill([
            'name' => 'Test Admin',
            'email' => self::ADMIN_EMAIL,
            'password' => self::TEST_PASSWORD,
        ]);
        $user->forceFill([
            'account_type' => AccountType::Staff,
            'status' => UserStatus::Active,
            'is_guest' => false,
            'vendor_id' => null,
            'email_verified_at' => $user->email_verified_at ?? now(),
            'app_authentication_secret' => null,
            'app_authentication_recovery_codes' => null,
        ])->save();

        $user->syncRoles([Roles::SUPER_ADMIN]);

        return $user;
    }

    private function upsertApprovedVendor(): Vendor
    {
        $vendor = Vendor::query()->where('slug', self::VENDOR_SLUG)->first() ?? new Vendor;
        $vendor->fill([
            'company_name' => 'Test Supplier Pvt Ltd',
            'business_type' => BusinessType::Manufacturer,
            'description' => 'Local testing supplier account for marketplace workflows.',
            'year_established' => 2018,
            'owner_name' => 'Test Supplier Owner',
            'business_email' => self::VENDOR_EMAIL,
            'mobile' => '9000000001',
            'address_line1' => '100 Industrial Estate',
            'city' => 'Chennai',
            'state_code' => '33',
            'pincode' => '600001',
            'country_code' => 'IN',
        ]);
        $vendor->forceFill([
            'slug' => self::VENDOR_SLUG,
            'status' => VendorStatus::Approved,
            'source' => VendorSource::AdminCreated,
            'submitted_at' => $vendor->submitted_at ?? now()->subDays(2),
            'approved_at' => $vendor->approved_at ?? now()->subDay(),
            'verified_at' => $vendor->verified_at ?? now()->subDay(),
            'suspended_at' => null,
            'suspension_reason' => null,
        ])->save();

        return $vendor;
    }

    private function upsertVendorUser(Vendor $vendor): User
    {
        $user = $this->findOrNewUser(self::VENDOR_EMAIL);
        $user->fill([
            'name' => 'Test Vendor',
            'email' => self::VENDOR_EMAIL,
            'password' => self::TEST_PASSWORD,
        ]);
        $user->forceFill([
            'account_type' => AccountType::Vendor,
            'status' => UserStatus::Active,
            'is_guest' => false,
            'vendor_id' => $vendor->id,
            'email_verified_at' => $user->email_verified_at ?? now(),
            'app_authentication_secret' => null,
            'app_authentication_recovery_codes' => null,
        ])->save();

        $user->syncRoles([]);

        return $user;
    }

    private function upsertCustomer(): User
    {
        $user = $this->findOrNewUser(self::USER_EMAIL);
        $user->fill([
            'name' => 'Test User',
            'email' => self::USER_EMAIL,
            'password' => self::TEST_PASSWORD,
        ]);
        $user->forceFill([
            'account_type' => AccountType::Customer,
            'status' => UserStatus::Active,
            'is_guest' => false,
            'vendor_id' => null,
            'email_verified_at' => $user->email_verified_at ?? now(),
            'app_authentication_secret' => null,
            'app_authentication_recovery_codes' => null,
        ])->save();

        $user->syncRoles([]);

        $profile = $user->customerProfile()->first() ?? new CustomerProfile;
        $profile->fill([
            'company_name' => 'Test Buyer Co',
            'address_line1' => '42 Commerce Street',
            'city' => 'Chennai',
            'state_code' => '33',
            'pincode' => '600001',
            'country_code' => 'IN',
        ]);
        $profile->user()->associate($user);
        $profile->save();

        return $user;
    }

    private function findOrNewUser(string $email): User
    {
        return User::query()->whereRaw('lower(email) = ?', [$email])->first() ?? new User;
    }
}
