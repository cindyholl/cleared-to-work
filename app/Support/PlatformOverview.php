<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\AudioSectionProgress;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\LearningPathModule;
use App\Models\Lesson;
use App\Models\LessonFeedback;
use App\Models\LessonProgress;
use App\Models\Membership;
use App\Models\PathCertificate;
use App\Models\Payment;
use App\Models\PolicySignoff;
use App\Models\ScormSession;
use App\Models\StarterPathModule;
use Illuminate\Support\Carbon;

class PlatformOverview
{
    /**
     * @return array{
     *     totals: array{
     *         companies: int,
     *         companies_training: int,
     *         companies_paid: int,
     *         companies_trial: int,
     *         learners: int,
     *         assigned_paths: int,
     *         finished_paths: int,
     *         ready_to_sign: int,
     *         in_progress: int,
     *         not_started: int,
     *         lessons_assigned: int,
     *         lessons_done: int,
     *         lesson_completion: int,
     *         path_completion: int,
     *         rating_average: float|null,
     *         rating_count: int,
     *         rating_skipped: int,
     *         anonymised_ratings: int,
     *         audio_listen_ms: int,
     *         audio_listen_label: string,
     *         scorm_time_ms: int,
     *         scorm_time_label: string,
     *         scorm_sessions_timed: int
     *     },
     *     finance: array{
     *         companies_new: int,
     *         companies_trial_ended: int,
     *         companies_overdue: int,
     *         companies_renewing: int,
     *         people: int,
     *         admins: int,
     *         seats_paid: int,
     *         seats_used: int,
     *         received_cents: int,
     *         received_label: string,
     *         payments_paid: int,
     *         payments_pending: int,
     *         payments_failed: int,
     *         complimentary_seats: int
     *     },
     *     new_companies: list<array{name: string, subdomain: string, plan_label: string, billing_label: string, signed_up: string, trial_ends: string|null, people: int}>,
     *     renewals: list<array{name: string, subdomain: string, plan_label: string, billing_label: string, renewal_date: string|null, seats_paid: int, seats_used: int}>,
     *     payments: list<array{id: int, company: string, subdomain: string, kind: string, status: string, amount: string, quantity: int, reason: string|null, paid_at: string}>,
     *     status_counts: list<array{label: string, value: int}>,
     *     completions_by_day: list<array{date: string, label: string, value: int}>,
     *     modules: list<array{
     *         key: string,
     *         title: string,
     *         assigned: int,
     *         completed: int,
     *         in_progress: int,
     *         not_started: int,
     *         completion: int,
     *         companies: list<array{name: string, subdomain: string, assigned: int, completed: int, in_progress: int, not_started: int, completion: int}>
     *     }>,
     *     companies: list<array{
     *         name: string,
     *         subdomain: string,
     *         plan_label: string,
     *         billing_label: string,
     *         learners: int,
     *         assigned_paths: int,
     *         finished_paths: int,
     *         lesson_completion: int,
     *         rating_average: float|null,
     *         rating_count: int,
     *         audio_listen_label: string,
     *         renewal_date: string|null,
     *         using_training: bool
     *     }>
     * }
     */
    public static function forPlatform(): array
    {
        $companies = Company::query()->orderBy('name')->get();
        $lessonIdsByPath = self::lessonIdsByPath();
        $completedByAssignment = self::completedByAssignment();
        $signedLookup = array_fill_keys(
            PathCertificate::query()->withoutGlobalScopes()->pluck('assignment_id')->all(),
            true,
        );

        $learnersByCompany = [];
        $memberships = Membership::query()
            ->withoutGlobalScopes()
            ->where('role', Membership::ROLE_EMPLOYEE)
            ->where('is_active', true)
            ->get(['company_id']);

        foreach ($memberships as $membership) {
            $learnersByCompany[$membership->company_id] = ($learnersByCompany[$membership->company_id] ?? 0) + 1;
        }

        $statusCounts = [
            'Done' => 0,
            'Ready to sign' => 0,
            'In progress' => 0,
            'Not started' => 0,
        ];
        $companyStats = [];

        foreach ($companies as $company) {
            $companyStats[$company->id] = [
                'learners' => $learnersByCompany[$company->id] ?? 0,
                'assigned_paths' => 0,
                'finished_paths' => 0,
                'lessons_assigned' => 0,
                'lessons_done' => 0,
                'rating_sum' => 0,
                'rating_count' => 0,
                'audio_listen_ms' => 0,
            ];
        }

        $assignments = Assignment::query()->withoutGlobalScopes()->get([
            'id',
            'company_id',
            'learning_path_id',
        ]);

        $assignedPaths = 0;
        $finishedPaths = 0;
        $lessonsAssigned = 0;
        $lessonsDone = 0;
        $companiesTraining = [];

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

            $status = PathProgress::statusLabel($done, $total, isset($signedLookup[$assignment->id]));
            $statusCounts[$status]++;
            $assignedPaths++;
            $lessonsAssigned += $total;
            $lessonsDone += $done;
            $companiesTraining[$assignment->company_id] = true;

            if (! isset($companyStats[$assignment->company_id])) {
                continue;
            }

            $companyStats[$assignment->company_id]['assigned_paths']++;
            $companyStats[$assignment->company_id]['lessons_assigned'] += $total;
            $companyStats[$assignment->company_id]['lessons_done'] += $done;

            if ($status === 'Done') {
                $finishedPaths++;
                $companyStats[$assignment->company_id]['finished_paths']++;
            }
        }

