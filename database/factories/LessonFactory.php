<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Lesson;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lesson>
 */
class LessonFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'title' => fake()->sentence(3),
            'type' => Lesson::TYPE_TEXT,
            'body' => fake()->paragraph(),
            'url' => null,
            'provider' => null,
        ];
    }

    public function video(): static
    {
        return $this->state(fn () => [
            'type' => Lesson::TYPE_VIDEO,
            'body' => null,
            'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'provider' => 'youtube',
        ]);
    }

    public function link(): static
    {
        return $this->state(fn () => [
            'type' => Lesson::TYPE_LINK,
            'body' => null,
            'url' => 'https://example.com/training',
            'provider' => null,
        ]);
    }

    public function scorm(): static
    {
        return $this->state(fn () => [
            'type' => Lesson::TYPE_SCORM,
            'body' => null,
            'url' => null,
            'provider' => null,
            'scorm_version' => '1.2',
            'scorm_launch_path' => 'index.html',
            'scorm_disk_path' => 'scorm/example',
            'scorm_original_name' => 'course.zip',
        ]);
    }
}
