<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LearningPathLesson>
 */
class LearningPathLessonFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'learning_path_id' => LearningPath::factory(),
            'lesson_id' => Lesson::factory(),
            'kind' => LearningPathLesson::KIND_LESSON,
            'title' => null,
            'position' => 1,
        ];
    }
}