        $ratingSum = 0;
        $ratingCount = 0;
        $ratingSkipped = 0;
        $anonymisedRatings = 0;

        $feedback = LessonFeedback::query()
            ->withoutGlobalScopes()
            ->get(['company_id', 'stars', 'skipped', 'anonymised_at']);

        foreach ($feedback as $row) {
            if ($row->skipped || $row->stars === null) {
                $ratingSkipped++;

                continue;
            }

            $ratingSum += $row->stars;
            $ratingCount++;

            if ($row->anonymised_at !== null || $row->company_id === null) {
                $anonymisedRatings++;

                continue;
            }

            if (isset($companyStats[$row->company_id])) {
                $companyStats[$row->company_id]['rating_sum'] += $row->stars;
                $companyStats[$row->company_id]['rating_count']++;
            }
        }

        $audioListenMs = 0;
        $audioRows = AudioSectionProgress::query()
            ->withoutGlobalScopes()
            ->get(['company_id', 'played_ranges']);

        foreach ($audioRows as $row) {
            $played = self::playedMs($row->played_ranges ?? []);
            $audioListenMs += $played;

            if (isset($companyStats[$row->company_id])) {
                $companyStats[$row->company_id]['audio_listen_ms'] += $played;
            }
        }

        $scormTimeMs = 0;
        $scormSessionsTimed = 0;

        foreach (ScormSession::query()->withoutGlobalScopes()->get(['cmi']) as $session) {
            $reported = self::scormTimeMs(is_array($session->cmi) ? $session->cmi : []);

            if ($reported === null || $reported <= 0) {
                continue;
            }

            $scormTimeMs += $reported;
            $scormSessionsTimed++;
        }

        $paid = 0;
        $trial = 0;
        $trialEnded = 0;
        $overdue = 0;
        $seatsPaid = 0;
        $seatsUsed = 0;
        $companyRows = [];
        $newCompanies = [];
        $renewals = [];
        $peopleByCompany = [];
        $people = 0;
        $admins = 0;
        $newSince = Carbon::now()->subDays(30)->startOfDay();
        $renewBy = Carbon::today()->addDays(60);

        $activeMemberships = Membership::query()
            ->withoutGlobalScopes()
            ->where('is_active', true)
            ->get(['company_id', 'role']);

        foreach ($activeMemberships as $membership) {
            $people++;
            $peopleByCompany[$membership->company_id] = ($peopleByCompany[$membership->company_id] ?? 0) + 1;

            if ($membership->role === Membership::ROLE_ADMIN) {
                $admins++;
            }
        }

