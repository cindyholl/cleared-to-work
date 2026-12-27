<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Lesson;
use App\Models\LessonFeedback;
use App\Models\LessonProgress;

class LessonFeedbackRecorder
{
    public static function record(Assignment $assignment, Lesson $lesson, ?int $stars, bool $skipped): LessonFeedback
    {
        $existing = LessonFeedback::query()
            ->where('assignment_id', $assignment->id)
            ->where('lesson_id', $lesson->id)
            ->first();

        if ($existing instanceof LessonFeedback) {
            if ($skipped || $stars === null) {
                return $existing;
            }

            $existing->forceFill([
                'stars' => $stars,
                'skipped' => false,
                'rated_at' => now(),
            ])->save();

            return $existing;
        }

        return LessonFeedback::query()->create([
            'company_id' => $assignment->company_id,
            'user_id' => $assignment->user_id,
            'assignment_id' => $assignment->id,
            'learning_path_id' => $assignment->learning_path_id,
            'lesson_id' => $lesson->id,
            'stars' => $skipped ? null : $stars,
            'skipped' => $skipped,
            'lesson_type' => $lesson->type,
            'rated_at' => now(),
        ]);
    }

    public static function lessonIsDone(Assignment $assignment, Lesson $lesson): bool
    {
        return LessonProgress::query()
            ->where('assignment_id', $assignment->id)
            ->where('lesson_id', $lesson->id)
            ->where('status', LessonProgress::STATUS_COMPLETED)
            ->exists();
    }

    /**
     * @return array{ask: bool, stars: int|null, skipped: bool}
     */
    public static function learnerState(?Assignment $assignment, Lesson $lesson, bool $completed): array
    {
        if ($assignment === null || ! $completed || in_array($lesson->type, [Lesson::TYPE_TEXT, Lesson::TYPE_QUIZ, Lesson::TYPE_POLICY], true)) {
            return [
                'ask' => false,
                'stars' => null,
                'skipped' => false,
            ];
        }

        $row = LessonFeedback::query()
            ->where('assignment_id', $assignment->id)
            ->where('lesson_id', $lesson->id)
            ->first();

        return [
            'ask' => $row === null,
            'stars' => $row?->stars,
            'skipped' => (bool) $row?->skipped,
        ];
    }
}
