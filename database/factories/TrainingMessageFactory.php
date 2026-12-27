<?php

namespace Database\Factories;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\TrainingMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrainingMessage>
 */
class TrainingMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'user_id' => User::factory(),
            'assignment_id' => Assignment::factory(),
            'channel' => TrainingMessage::CHANNEL_EMAIL,
            'kind' => TrainingMessage::KIND_ASSIGNED,
            'recipient' => fake()->safeEmail(),
            'subject' => 'Training assigned',
            'body' => 'A learning path was assigned.',
            'status' => TrainingMessage::STATUS_SENT,
            'skip_reason' => null,
        ];
    }
}
