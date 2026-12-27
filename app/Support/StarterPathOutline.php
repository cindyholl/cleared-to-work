<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\LearningPathModule;
use App\Models\LearningPathPart;
use App\Models\Lesson;
use App\Models\PolicySignoff;
use App\Models\StarterPath;
use App\Models\StarterPathItem;
use App\Models\StarterPathModule;
use App\Models\StarterPathPart;
use Illuminate\Support\Collection;

class StarterPathOutline
{
    /**
     * Temporary positions for one reordered lesson group.
     * Live positions are unique across the whole path, so a group cannot be
     * rewritten as 1, 2, 3 while other lessons still hold those numbers.
     * This range sits above the range used when the whole path is renumbered.
     */
    public const GROUP_REORDER_POSITION = 40000;

    /**
     * @return list<array<string, mixed>>
     */
    public static function starterModules(StarterPath $path): array
    {
        $modules = $path->modules()->with('parts')->get();
        $items = $path->items()->with('lesson')->whereNotNull('starter_lesson_id')->get();
        $lessonNumber = 0;

        return $modules->map(function (StarterPathModule $module) use ($items, &$lessonNumber) {
            $moduleItems = $items->where('starter_path_module_id', $module->id);
            $reference = $moduleItems->first(fn (StarterPathItem $item) => $item->lesson?->isReference() === true && $item->starter_path_part_id === null);

            return [
                'id' => $module->id,
                'title' => $module->title,
                'position' => $module->position,
                'intro' => self::starterLessons(self::numberedItems($moduleItems->whereNull('starter_path_part_id')), $lessonNumber),
                'parts' => $module->parts->map(function (StarterPathPart $part) use ($moduleItems, &$lessonNumber) {
                    return [
                        'id' => $part->id,
                        'title' => $part->title,
                        'position' => $part->position,
                        'lessons' => self::starterLessons($moduleItems->where('starter_path_part_id', $part->id), $lessonNumber),
                    ];
                })->values()->all(),
                'reference' => $reference instanceof StarterPathItem ? self::starterReference($reference) : null,
            ];
        })->values()->all();
    }

    /**
     * @param  Collection<int, int>  $completedIds
     * @return list<array<string, mixed>>
     */
    public static function companyModules(LearningPath $path, Collection $completedIds, ?Collection $signedPolicyLessonIds = null): array
    {
        $modules = $path->modules()->with('parts')->get();
        $items = $path->pathLessons()->with('lesson')->whereNotNull('lesson_id')->get();
        $lessonNumber = 0;
        $openIds = LessonSequence::openLessonIds($path, $completedIds);

        return $modules->map(function (LearningPathModule $module) use ($items, $completedIds, $openIds, $signedPolicyLessonIds, &$lessonNumber) {
            $moduleItems = $items->where('learning_path_module_id', $module->id);
            $reference = $moduleItems->first(fn (LearningPathLesson $item) => $item->lesson?->type === Lesson::TYPE_REFERENCE && $item->learning_path_part_id === null);
            $intro = self::companyLessons(self::numberedCompanyItems($moduleItems->whereNull('learning_path_part_id')), $completedIds, $openIds, $lessonNumber);
            $parts = $module->parts->map(function (LearningPathPart $part) use ($moduleItems, $completedIds, $openIds, &$lessonNumber) {
                return [
                    'id' => $part->id,
                    'title' => $part->title,
                    'position' => $part->position,
                    'lessons' => self::companyLessons($moduleItems->where('learning_path_part_id', $part->id), $completedIds, $openIds, $lessonNumber),
                ];
            })->values()->all();

            $required = collect($intro)
                ->concat(collect($parts)->flatMap(fn (array $part) => $part['lessons']))
                ->filter(fn (array $lesson) => ($lesson['type'] ?? null) !== Lesson::TYPE_REFERENCE);
            $policies = $required->filter(fn (array $lesson) => ($lesson['type'] ?? null) === Lesson::TYPE_POLICY);
            $lessonsDone = $required
                ->filter(fn (array $lesson) => ($lesson['type'] ?? null) !== Lesson::TYPE_POLICY)
                ->every(fn (array $lesson) => $lesson['done'] === true);
            $policiesSigned = $signedPolicyLessonIds === null
                ? $policies->every(fn (array $lesson) => $lesson['done'] === true)
                : $policies->every(fn (array $lesson) => $signedPolicyLessonIds->contains($lesson['lesson_id']));

            return [
                'id' => $module->id,
                'title' => $module->title,
                'position' => $module->position,
                'intro' => $intro,
                'parts' => $parts,
                'reference' => $reference instanceof LearningPathLesson ? self::companyReference($reference) : null,
                'complete' => $required->isNotEmpty() && $lessonsDone && $policiesSigned,
            ];
        })->values()->all();
    }

