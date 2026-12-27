<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class LessonSequence
{
    /**
     * A learner may open a lesson when every earlier lesson in the same
     * module is done. Modules stay independent, so module 2 can start
     * before module 1. A path with no modules is one sequence.
     * Reference pages stay open. A lesson already marked done stays open
     * so it can be reviewed.
     */
    public static function blocks(Request $request, Company $company, Lesson $lesson): bool
    {
        $user = $request->user();

        if ($user === null || $user->can('manageTraining', $company)) {
            return false;
        }

        $assignments = LessonAssignments::forUser($user->id, $lesson);

        if ($assignments->isEmpty()) {
            return false;
        }

        $requestedPathId = $request->integer('path');

        if ($requestedPathId > 0) {
            $assignment = $assignments->firstWhere('learning_path_id', $requestedPathId);

            if ($assignment instanceof Assignment) {
                return self::waitingOn($assignment, $lesson) !== null;
            }
        }

        return $assignments->every(
            fn (Assignment $assignment) => self::waitingOn($assignment, $lesson) !== null,
        );
    }

    public static function abortIfBlocked(Request $request, Company $company, Lesson $lesson): void
    {
        abort_if(self::blocks($request, $company, $lesson), 404);
    }

    public static function waitingOn(Assignment $assignment, Lesson $lesson): ?Lesson
    {
        if ($lesson->type === Lesson::TYPE_REFERENCE) {
            return null;
        }

        $completedIds = PathProgress::completedLessonIds($assignment);

        if ($completedIds->contains($lesson->id)) {
            return null;
        }

        $path = $assignment->learningPath;

        if (! $path instanceof LearningPath) {
            $path = LearningPath::query()->withoutGlobalScopes()->find($assignment->learning_path_id);
        }

        if (! $path instanceof LearningPath) {
            return null;
        }

        $group = self::groupFor($path, $lesson->id);

        foreach ($group as $item) {
            if ($item->lesson_id === $lesson->id) {
                return null;
            }

            if (! $completedIds->contains($item->lesson_id)) {
                return $item->lesson;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, int>  $completedIds
     * @return Collection<int, int>
     */
    public static function openLessonIds(LearningPath $path, Collection $completedIds): Collection
    {
        $open = collect();

        foreach (self::groups($path) as $group) {
            $blocked = false;

            foreach ($group as $item) {
                $lessonId = (int) $item->lesson_id;

                if ($completedIds->contains($lessonId) || ! $blocked) {
                    $open->push($lessonId);
                }

                if (! $completedIds->contains($lessonId)) {
                    $blocked = true;
                }
            }
        }

        return $open->values();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  Collection<int, int>  $completedIds
     * @return list<array<string, mixed>>
     */
    public static function withOpen(array $rows, LearningPath $path, Collection $completedIds): array
    {
        $openIds = self::openLessonIds($path, $completedIds);

        return array_map(function (array $row) use ($openIds): array {
            $lessonId = $row['lesson_id'] ?? null;
            $reference = ($row['type'] ?? null) === Lesson::TYPE_REFERENCE;

            $row['open'] = $reference
                || ($row['kind'] ?? null) !== LearningPathLesson::KIND_LESSON
                || ! is_numeric($lessonId)
                || $openIds->contains((int) $lessonId);

            return $row;
        }, $rows);
    }

    public static function nextLesson(Assignment $assignment, Lesson $current): ?Lesson
    {
        $path = $assignment->learningPath;

        if (! $path instanceof LearningPath) {
            return null;
        }

        $completedIds = PathProgress::completedLessonIds($assignment);
        $group = self::groupFor($path, $current->id);
        $seenCurrent = false;

        foreach ($group as $item) {
            if ($item->lesson_id === $current->id) {
                $seenCurrent = true;

                continue;
            }

            if ($seenCurrent && ! $completedIds->contains($item->lesson_id) && $item->lesson instanceof Lesson) {
                return $item->lesson;
            }
        }

        foreach (self::requiredItems($path) as $item) {
            if ($item->lesson_id === $current->id || $completedIds->contains($item->lesson_id)) {
                continue;
            }

            if (self::waitingOn($assignment, $item->lesson) === null && $item->lesson instanceof Lesson) {
                return $item->lesson;
            }
        }

        return null;
    }

    /**
     * @return Collection<int, LearningPathLesson>
     */
    private static function groupFor(LearningPath $path, int $lessonId): Collection
    {
        foreach (self::groups($path) as $group) {
            if ($group->contains(fn (LearningPathLesson $item) => $item->lesson_id === $lessonId)) {
                return $group->values();
            }
        }

        return collect();
    }

    /**
     * @return Collection<int, Collection<int, LearningPathLesson>>
     */
    private static function groups(LearningPath $path): Collection
    {
        $items = self::requiredItems($path);

        if (! $path->modules()->exists()) {
            return collect([$items]);
        }

        return $items
            ->groupBy(fn (LearningPathLesson $item) => $item->learning_path_module_id ?? 0)
            ->map(fn (Collection $group) => $group->values());
    }

    /**
     * @return Collection<int, LearningPathLesson>
     */
    private static function requiredItems(LearningPath $path): Collection
    {
        return StarterPathOutline::orderedCompanyLessons($path)
            ->filter(fn (LearningPathLesson $item) => $item->lesson instanceof Lesson && $item->lesson->countsTowardProgress())
            ->values();
    }
}
