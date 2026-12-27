<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'subdomain' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'logo' => null,
            'colour' => null,
            'contact_email' => fake()->unique()->companyEmail(),
            'status' => 'active',
            'renewal_date' => now()->addYear()->toDateString(),
            'plan' => Company::PLAN_STANDARD,
            'billing_status' => Company::BILLING_CURRENT,
            'paid_seats' => 100,
        ];
    }

    public function unpaid(): static
    {
        return $this->state(fn (): array => [
            'billing_status' => Company::BILLING_NOT_STARTED,
            'renewal_date' => null,
            'paid_seats' => 0,
        ]);
    }

    public function founding(): static
    {
        return $this->state(fn (): array => [
            'plan' => Company::PLAN_FOUNDING,
        ]);
    }

    public function overdue(): static
    {
        return $this->state(fn (): array => [
            'billing_status' => Company::BILLING_OVERDUE,
        ]);
    }
}