    /**
     * @return Collection<int, int>
     */
    public static function signedPolicyLessonIds(Assignment $assignment): Collection
    {
        return PolicySignoff::query()
            ->where('assignment_id', $assignment->id)
            ->whereNotNull('signed_at')
            ->pluck('lesson_id');
    }

    /**
     * @return list<array{id: int, title: string, complete: bool}>
     */
    public static function trackingModules(Assignment $assignment): array
    {
        $path = LearningPath::query()
            ->withoutGlobalScopes()
            ->find($assignment->learning_path_id);

        if (! $path instanceof LearningPath || ! $path->is_starter) {
            return [];
        }

        return collect(self::companyModules(
            $path,
            PathProgress::completedLessonIds($assignment),
            self::signedPolicyLessonIds($assignment),
        ))->map(fn (array $module) => [
            'id' => $module['id'],
            'title' => $module['title'],
            'complete' => (bool) $module['complete'],
        ])->values()->all();
    }

    /**
     * @return Collection<int, LearningPathLesson>
     */
    public static function orderedCompanyLessons(LearningPath $path): Collection
    {
        $modules = $path->modules()->with('parts')->get();
        $items = LearningPathLesson::query()
            ->withoutGlobalScopes()
            ->with(['lesson' => fn ($query) => $query->withoutGlobalScopes()])
            ->where('learning_path_id', $path->id)
            ->whereNotNull('lesson_id')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $ordered = collect();

        foreach ($modules as $module) {
            $moduleItems = $items->where('learning_path_module_id', $module->id);
            $ordered = $ordered->concat(self::numberedCompanyItems($moduleItems->whereNull('learning_path_part_id'))->sortBy('position')->values());

            foreach ($module->parts as $part) {
                $ordered = $ordered->concat($moduleItems->where('learning_path_part_id', $part->id)->sortBy('position')->values());
            }

            $ordered = $ordered->concat(
                $moduleItems
                    ->filter(fn (LearningPathLesson $item) => $item->lesson?->type === Lesson::TYPE_REFERENCE && $item->learning_path_part_id === null)
                    ->values(),
            );
        }

        $placed = $ordered->pluck('id');

        return $ordered->concat($items->whereNotIn('id', $placed)->values())->values();
    }

    public static function renumberStarter(StarterPath $path): void
    {
        $ordered = self::orderedStarterItems($path);

        foreach ($ordered as $index => $item) {
            $item->forceFill(['position' => 20000 + $index])->save();
        }

        foreach ($ordered as $index => $item) {
            $item->forceFill(['position' => $index + 1])->save();
        }
    }

    public static function renumberCompany(LearningPath $path): void
    {
        $ordered = self::orderedCompanyLessons($path);

        foreach ($ordered as $index => $item) {
            $item->forceFill(['position' => 20000 + $index])->save();
        }

        foreach ($ordered as $index => $item) {
            $item->forceFill(['position' => $index + 1])->save();
        }
    }

    public static function nextStarterPosition(StarterPath $path): int
    {
        return (int) StarterPathItem::query()->where('starter_path_id', $path->id)->max('position') + 1;
    }

    public static function nextCompanyPosition(LearningPath $path): int
    {
        return (int) LearningPathLesson::query()
            ->withoutGlobalScopes()
            ->where('learning_path_id', $path->id)
            ->max('position') + 1;
    }

