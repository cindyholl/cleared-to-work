<?php

namespace Database\Factories;

use App\Models\Certificate;
use App\Models\Company;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Certificate>
 */
class CertificateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'user_id' => User::factory(),
            'lesson_id' => Lesson::factory(),
            'assignment_id' => null,
            'original_name' => 'certificate.pdf',
            'disk_path' => 'certificates/example.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1200,
            'expires_on' => null,
        ];
    }
}
