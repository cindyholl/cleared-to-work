<?php

namespace Database\Factories;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\PathCertificate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PathCertificate>
 */
class PathCertificateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'assignment_id' => Assignment::factory(),
            'user_id' => User::factory(),
            'learning_path_id' => LearningPath::factory(),
            'signed_name' => 'Test Person',
            'signed_at' => now(),
            'terms_html' => '<p>Path terms for this test.</p>',
            'lessons' => [
                [
                    'title' => 'Site rules',
                    'recorded_by' => 'Confirmed by the employee',
                    'completed_at' => now()->toDateTimeString(),
                ],
            ],
        ];
    }
}
