<?php

namespace Database\Factories;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Assignment>
 */
class AssignmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'learning_path_id' => LearningPath::factory(),
            'user_id' => User::factory(),
            'assigned_by' => User::factory(),
            'due_date' => null,
            'repeat_number' => 1,
        ];
    }
}
