<?php

namespace Database\Factories;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\Lesson;
use App\Models\LessonFeedback;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LessonFeedback>
 */
class LessonFeedbackFactory extends Factory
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
            'learning_path_id' => LearningPath::factory(),
            'lesson_id' => Lesson::factory(),
            'stars' => 4,
            'skipped' => false,
            'lesson_type' => Lesson::TYPE_TEXT,
            'rated_at' => now(),
            'anonymised_at' => null,
        ];
    }

    public function skipped(): static
    {
        return $this->state(fn (): array => [
            'stars' => null,
            'skipped' => true,
        ]);
    }
}
