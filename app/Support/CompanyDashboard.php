<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\Invitation;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Membership;
use App\Models\PathCertificate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CompanyDashboard
{
    /**
     * @return array{
     *     people: int,
     *     active_people: int,
     *     people_without_path: int,
     *     assigned_paths: int,
     *     finished_paths: int,
     *     overdue_paths: int,
     *     lessons_done: int,
     *     pending_invitations: int,
     *     status_counts: list<array{label: string, value: int}>,
     *     path_completion: list<array{id: int, title: string, assigned: int, finished: int, percent: int}>,
     *     completions_by_day: list<array{date: string, label: string, value: int}>,
     *     still_to_finish: list<array{assignment_id: int, membership_id: int|null, name: string, path: string, progress: string, status: string, due_date: string|null, overdue: bool}>,
     *     recent_completions: list<array{name: string, lesson: string, path: string, completed_at: string}>
     * }
     */
    public static function forCompany(Company $company): array
    {
        $memberships = Membership::query()
            ->with('user:id,name,email')
            ->orderBy('id')
            ->get();

        $membershipIdByUser = [];
        foreach ($memberships as $membership) {
            $membershipIdByUser[$membership->user_id] = $membership->id;
        }

        $assignments = Assignment::query()
            ->with(['user:id,name,email', 'learningPath:id,title'])
            ->orderBy('id')
            ->get();

        $paths = LearningPath::query()
            ->orderBy('title')
            ->get(['id', 'title']);

        $lessonIdsByPath = self::lessonIdsByPath();
        $completedByAssignment = self::completedByAssignment();
        $signedAssignmentIds = PathCertificate::query()->pluck('assignment_id')->all();
        $signedLookup = array_fill_keys($signedAssignmentIds, true);
        $lessons = Lesson::query()->get(['id', 'title'])->keyBy('id');
        $today = Carbon::today();

        $statusCounts = [
            'Done' => 0,
            'Ready to sign' => 0,
            'In progress' => 0,
            'Not started' => 0,
        ];
        $finishedPaths = 0;
        $overduePaths = 0;
        $lessonsDone = 0;
        $pathTotals = [];
        $stillToFinish = [];

        foreach ($paths as $path) {
            $pathTotals[$path->id] = [
                'id' => $path->id,
                'title' => $path->title,
                'assigned' => 0,
                'finished' => 0,
                'percent_sum' => 0,
            ];
        }

        foreach ($assignments as $assignment) {
            $lessonIds = $lessonIdsByPath[$assignment->learning_path_id] ?? [];
            $completedIds = $completedByAssignment[$assignment->id] ?? [];
            $total = count($lessonIds);
            $done = 0;

            foreach ($lessonIds as $lessonId) {
                if (isset($completedIds[$lessonId])) {
                    $done++;
                }
            }

            $lessonsDone += $done;
            $percent = PathProgress::percent($done, $total);
            $status = PathProgress::statusLabel($done, $total, isset($signedLookup[$assignment->id]));
            $statusCounts[$status]++;

            $overdue = $assignment->due_date !== null
                && $assignment->due_date->lt($today)
                && $status !== 'Done';

            if ($status === 'Done') {
                $finishedPaths++;
            }

            if ($overdue) {
                $overduePaths++;
            }

            if (! isset($pathTotals[$assignment->learning_path_id])) {
                $pathTotals[$assignment->learning_path_id] = [
                    'id' => $assignment->learning_path_id,
                    'title' => $assignment->learningPath->title,
                    'assigned' => 0,
                    'finished' => 0,
                    'percent_sum' => 0,
                ];
            }

            $pathTotals[$assignment->learning_path_id]['assigned']++;
            $pathTotals[$assignment->learning_path_id]['percent_sum'] += $percent;

            if ($status === 'Done') {
                $pathTotals[$assignment->learning_path_id]['finished']++;
            } else {
                $stillToFinish[] = [
                    'assignment_id' => $assignment->id,
                    'membership_id' => $membershipIdByUser[$assignment->user_id] ?? null,
                    'name' => $assignment->user->name,
                    'path' => $assignment->learningPath->title,
                    'progress' => $done.' of '.$total.' done',
                    'status' => $status,
                    'due_date' => $assignment->due_date?->toDateString(),
                    'overdue' => $overdue,
                    'sort_due' => $assignment->due_date?->toDateString() ?? '9999-12-31',
                ];
            }
        }

        usort($stillToFinish, function (array $left, array $right): int {
            if ($left['overdue'] !== $right['overdue']) {
                return $left['overdue'] ? -1 : 1;
            }

            $dueCompare = $left['sort_due'] <=> $right['sort_due'];

            if ($dueCompare !== 0) {
                return $dueCompare;
            }

            return strcasecmp($left['name'], $right['name']);
        });

        $assignedUserIds = $assignments->pluck('user_id')->unique();
        $peopleWithoutPath = $memberships
            ->filter(fn (Membership $membership) => $membership->is_active && ! $assignedUserIds->contains($membership->user_id))
            ->count();

        return [
            'people' => $memberships->count(),
            'active_people' => $memberships->where('is_active', true)->count(),
            'people_without_path' => $peopleWithoutPath,
            'assigned_paths' => $assignments->count(),
            'finished_paths' => $finishedPaths,
            'overdue_paths' => $overduePaths,
            'lessons_done' => $lessonsDone,
            'pending_invitations' => Invitation::query()->pending()->count(),
            'status_counts' => [
                ['label' => 'Done', 'value' => $statusCounts['Done']],
                ['label' => 'Ready to sign', 'value' => $statusCounts['Ready to sign']],
                ['label' => 'In progress', 'value' => $statusCounts['In progress']],
                ['label' => 'Not started', 'value' => $statusCounts['Not started']],
            ],
            'path_completion' => array_values(array_map(
                function (array $path): array {
                    $assigned = $path['assigned'];

                    return [
                        'id' => $path['id'],
                        'title' => $path['title'],
                        'assigned' => $assigned,
                        'finished' => $path['finished'],
                        'percent' => $assigned === 0 ? 0 : (int) round($path['percent_sum'] / $assigned),
                    ];
                },
                $pathTotals,
            )),
            'completions_by_day' => self::completionsByDay(),
            'still_to_finish' => array_map(
                function (array $row): array {
                    unset($row['sort_due']);

                    return $row;
                },
                array_slice($stillToFinish, 0, 8),
            ),
            'recent_completions' => self::recentCompletions($lessons, $paths, $memberships),
        ];
    }

    /**
     * @return array<int, list<int>>
     */
    private static function lessonIdsByPath(): array
    {
        $lessonIdsByPath = [];

        $referenceIds = Lesson::query()->where('type', Lesson::TYPE_REFERENCE)->pluck('id');

        foreach (LearningPathLesson::query()->whereNotNull('lesson_id')->orderBy('position')->get(['learning_path_id', 'lesson_id']) as $item) {
            if ($referenceIds->contains($item->lesson_id)) {
                continue;
            }

            $lessonIdsByPath[$item->learning_path_id][] = $item->lesson_id;
        }

        return $lessonIdsByPath;
    }

    /**
     * @return array<int, array<int, true>>
     */
    private static function completedByAssignment(): array
    {
        $completedByAssignment = [];

        $rows = LessonProgress::query()
            ->where('status', LessonProgress::STATUS_COMPLETED)
            ->get(['assignment_id', 'lesson_id']);

        foreach ($rows as $row) {
            $completedByAssignment[$row->assignment_id][$row->lesson_id] = true;
        }

        return $completedByAssignment;
    }

    /**
     * @return list<array{date: string, label: string, value: int}>
     */
    private static function completionsByDay(): array
    {
        $start = Carbon::today()->subDays(13);
        $counts = [];

        for ($offset = 0; $offset < 14; $offset++) {
            $day = $start->copy()->addDays($offset);
            $counts[$day->toDateString()] = [
                'date' => $day->toDateString(),
                'label' => $day->format('j M'),
                'value' => 0,
            ];
        }

        $rows = LessonProgress::query()
            ->where('status', LessonProgress::STATUS_COMPLETED)
            ->where('completed_at', '>=', $start->copy()->startOfDay())
            ->get(['completed_at']);

        foreach ($rows as $row) {
            $date = $row->completed_at?->timezone((string) config('app.timezone'))->toDateString();

            if ($date !== null && isset($counts[$date])) {
                $counts[$date]['value']++;
            }
        }

        return array_values($counts);
    }

    /**
     * @param  Collection<int, Lesson>  $lessons
     * @param  Collection<int, LearningPath>  $paths
     * @param  Collection<int, Membership>  $memberships
     * @return list<array{name: string, lesson: string, path: string, completed_at: string}>
     */
    private static function recentCompletions(Collection $lessons, Collection $paths, Collection $memberships): array
    {
        $nameByUser = [];
        foreach ($memberships as $membership) {
            $nameByUser[$membership->user_id] = $membership->user->name;
        }

        $pathTitleById = [];
        foreach ($paths as $path) {
            $pathTitleById[$path->id] = $path->title;
        }

        $recent = [];

        $rows = LessonProgress::query()
            ->where('status', LessonProgress::STATUS_COMPLETED)
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get(['user_id', 'lesson_id', 'learning_path_id', 'completed_at']);

        foreach ($rows as $progress) {
            $lesson = $lessons->get($progress->lesson_id);
            $completedAt = $progress->completed_at;

            $recent[] = [
                'name' => $nameByUser[$progress->user_id] ?? 'Unknown person',
                'lesson' => $lesson instanceof Lesson ? $lesson->title : 'Lesson',
                'path' => $pathTitleById[$progress->learning_path_id] ?? 'Learning path',
                'completed_at' => $completedAt
                    ? $completedAt->timezone((string) config('app.timezone'))->format('j M Y')
                    : '',
            ];
        }

        return $recent;
    }
}
