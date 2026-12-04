<?php

namespace Database\Factories;

use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerProfile>
 */
class CustomerProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'company_name' => fake()->company(),
            'address_line1' => fake()->streetAddress(),
            'city' => fake()->city(),
            'state_code' => '27',
            'pincode' => fake()->numerify('4#####'),
            'country_code' => 'IN',
        ];
    }
}
