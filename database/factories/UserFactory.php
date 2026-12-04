<?php

namespace Database\Factories;

use App\Auth\Roles;
use App\Enums\AccountType;
use App\Enums\UserStatus;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * A verified, active customer by default.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => null,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'account_type' => AccountType::Customer,
            'status' => UserStatus::Active,
            'is_guest' => false,
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => ['email_verified_at' => null]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => ['status' => UserStatus::Suspended, 'suspended_at' => now()]);
    }

    /** A password-less guest customer account created by a verified quotation (docs/plan.md §8.3). */
    public function guest(): static
    {
        return $this->state(fn (array $attributes) => ['is_guest' => true, 'password' => null]);
    }

    public function vendor(?Vendor $vendor = null): static
    {
        return $this->state(fn (array $attributes) => [
            'account_type' => AccountType::Vendor,
            'vendor_id' => $vendor?->getKey() ?? Vendor::factory(),
        ]);
    }

    /** A staff account with the given role and two-factor sign-in set up. */
    public function staff(?string $role = Roles::ADMIN): static
    {
        return $this->state(fn (array $attributes) => [
            'account_type' => AccountType::Staff,
            'app_authentication_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
            'app_authentication_recovery_codes' => [Hash::make('recovery-code-1')],
        ])->afterCreating(function (User $user) use ($role) {
            if ($role !== null) {
                $user->assignRole($role);
            }
        });
    }

    public function withoutTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'app_authentication_secret' => null,
            'app_authentication_recovery_codes' => null,
        ]);
    }
}
