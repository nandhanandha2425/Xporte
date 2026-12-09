<?php

namespace Database\Factories;

use App\Enums\BusinessType;
use App\Enums\VendorSource;
use App\Enums\VendorStatus;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Vendor>
 */
class VendorFactory extends Factory
{
    /** An approved vendor by default. */
    public function definition(): array
    {
        $company = fake()->unique()->company();

        return [
            'slug' => Str::slug($company).'-'.Str::lower(Str::random(5)),
            'company_name' => $company,
            'business_type' => fake()->randomElement(BusinessType::cases()),
            'description' => fake()->paragraph(),
            'year_established' => fake()->numberBetween(1980, 2024),
            'owner_name' => fake()->name(),
            'business_email' => fake()->unique()->companyEmail(),
            'mobile' => '9'.fake()->numerify('#########'),
            'whatsapp' => '9'.fake()->numerify('#########'),
            'address_line1' => fake()->streetAddress(),
            'city' => fake()->city(),
            'state_code' => '33',
            'pincode' => fake()->numerify('6#####'),
            'country_code' => 'IN',
            'status' => VendorStatus::Approved,
            'source' => VendorSource::SelfRegistered,
            'submitted_at' => now()->subDays(10),
            'approved_at' => now()->subDays(9),
        ];
    }

    public function status(VendorStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
            'approved_at' => in_array($status, [VendorStatus::Approved, VendorStatus::Suspended], true) ? now()->subDays(9) : null,
            'submitted_at' => $status === VendorStatus::Draft ? null : now()->subDays(10),
            'suspended_at' => $status === VendorStatus::Suspended ? now()->subDay() : null,
        ]);
    }

    public function verified(): static
    {
        return $this->state(fn (array $attributes) => ['verified_at' => now()->subDays(5)]);
    }
}
