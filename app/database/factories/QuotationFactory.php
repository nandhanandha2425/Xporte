<?php

namespace Database\Factories;

use App\Enums\QuotationSource;
use App\Enums\QuotationStatus;
use App\Models\Quotation;
use App\Models\User;
use App\Support\Database\SequenceGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quotation>
 */
class QuotationFactory extends Factory
{
    /** A verified quotation from a registered customer, status `new`. */
    public function definition(): array
    {
        return [
            'customer_id' => User::factory(),
            'code' => fn () => 'QT-'.app(SequenceGenerator::class)->next('quotation_code_seq'),
            'status' => QuotationStatus::New,
            'source' => QuotationSource::Customer,
            'contact_name' => fake()->name(),
            'contact_company' => fake()->company(),
            'contact_email' => fake()->unique()->safeEmail(),
            'contact_phone' => '9'.fake()->numerify('#########'),
            'delivery_city' => 'Chennai',
            'delivery_state_code' => '33',
            'delivery_pincode' => '600001',
            'delivery_country_code' => 'IN',
            'requirements' => fake()->sentence(),
            'target_budget' => '50000.00',
            'verified_at' => now(),
        ];
    }

    public function pendingVerification(): static
    {
        return $this->state(fn (array $attributes) => [
            'customer_id' => null,
            'code' => null,
            'status' => QuotationStatus::PendingVerification,
            'source' => QuotationSource::Guest,
            'verified_at' => null,
        ]);
    }
}