    /**
     * @return Collection<int, StarterPathItem>
     */
    public static function orderedStarterItems(StarterPath $path): Collection
    {
        $modules = $path->modules()->with('parts')->get();
        $items = StarterPathItem::query()
            ->with('lesson')
            ->where('starter_path_id', $path->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $ordered = collect();

        foreach ($modules as $module) {
            $moduleItems = $items->where('starter_path_module_id', $module->id);
            $ordered = $ordered->concat(self::numberedItems($moduleItems->whereNull('starter_path_part_id'))->sortBy('position')->values());

            foreach ($module->parts as $part) {
                $ordered = $ordered->concat($moduleItems->where('starter_path_part_id', $part->id)->sortBy('position')->values());
            }

            $ordered = $ordered->concat(
                $moduleItems
                    ->filter(fn (StarterPathItem $item) => $item->lesson?->isReference() === true && $item->starter_path_part_id === null)
                    ->values(),
            );
        }

        $placed = $ordered->pluck('id');

        return $ordered->concat($items->whereNotIn('id', $placed)->values())->values();
    }

    /**
     * @param  Collection<int, StarterPathItem>  $items
     * @return Collection<int, StarterPathItem>
     */
    private static function numberedItems(Collection $items): Collection
    {
        return $items->filter(fn (StarterPathItem $item) => $item->lesson?->isReference() !== true);
    }

    /**
     * @param  Collection<int, LearningPathLesson>  $items
     * @return Collection<int, LearningPathLesson>
     */
    private static function numberedCompanyItems(Collection $items): Collection
    {
        return $items->filter(fn (LearningPathLesson $item) => $item->lesson?->type !== Lesson::TYPE_REFERENCE);
    }

    /**
     * @return array<string, mixed>
     */
    private static function starterReference(StarterPathItem $item): array
    {
        return [
            'id' => $item->id,
            'lesson_id' => $item->starter_lesson_id,
            'title' => (string) $item->lesson?->title,
            'type' => Lesson::TYPE_REFERENCE,
            'position' => $item->position,
            'lesson_number' => null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function companyReference(LearningPathLesson $item): ?array
    {
        $lesson = $item->lesson;

        if ($lesson === null) {
            return null;
        }

        return [
            'id' => $item->id,
            'kind' => LearningPathLesson::KIND_LESSON,
            'lesson_id' => $lesson->id,
            'title' => $lesson->title,
            'type' => $lesson->type,
            'done' => false,
            'position' => $item->position,
            'lesson_number' => null,
            'locked' => (bool) $lesson->locked,
            'starter' => $item->starter_path_item_id !== null,
            'open' => true,
        ];
    }

    /**
     * @param  Collection<int, StarterPathItem>  $items
     * @return list<array<string, mixed>>
     */
    private static function starterLessons(Collection $items, int &$lessonNumber): array
    {
        return $items->sortBy('position')->values()->map(function (StarterPathItem $item) use (&$lessonNumber) {
            $reference = $item->lesson?->isReference() === true;

            if (! $reference) {
                $lessonNumber++;
            }

            return [
                'id' => $item->id,
                'lesson_id' => $item->starter_lesson_id,
                'title' => (string) $item->lesson?->title,
                'type' => $item->lesson?->type,
                'position' => $item->position,
                'lesson_number' => $reference ? null : $lessonNumber,
            ];
        })->all();
    }

    /**
     * @param  Collection<int, LearningPathLesson>  $items
     * @param  Collection<int, int>  $completedIds
     * @return list<array<string, mixed>>
     */
    private static function companyLessons(Collection $items, Collection $completedIds, Collection $openIds, int &$lessonNumber): array
    {
        return $items->sortBy('position')->values()->map(function (LearningPathLesson $item) use ($completedIds, $openIds, &$lessonNumber) {
            $lesson = $item->lesson;

            if ($lesson === null) {
                return null;
            }

            $reference = $lesson->type === Lesson::TYPE_REFERENCE;

            if (! $reference) {
                $lessonNumber++;
            }

            return [
                'id' => $item->id,
                'kind' => LearningPathLesson::KIND_LESSON,
                'lesson_id' => $lesson->id,
                'title' => $lesson->title,
                'type' => $lesson->type,
                'done' => $reference ? false : $completedIds->contains($lesson->id),
                'position' => $item->position,
                'lesson_number' => $reference ? null : $lessonNumber,
                'locked' => (bool) $lesson->locked,
                'starter' => $item->starter_path_item_id !== null,
                'open' => $reference ? true : $openIds->contains($lesson->id),
            ];
        })->filter()->values()->all();
    }
}