        foreach ($companies as $company) {
            CompanyBilling::syncTrial($company);
            $billing = CompanyBilling::statusLabel($company);
            $seats = CompanyBilling::seats($company);
            $seatsPaid += $seats['paid'];
            $seatsUsed += $seats['used'];

            if ($company->billing_status === Company::BILLING_CURRENT) {
                $paid++;
            }

            if ($company->billing_status === Company::BILLING_TRIAL) {
                $trial++;
            }

            if ($company->billing_status === Company::BILLING_TRIAL_ENDED) {
                $trialEnded++;
            }

            if ($company->billing_status === Company::BILLING_OVERDUE) {
                $overdue++;
            }

            if ($company->created_at !== null && $company->created_at->gte($newSince)) {
                $newCompanies[] = [
                    'name' => $company->name,
                    'subdomain' => $company->subdomain,
                    'plan_label' => CompanyBilling::planLabel($company),
                    'billing_label' => $billing,
                    'signed_up' => self::dateLabel($company->created_at),
                    'trial_ends' => $company->trial_ends_at === null ? null : self::dateLabel($company->trial_ends_at),
                    'people' => $peopleByCompany[$company->id] ?? 0,
                    'sort' => $company->created_at->timestamp,
                ];
            }

            $renewalDue = $company->renewal_date !== null && $company->renewal_date->lte($renewBy);
            $renewalOpen = in_array($company->billing_status, [Company::BILLING_CURRENT, Company::BILLING_OVERDUE], true);

            if ($renewalOpen && ($company->billing_status === Company::BILLING_OVERDUE || $renewalDue)) {
                $renewals[] = [
                    'name' => $company->name,
                    'subdomain' => $company->subdomain,
                    'plan_label' => CompanyBilling::planLabel($company),
                    'billing_label' => $billing,
                    'renewal_date' => $company->renewal_date === null ? null : self::dateLabel($company->renewal_date),
                    'seats_paid' => $seats['paid'],
                    'seats_used' => $seats['used'],
                    'sort' => $company->renewal_date?->toDateString() ?? '9999-12-31',
                ];
            }

            $stats = $companyStats[$company->id];
            $companyRows[] = [
                'name' => $company->name,
                'subdomain' => $company->subdomain,
                'plan_label' => CompanyBilling::planLabel($company),
                'billing_label' => $billing,
                'learners' => $stats['learners'],
                'assigned_paths' => $stats['assigned_paths'],
                'finished_paths' => $stats['finished_paths'],
                'lesson_completion' => PathProgress::percent($stats['lessons_done'], $stats['lessons_assigned']),
                'rating_average' => $stats['rating_count'] === 0
                    ? null
                    : round($stats['rating_sum'] / $stats['rating_count'], 1),
                'rating_count' => $stats['rating_count'],
                'audio_listen_label' => self::durationLabel($stats['audio_listen_ms']),
                'renewal_date' => $company->renewal_date === null ? null : self::dateLabel($company->renewal_date),
                'using_training' => isset($companiesTraining[$company->id]),
            ];
        }

        usort($companyRows, function (array $left, array $right): int {
            if ($left['using_training'] !== $right['using_training']) {
                return $left['using_training'] ? -1 : 1;
            }

            return strcasecmp($left['name'], $right['name']);
        });

        usort($newCompanies, fn (array $left, array $right): int => $right['sort'] <=> $left['sort']);
        usort($renewals, fn (array $left, array $right): int => $left['sort'] <=> $right['sort']);

        $newCompanies = array_map(function (array $row): array {
            unset($row['sort']);

            return $row;
        }, $newCompanies);
        $renewals = array_map(function (array $row): array {
            unset($row['sort']);

            return $row;
        }, $renewals);

        $companyById = $companies->keyBy('id');
        $paymentRows = [];
        $receivedCents = 0;
        $paymentsPaid = 0;
        $paymentsPending = 0;
        $paymentsFailed = 0;
        $complimentarySeats = 0;

        $payments = Payment::query()
            ->withoutGlobalScopes()
            ->orderByDesc('id')
            ->get();

        foreach ($payments as $payment) {
            $company = $companyById->get($payment->company_id);

            if ($payment->status === Payment::STATUS_PAID) {
                $paymentsPaid++;

                if ($payment->kind !== Payment::KIND_COMPLIMENTARY) {
                    $receivedCents += $payment->amount_cents;
                }
            } elseif ($payment->status === Payment::STATUS_FAILED) {
                $paymentsFailed++;
            } else {
                $paymentsPending++;
            }

            if ($payment->kind === Payment::KIND_COMPLIMENTARY && $payment->status === Payment::STATUS_PAID) {
                $complimentarySeats += $payment->quantity;
            }

            $when = $payment->paid_at ?? $payment->created_at;

            $paymentRows[] = [
                'id' => $payment->id,
                'company' => $company instanceof Company ? $company->name : 'Company',
                'subdomain' => $company instanceof Company ? $company->subdomain : '',
                'kind' => self::paymentKindLabel($payment),
                'status' => self::paymentStatusLabel($payment),
                'amount' => CompanyBilling::money($payment->amount_cents),
                'quantity' => $payment->quantity,
                'reason' => $payment->reason,
                'paid_at' => $when === null ? '' : self::dateTimeLabel($when),
            ];
        }

