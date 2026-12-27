<?php

namespace App\Support;

use App\Models\Assignment;
use Illuminate\Support\Collection;

class CurrentAssignment
{
    /**
     * @param  Collection<int, Assignment>  $assignments
     * @return Collection<int, Assignment>
     */
    public static function currents(Collection $assignments): Collection
    {
        return $assignments
            ->groupBy('learning_path_id')
            ->map(fn (Collection $group) => self::pick($group))
            ->filter()
            ->values();
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     */
    public static function pick(Collection $assignments): ?Assignment
    {
        if ($assignments->isEmpty()) {
            return null;
        }

        $sorted = $assignments
            ->sortByDesc(fn (Assignment $assignment) => sprintf('%05d-%010d', $assignment->repeat_number, $assignment->id))
            ->values();

        $open = $sorted->first(
            fn (Assignment $assignment) => PathProgress::forAssignment($assignment)['status'] !== 'Done',
        );

        return $open ?? $sorted->first();
    }

    public static function forUserPath(int $userId, int $pathId): ?Assignment
    {
        return self::pick(
            Assignment::query()
                ->where('user_id', $userId)
                ->where('learning_path_id', $pathId)
                ->get(),
        );
    }

    public static function latest(int $userId, int $pathId): ?Assignment
    {
        return Assignment::query()
            ->where('user_id', $userId)
            ->where('learning_path_id', $pathId)
            ->orderByDesc('repeat_number')
            ->orderByDesc('id')
            ->first();
    }
}
