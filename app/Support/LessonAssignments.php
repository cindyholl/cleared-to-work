<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class LessonAssignments
{
    /**
     * @return Collection<int, Assignment>
     */
    public static function forUser(?int $userId, Lesson $lesson): Collection
    {
        if ($userId === null) {
            return collect();
        }

        $pathIds = LearningPathLesson::query()
            ->where('lesson_id', $lesson->id)
            ->pluck('learning_path_id');

        return CurrentAssignment::currents(
            Assignment::query()
                ->with('learningPath:id,title')
                ->where('user_id', $userId)
                ->whereIn('learning_path_id', $pathIds)
                ->orderBy('id')
                ->get(),
        );
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     */
    public static function fromRequest(Request $request, Collection $assignments): ?Assignment
    {
        if ($assignments->isEmpty()) {
            return null;
        }

        $requestedPathId = $request->integer('path');
        $assignment = $requestedPathId > 0
            ? $assignments->firstWhere('learning_path_id', $requestedPathId)
            : null;

        return $assignment ?? $assignments->first();
    }
}
