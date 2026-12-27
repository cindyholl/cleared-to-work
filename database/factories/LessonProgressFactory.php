<?php

namespace Database\Factories;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LessonProgress>
 */
class LessonProgressFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'assignment_id' => Assignment::factory(),
            'learning_path_id' => LearningPath::factory(),
            'lesson_id' => Lesson::factory(),
            'user_id' => User::factory(),
            'status' => LessonProgress::STATUS_COMPLETED,
            'recorded_by' => LessonProgress::RECORDED_BY_EMPLOYEE,
            'completed_at' => now(),
        ];
    }
}