        return [
            'totals' => [
                'companies' => $companies->count(),
                'companies_training' => count($companiesTraining),
                'companies_paid' => $paid,
                'companies_trial' => $trial,
                'learners' => $memberships->count(),
                'assigned_paths' => $assignedPaths,
                'finished_paths' => $finishedPaths,
                'ready_to_sign' => $statusCounts['Ready to sign'],
                'in_progress' => $statusCounts['In progress'],
                'not_started' => $statusCounts['Not started'],
                'lessons_assigned' => $lessonsAssigned,
                'lessons_done' => $lessonsDone,
                'lesson_completion' => PathProgress::percent($lessonsDone, $lessonsAssigned),
                'path_completion' => PathProgress::percent($finishedPaths, $assignedPaths),
                'rating_average' => $ratingCount === 0 ? null : round($ratingSum / $ratingCount, 1),
                'rating_count' => $ratingCount,
                'rating_skipped' => $ratingSkipped,
                'anonymised_ratings' => $anonymisedRatings,
                'audio_listen_ms' => $audioListenMs,
                'audio_listen_label' => self::durationLabel($audioListenMs),
                'scorm_time_ms' => $scormTimeMs,
                'scorm_time_label' => self::durationLabel($scormTimeMs),
                'scorm_sessions_timed' => $scormSessionsTimed,
            ],
            'finance' => [
                'companies_new' => count($newCompanies),
                'companies_trial_ended' => $trialEnded,
                'companies_overdue' => $overdue,
                'companies_renewing' => count($renewals),
                'people' => $people,
                'admins' => $admins,
                'seats_paid' => $seatsPaid,
                'seats_used' => $seatsUsed,
                'received_cents' => $receivedCents,
                'received_label' => CompanyBilling::money($receivedCents),
                'payments_paid' => $paymentsPaid,
                'payments_pending' => $paymentsPending,
                'payments_failed' => $paymentsFailed,
                'complimentary_seats' => $complimentarySeats,
            ],
            'new_companies' => $newCompanies,
            'renewals' => $renewals,
            'payments' => $paymentRows,
            'status_counts' => [
                ['label' => 'Done', 'value' => $statusCounts['Done']],
                ['label' => 'Ready to sign', 'value' => $statusCounts['Ready to sign']],
                ['label' => 'In progress', 'value' => $statusCounts['In progress']],
                ['label' => 'Not started', 'value' => $statusCounts['Not started']],
            ],
            'completions_by_day' => self::completionsByDay(),
            'modules' => self::moduleStats($completedByAssignment),
            'companies' => $companyRows,
        ];
    }

    /**
     * @return list<list<string|int|float|null>>
     */
    public static function marketingRows(): array
    {
        $overview = self::forPlatform();
        $totals = $overview['totals'];
        $finance = $overview['finance'];

        return [
            ['Companies', $totals['companies']],
            ['Companies using training', $totals['companies_training']],
            ['Paid companies', $totals['companies_paid']],
            ['Trial companies', $totals['companies_trial']],
            ['Active learners', $totals['learners']],
            ['Assigned paths', $totals['assigned_paths']],
            ['Paths finished', $totals['finished_paths']],
            ['Paths ready to sign', $totals['ready_to_sign']],
            ['Paths in progress', $totals['in_progress']],
            ['Paths not started', $totals['not_started']],
            ['Lessons assigned', $totals['lessons_assigned']],
            ['Lessons finished', $totals['lessons_done']],
            ['Lesson completion rate (%)', $totals['lesson_completion']],
            ['Path completion rate (%)', $totals['path_completion']],
            ...self::moduleMarketingRows($overview['modules']),
            ['Average lesson rating', $totals['rating_average']],
            ['Lesson ratings', $totals['rating_count']],
            ['Skipped ratings', $totals['rating_skipped']],
            ['Ratings kept without a company', $totals['anonymised_ratings']],
            ['Audio listen minutes', round($totals['audio_listen_ms'] / 60000, 1)],
            ['SCORM minutes reported', round($totals['scorm_time_ms'] / 60000, 1)],
            ['Companies signed up in the last 30 days', $finance['companies_new']],
            ['Trial ended companies', $finance['companies_trial_ended']],
            ['Overdue companies', $finance['companies_overdue']],
            ['Companies renewing soon', $finance['companies_renewing']],
            ['People', $finance['people']],
            ['Company admins', $finance['admins']],
            ['Paid seats', $finance['seats_paid']],
            ['Seats used', $finance['seats_used']],
            ['Money received (CAD)', number_format($finance['received_cents'] / 100, 2, '.', '')],
            ['Paid payments', $finance['payments_paid']],
            ['Pending payments', $finance['payments_pending']],
            ['Failed payments', $finance['payments_failed']],
            ['Complimentary seats', $finance['complimentary_seats']],
        ];
    }

    private static function paymentKindLabel(Payment $payment): string
    {
        return match ($payment->kind) {
            Payment::KIND_YEARLY => 'Yearly fee',
            Payment::KIND_SEATS => 'Employee seats',
            Payment::KIND_COMPLIMENTARY => 'Complimentary seats',
            default => $payment->kind,
        };
    }

    private static function paymentStatusLabel(Payment $payment): string
    {
        return match ($payment->status) {
            Payment::STATUS_PAID => 'Paid',
            Payment::STATUS_FAILED => 'Failed',
            default => 'Pending',
        };
    }

    private static function dateLabel(\DateTimeInterface $date): string
    {
        return Carbon::parse($date)->timezone((string) config('app.timezone'))->format('j M Y');
    }

    private static function dateTimeLabel(\DateTimeInterface $date): string
    {
        return Carbon::parse($date)->timezone((string) config('app.timezone'))->format('j M Y H:i');
    }

    public static function durationLabel(int $ms): string
    {
        if ($ms <= 0) {
            return 'None yet';
        }

        $minutes = (int) round($ms / 60000);

        if ($minutes < 1) {
            return 'Under 1 min';
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        if ($hours === 0) {
            return $minutes === 1 ? '1 min' : $minutes.' min';
        }

        if ($rest === 0) {
            return $hours === 1 ? '1 hr' : $hours.' hr';
        }

        return $hours.' hr '.$rest.' min';
    }

    /**
     * @param  list<array{title: string, assigned: int, completed: int, completion: int}>  $modules
     * @return list<list<string|int>>
     */
    private static function moduleMarketingRows(array $modules): array
    {
        $rows = [];

        foreach ($modules as $module) {
            $rows[] = ['Module assigned: '.$module['title'], $module['assigned']];
            $rows[] = ['Module completed: '.$module['title'], $module['completed']];
            $rows[] = ['Module completion rate (%): '.$module['title'], $module['completion']];
        }

        return $rows;
    }

    /**
     * @param  array<int, array<int, true>>  $completedByAssignment
     * @return list<array{
     *     key: string,
     *     title: string,
     *     assigned: int,
     *     completed: int,
     *     in_progress: int,
     *     not_started: int,
     *     completion: int,
     *     companies: list<array{name: string, subdomain: string, assigned: int, completed: int, in_progress: int, not_started: int, completion: int}>
     * }>
     */
    private static function moduleStats(array $completedByAssignment): array
    {
        $paths = LearningPath::query()
            ->withoutGlobalScopes()
            ->where('is_starter', true)
            ->get(['id', 'company_id']);

        if ($paths->isEmpty()) {
            return [];
        }

        $pathIds = $paths->pluck('id');
        $companyByPath = $paths->pluck('company_id', 'id');
        $companies = Company::query()
            ->whereIn('id', $paths->pluck('company_id'))
            ->get(['id', 'name', 'subdomain'])
            ->keyBy('id');
        $starterModules = StarterPathModule::query()
            ->orderBy('position')
            ->get(['id', 'title', 'position'])
            ->keyBy('id');

        $modules = LearningPathModule::query()
            ->withoutGlobalScopes()
            ->whereIn('learning_path_id', $pathIds)
            ->orderBy('position')
            ->get(['id', 'company_id', 'learning_path_id', 'starter_path_module_id', 'title', 'position']);

        $lessonsByModule = [];
        $pathLessons = LearningPathLesson::query()
            ->withoutGlobalScopes()
            ->with(['lesson' => fn ($query) => $query->withoutGlobalScopes()])
            ->whereIn('learning_path_id', $pathIds)
            ->whereNotNull('lesson_id')
            ->whereNotNull('learning_path_module_id')
            ->get(['id', 'learning_path_id', 'learning_path_module_id', 'lesson_id']);

        foreach ($pathLessons as $item) {
            $lesson = $item->lesson;

            if ($lesson === null || $lesson->type === Lesson::TYPE_REFERENCE) {
                continue;
            }

            $lessonsByModule[$item->learning_path_module_id][] = [
                'id' => $lesson->id,
                'policy' => $lesson->type === Lesson::TYPE_POLICY,
            ];
        }

        $modulesByPath = $modules->groupBy('learning_path_id');
        $assignments = Assignment::query()
            ->withoutGlobalScopes()
            ->whereIn('learning_path_id', $pathIds)
            ->get(['id', 'company_id', 'learning_path_id']);

        $signedByAssignment = [];
        $startedPolicies = [];
        $signoffs = PolicySignoff::query()
            ->withoutGlobalScopes()
            ->whereIn('assignment_id', $assignments->pluck('id'))
            ->get(['assignment_id', 'lesson_id', 'signed_at', 'reached_end_at']);

        foreach ($signoffs as $signoff) {
            if ($signoff->signed_at !== null) {
                $signedByAssignment[$signoff->assignment_id][$signoff->lesson_id] = true;
            }

            if ($signoff->signed_at !== null || $signoff->reached_end_at !== null) {
                $startedPolicies[$signoff->assignment_id][$signoff->lesson_id] = true;
            }
        }

        $buckets = [];

        foreach ($modules as $module) {
            $key = self::moduleKey($module);
            $starter = $module->starter_path_module_id === null
                ? null
                : $starterModules->get($module->starter_path_module_id);

            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'key' => $key,
                    'title' => $starter?->title ?? $module->title,
                    'position' => $starter?->position ?? $module->position,
                    'assigned' => 0,
                    'completed' => 0,
                    'in_progress' => 0,
                    'not_started' => 0,
                    'companies' => [],
                ];
            }

            $company = $companies->get($module->company_id);

            if ($company instanceof Company && ! isset($buckets[$key]['companies'][$company->id])) {
                $buckets[$key]['companies'][$company->id] = [
                    'name' => $company->name,
                    'subdomain' => $company->subdomain,
                    'assigned' => 0,
                    'completed' => 0,
                    'in_progress' => 0,
                    'not_started' => 0,
                ];
            }
        }

        foreach ($assignments as $assignment) {
            $completedIds = $completedByAssignment[$assignment->id] ?? [];
            $pathModules = $modulesByPath->get($assignment->learning_path_id, collect());

            foreach ($pathModules as $module) {
                $required = $lessonsByModule[$module->id] ?? [];

                if ($required === []) {
                    continue;
                }

                $key = self::moduleKey($module);
                $companyId = (int) ($companyByPath[$assignment->learning_path_id] ?? $assignment->company_id);
                $status = self::moduleStatus(
                    $required,
                    $completedIds,
                    $signedByAssignment[$assignment->id] ?? [],
                    $startedPolicies[$assignment->id] ?? [],
                );

                $buckets[$key]['assigned']++;
                $buckets[$key][$status]++;

                if (isset($buckets[$key]['companies'][$companyId])) {
                    $buckets[$key]['companies'][$companyId]['assigned']++;
                    $buckets[$key]['companies'][$companyId][$status]++;
                }
            }
        }

        $rows = array_values($buckets);
        usort($rows, function (array $left, array $right): int {
            if ($left['position'] !== $right['position']) {
                return $left['position'] <=> $right['position'];
            }

            return strcasecmp($left['title'], $right['title']);
        });

        return array_map(function (array $row): array {
            $companies = array_values($row['companies']);
            usort($companies, fn (array $left, array $right): int => strcasecmp($left['name'], $right['name']));

            return [
                'key' => $row['key'],
                'title' => $row['title'],
                'assigned' => $row['assigned'],
                'completed' => $row['completed'],
                'in_progress' => $row['in_progress'],
                'not_started' => $row['not_started'],
                'completion' => PathProgress::percent($row['completed'], $row['assigned']),
                'companies' => array_map(function (array $company): array {
                    return [
                        'name' => $company['name'],
                        'subdomain' => $company['subdomain'],
                        'assigned' => $company['assigned'],
                        'completed' => $company['completed'],
                        'in_progress' => $company['in_progress'],
                        'not_started' => $company['not_started'],
                        'completion' => PathProgress::percent($company['completed'], $company['assigned']),
                    ];
                }, $companies),
            ];
        }, $rows);
    }

    private static function moduleKey(LearningPathModule $module): string
    {
        if ($module->starter_path_module_id !== null) {
            return 'starter-'.$module->starter_path_module_id;
        }

        return 'title-'.$module->title;
    }

    /**
     * @param  list<array{id: int, policy: bool}>  $required
     * @param  array<int, true>  $completedIds
     * @param  array<int, true>  $signedIds
     * @param  array<int, true>  $startedPolicyIds
     */
    private static function moduleStatus(array $required, array $completedIds, array $signedIds, array $startedPolicyIds): string
    {
        $lessonsDone = true;
        $policiesSigned = true;
        $started = false;

        foreach ($required as $lesson) {
            if ($lesson['policy']) {
                if (! isset($signedIds[$lesson['id']])) {
                    $policiesSigned = false;
                }

                if (isset($signedIds[$lesson['id']]) || isset($startedPolicyIds[$lesson['id']]) || isset($completedIds[$lesson['id']])) {
                    $started = true;
                }

                continue;
            }

            if (isset($completedIds[$lesson['id']])) {
                $started = true;
            } else {
                $lessonsDone = false;
            }
        }

        if ($lessonsDone && $policiesSigned) {
            return 'completed';
        }

        return $started ? 'in_progress' : 'not_started';
    }

    /**
     * @return array<int, list<int>>
     */
    private static function lessonIdsByPath(): array
    {
        $lessonIdsByPath = [];
        $referenceIds = Lesson::query()
            ->withoutGlobalScopes()
            ->where('type', Lesson::TYPE_REFERENCE)
            ->pluck('id')
            ->all();
        $referenceLookup = array_fill_keys($referenceIds, true);

        $items = LearningPathLesson::query()
            ->withoutGlobalScopes()
            ->whereNotNull('lesson_id')
            ->orderBy('position')
            ->get(['learning_path_id', 'lesson_id']);

        foreach ($items as $item) {
            if ($item->lesson_id === null || isset($referenceLookup[$item->lesson_id])) {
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
            ->withoutGlobalScopes()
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
            ->withoutGlobalScopes()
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
     * @param  list<array{0: int, 1: int}>|array<int, mixed>  $ranges
     */
    private static function playedMs(array $ranges): int
    {
        $clean = [];

        foreach ($ranges as $range) {
            if (! is_array($range) || ! isset($range[0], $range[1])) {
                continue;
            }

            $clean[] = [(int) $range[0], (int) $range[1]];
        }

        $played = 0;

        foreach (AudioRanges::merge($clean) as $range) {
            $played += $range[1] - $range[0];
        }

        return $played;
    }

    /**
     * @param  array<string, mixed>  $cmi
     */
    private static function scormTimeMs(array $cmi): ?int
    {
        $iso = $cmi['cmi.total_time'] ?? $cmi['cmi.session_time'] ?? null;

        if (is_string($iso) && $iso !== '') {
            $parsed = self::isoDurationMs($iso);

            if ($parsed !== null) {
                return $parsed;
            }
        }

        $clock = $cmi['cmi.core.total_time'] ?? $cmi['cmi.core.session_time'] ?? null;

        if (is_string($clock) && $clock !== '') {
            return self::clockDurationMs($clock);
        }

        return null;
    }

    private static function isoDurationMs(string $value): ?int
    {
        if (! preg_match('/^PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+(?:\.\d+)?)S)?$/', $value, $matches)) {
            return null;
        }

        $hours = isset($matches[1]) ? (int) $matches[1] : 0;
        $minutes = isset($matches[2]) ? (int) $matches[2] : 0;
        $seconds = isset($matches[3]) ? (float) $matches[3] : 0.0;

        return (int) round((($hours * 3600) + ($minutes * 60) + $seconds) * 1000);
    }

    private static function clockDurationMs(string $value): ?int
    {
        if (! preg_match('/^(\d+):(\d{2}):(\d{2}(?:\.\d+)?)$/', $value, $matches)) {
            return null;
        }

        $hours = (int) $matches[1];
        $minutes = (int) $matches[2];
        $seconds = (float) $matches[3];

        return (int) round((($hours * 3600) + ($minutes * 60) + $seconds) * 1000);
    }
}
