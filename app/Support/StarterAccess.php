<?php

namespace App\Support;

use App\Models\AudioSection;
use App\Models\Company;
use App\Models\Lesson;

class StarterAccess
{
    public const PREVIEW_MS = 120000;

    public static function forLesson(Company $company, Lesson $lesson): string
    {
        if (! $lesson->locked) {
            return 'full';
        }

        return CompanyBilling::starterAccess($company);
    }

    public static function previewLimitMs(Company $company, Lesson $lesson): ?int
    {
        return self::forLesson($company, $lesson) === 'preview' ? self::PREVIEW_MS : null;
    }

    public static function blocksLesson(Company $company, Lesson $lesson): bool
    {
        $access = self::forLesson($company, $lesson);

        if ($access === 'locked') {
            return true;
        }

        return $access === 'preview' && $lesson->type !== Lesson::TYPE_AUDIO;
    }

    public static function blocksCompletion(Company $company, Lesson $lesson): bool
    {
        return self::forLesson($company, $lesson) !== 'full' && $lesson->locked;
    }

    public static function elapsedBefore(Lesson $lesson, AudioSection $section): int
    {
        return (int) AudioSection::query()
            ->where('lesson_id', $lesson->id)
            ->where('position', '<', $section->position)
            ->sum('duration_ms');
    }

    public static function clampPosition(Company $company, Lesson $lesson, AudioSection $section, int $positionMs): int
    {
        $limit = self::previewLimitMs($company, $lesson);

        if ($limit === null) {
            return $positionMs;
        }

        $remaining = $limit - self::elapsedBefore($lesson, $section);

        if ($remaining <= 0) {
            return 0;
        }

        return min($positionMs, $remaining);
    }
}
