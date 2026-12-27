<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\PathCertificate;
use Illuminate\Support\Collection;

class PathProgress
{
    /**
     * @return array{done: int, total: int, percent: int, label: string, status: string, signed: bool, lessons_complete: bool}
     */
    public static function forAssignment(Assignment $assignment): array
    {
        $lessonIds = self::countableLessonIds($assignment->learning_path_id);

        $total = $lessonIds->count();
        $done = $total === 0
            ? 0
            : LessonProgress::query()
                ->where('assignment_id', $assignment->id)
                ->where('user_id', $assignment->user_id)
                ->whereIn('lesson_id', $lessonIds)
                ->where('status', LessonProgress::STATUS_COMPLETED)
                ->count();

        $signed = self::isSigned($assignment);
        $lessonsComplete = $total > 0 && $done >= $total;
        $starterFinished = $lessonsComplete && self::isStarter($assignment);

        return [
            'done' => $done,
            'total' => $total,
            'percent' => self::percent($done, $total),
            'label' => $done.' of '.$total.' done',
            'status' => self::statusLabel($done, $total, $signed || $starterFinished),
            'signed' => $signed,
            'lessons_complete' => $lessonsComplete,
        ];
    }

    public static function percent(int $done, int $total): int
    {
        if ($total === 0) {
            return 0;
        }

        return (int) round(($done / $total) * 100);
    }

    /**
     * @return Collection<int, int>
     */
    public static function completedLessonIds(Assignment $assignment): Collection
    {
        return LessonProgress::query()
            ->where('assignment_id', $assignment->id)
            ->where('user_id', $assignment->user_id)
            ->where('status', LessonProgress::STATUS_COMPLETED)
            ->pluck('lesson_id');
    }

    /**
     * @return Collection<int, int>
     */
    public static function countableLessonIds(int $learningPathId): Collection
    {
        return LearningPathLesson::query()
            ->where('learning_path_id', $learningPathId)
            ->whereNotNull('lesson_id')
            ->whereHas('lesson', function ($query): void {
                $query->withoutGlobalScopes()->where('type', '!=', Lesson::TYPE_REFERENCE);
            })
            ->orderBy('position')
            ->pluck('lesson_id');
    }

    public static function isSigned(Assignment $assignment): bool
    {
        return PathCertificate::query()
            ->where('assignment_id', $assignment->id)
            ->exists();
    }

    public static function isStarter(Assignment $assignment): bool
    {
        $path = LearningPath::query()
            ->withoutGlobalScopes()
            ->find($assignment->learning_path_id);

        return $path instanceof LearningPath && $path->is_starter;
    }

    public static function statusLabel(int $done, int $total, bool $signed = false): string
    {
        if ($total > 0 && $done >= $total) {
            return $signed ? 'Done' : 'Ready to sign';
        }

        if ($done > 0) {
            return 'In progress';
        }

        return 'Not started';
    }
}
