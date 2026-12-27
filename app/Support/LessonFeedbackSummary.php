<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Lesson;
use App\Models\LessonFeedback;
use Illuminate\Support\Collection;

class LessonFeedbackSummary
{
    /**
     * @param  Collection<int, Lesson>  $lessons
     * @return array<int, array{average: float|null, count: int}>
     */
    public static function forLessons(Collection $lessons): array
    {
        $ids = $lessons->pluck('id')->all();

        if ($ids === []) {
            return [];
        }

        $rows = LessonFeedback::query()
            ->whereIn('lesson_id', $ids)
            ->where('skipped', false)
            ->whereNotNull('stars')
            ->selectRaw('lesson_id, avg(stars) as average_stars, count(*) as rating_count')
            ->groupBy('lesson_id')
            ->toBase()
            ->get()
            ->keyBy('lesson_id');

        $summary = [];

        foreach ($ids as $id) {
            $row = $rows->get($id);
            $summary[$id] = [
                'average' => $row === null ? null : round((float) $row->average_stars, 1),
                'count' => $row === null ? 0 : (int) $row->rating_count,
            ];
        }

        return $summary;
    }

    /**
     * @return array<int, array{company: string, subdomain: string, lesson: string, lesson_id: int, type: string, average: float, count: int}>
     */
    public static function acrossCompanies(): array
    {
        $rows = LessonFeedback::query()
            ->withoutGlobalScopes()
            ->whereNotNull('company_id')
            ->whereNotNull('lesson_id')
            ->where('skipped', false)
            ->whereNotNull('stars')
            ->selectRaw('company_id, lesson_id, avg(stars) as average_stars, count(*) as rating_count')
            ->groupBy('company_id', 'lesson_id')
            ->toBase()
            ->get();

        $companies = Company::query()
            ->whereIn('id', $rows->pluck('company_id')->unique()->all())
            ->get()
            ->keyBy('id');
        $lessons = Lesson::query()
            ->withoutGlobalScopes()
            ->whereIn('id', $rows->pluck('lesson_id')->unique()->all())
            ->get()
            ->keyBy('id');

        return $rows
            ->map(function ($row) use ($companies, $lessons) {
                $company = $companies->get($row->company_id);
                $lesson = $lessons->get($row->lesson_id);

                if (! $company instanceof Company || ! $lesson instanceof Lesson) {
                    return null;
                }

                return [
                    'company' => $company->name,
                    'subdomain' => $company->subdomain,
                    'lesson' => $lesson->title,
                    'lesson_id' => $lesson->id,
                    'type' => $lesson->type,
                    'average' => round((float) $row->average_stars, 1),
                    'count' => (int) $row->rating_count,
                ];
            })
            ->filter()
            ->sortBy([
                ['average', 'asc'],
                ['count', 'desc'],
                ['company', 'asc'],
                ['lesson', 'asc'],
            ])
            ->values()
            ->all();
    }

    public static function anonymisedCount(): int
    {
        return LessonFeedback::query()
            ->withoutGlobalScopes()
            ->whereNotNull('anonymised_at')
            ->where('skipped', false)
            ->whereNotNull('stars')
            ->count();
    }
}
