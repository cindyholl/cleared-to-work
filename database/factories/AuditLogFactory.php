<?php

namespace Database\Factories;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'user_id' => User::factory(),
            'changed_by' => User::factory()->platformOwner(),
            'action' => AuditLog::ACTION_EMAIL_CORRECTED,
            'old_email' => fake()->unique()->safeEmail(),
            'new_email' => fake()->unique()->safeEmail(),
        ];
    }
}
