<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\TextConsent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TextConsent>
 */
class TextConsentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'user_id' => User::factory(),
            'agreed_at' => now(),
            'stopped_at' => null,
        ];
    }

    public function stopped(): static
    {
        return $this->state(fn (array $attributes) => [
            'stopped_at' => now(),
        ]);
    }
}
