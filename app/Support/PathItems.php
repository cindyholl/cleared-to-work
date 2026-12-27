<?php

namespace App\Support;

use App\Models\LearningPathLesson;
use Illuminate\Support\Collection;

class PathItems
{
    /**
     * @param  Collection<int, LearningPathLesson>  $items
     * @param  Collection<int, int>  $completedIds
     * @return list<array{id: int, kind: string, lesson_id: int|null, title: string, type: string|null, done: bool, position: int, lesson_number: int|null, locked: bool, starter: bool, open: bool}>
     */
    public static function payload(Collection $items, Collection $completedIds): array
    {
        $lessonNumber = 0;
        $rows = [];

        foreach ($items as $item) {
            if ($item->isLesson()) {
                $lesson = $item->lesson;

                if ($lesson === null) {
                    continue;
                }

                $counts = $lesson->countsTowardProgress();

                if ($counts) {
                    $lessonNumber++;
                }

                $rows[] = [
                    'id' => $item->id,
                    'kind' => LearningPathLesson::KIND_LESSON,
                    'lesson_id' => $lesson->id,
                    'title' => $lesson->title,
                    'type' => $lesson->type,
                    'done' => $counts ? $completedIds->contains($lesson->id) : true,
                    'position' => $item->position,
                    'lesson_number' => $counts ? $lessonNumber : null,
                    'locked' => (bool) $lesson->locked,
                    'starter' => $item->starter_path_item_id !== null,
                    'open' => true,
                ];

                continue;
            }

            $rows[] = [
                'id' => $item->id,
                'kind' => $item->kind,
                'lesson_id' => null,
                'title' => $item->kind === LearningPathLesson::KIND_BREAK
                    ? 'Section break'
                    : (string) $item->title,
                'type' => null,
                'done' => true,
                'position' => $item->position,
                'lesson_number' => null,
                'locked' => $item->starter_path_item_id !== null,
                'starter' => $item->starter_path_item_id !== null,
                'open' => true,
            ];
        }

        return $rows;
    }
}
