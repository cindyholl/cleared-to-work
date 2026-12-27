<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCompanyRequest;
use App\Http\Requests\StorePersonAssignmentRequest;
use App\Http\Requests\UpdateMembershipStatusRequest;
use App\Models\Assignment;
use App\Models\Company;
use App\Models\Invitation;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Membership;
use App\Support\CompanyBilling;
use App\Support\CompanyDashboard;
use App\Support\CurrentAssignment;
use App\Support\LessonSequence;
use App\Support\PathEnrolment;
use App\Support\PathItems;
use App\Support\PathProgress;
use App\Support\PersonRecords;
use App\Support\StarterPathOutline;
use App\Support\StarterPathSync;
use App\Support\TrainingMessenger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('companies/index', [
            'companies' => $user->accessibleCompanies()->map(function (Company $company) use ($user) {
                $row = [
                    'name' => $company->name,
                    'subdomain' => $company->subdomain,
                    'status' => $company->status,
                ];

                if ($user->isPlatformOwner()) {
                    $row['billing'] = CompanyBilling::summary($company);
                }

                return $row;
            }),
            'canCreate' => $user->isPlatformOwner(),
        ]);
    }

    public function store(StoreCompanyRequest $request): RedirectResponse
    {
        $company = Company::query()->create([
            ...$request->safe()->only(['name', 'subdomain', 'contact_email']),
            'status' => 'active',
            'plan' => Company::PLAN_STANDARD,
            'billing_status' => Company::BILLING_NOT_STARTED,
            'paid_seats' => 0,
        ]);

        StarterPathSync::copyToNewCompany($company);

        return redirect()->route('companies.show', $company);
    }

    public function show(Request $request, Company $company): Response
    {
        $this->authorize('view', $company);

        $user = $request->user();
        $canManageTraining = $user?->can('manageTraining', $company) ?? false;

        return Inertia::render('companies/show', [
            'company' => [
                'name' => $company->name,
                'subdomain' => $company->subdomain,
                'status' => $company->status,
                'contact_email' => $company->contact_email,
                'logo_url' => $company->logo ? route('companies.logo', $company) : null,
                'colour' => $company->colour,
            ],
            'canManageTraining' => $canManageTraining,
            'canManagePlan' => (bool) $user?->isPlatformOwner(),
            'billing' => $canManageTraining ? CompanyBilling::summary($company) : null,
            'dashboard' => $canManageTraining ? CompanyDashboard::forCompany($company) : null,
            'canDownloadProof' => Assignment::query()
                ->where('user_id', $user?->id)
                ->get()
                ->contains(fn (Assignment $assignment) => PathProgress::forAssignment($assignment)['status'] === 'Done'),
            'assignedPaths' => CurrentAssignment::currents(
                Assignment::query()
                    ->with(['learningPath.pathLessons.lesson'])
                    ->where('user_id', $user?->id)
                    ->orderByDesc('id')
                    ->get(),
            )
                ->map(function (Assignment $assignment) {
                    $progress = PathProgress::forAssignment($assignment);
                    $completedIds = PathProgress::completedLessonIds($assignment);
                    $lessons = LessonSequence::withOpen(
                        PathItems::payload($assignment->learningPath->pathLessons, $completedIds),
                        $assignment->learningPath,
                        $completedIds,
                    );
                    $modules = $assignment->learningPath->is_starter
                        ? StarterPathOutline::companyModules(
                            $assignment->learningPath,
                            $completedIds,
                            StarterPathOutline::signedPolicyLessonIds($assignment),
                        )
                        : [];
                    $nextLesson = collect($lessons)->first(
                        fn (array $item) => $item['kind'] === 'lesson' && $item['done'] === false && ($item['open'] ?? true),
                    );

                    return [
                        'id' => $assignment->learning_path_id,
                        'title' => $assignment->repeat_number > 1
                            ? $assignment->learningPath->title.' retake'
                            : $assignment->learningPath->title,
                        'due_date' => $assignment->due_date?->toDateString(),
                        'progress' => $progress['label'],
                        'status' => $progress['status'],
                        'done' => $progress['done'],
                        'total' => $progress['total'],
                        'percent' => $progress['percent'],
                        'lessons' => $lessons,
                        'modules' => $modules,
                        'is_starter' => (bool) $assignment->learningPath->is_starter,
                        'next_lesson' => $nextLesson === null ? null : [
                            'id' => $nextLesson['lesson_id'],
                            'title' => $nextLesson['title'],
                            'type' => $nextLesson['type'],
                            'done' => false,
                        ],
                    ];
                })
                ->sortBy(fn (array $path) => $path['status'] === 'Done' ? 1 : 0)
                ->values(),
        ]);
    }

    public function people(Request $request, Company $company): Response
    {
        $user = $request->user();
        abort_unless($user !== null && $user->can('manageTraining', $company), 404);

        $canInvite = $user->can('invite', $company);

        return Inertia::render('companies/people', [
            'company' => [
                'name' => $company->name,
                'subdomain' => $company->subdomain,
            ],
            'people' => $company->memberships()
                ->with('user:id,name,email,is_platform_owner')
                ->orderBy('role')
                ->orderBy('id')
                ->get()
                ->map(function (Membership $membership) use ($request, $company) {
                    $canManage = $this->canChangeStatus($request, $company, $membership);

                    return [
                        'id' => $membership->id,
                        'name' => $membership->user->name,
                        'email' => $membership->user->email,
                        'role' => $membership->role,
                        'is_active' => $membership->is_active,
                        'can_edit' => $canManage,
                        'can_archive' => $canManage && $membership->is_active,
                        'can_restore' => $canManage && ! $membership->is_active,
                        'can_remove' => $canManage && ! PersonRecords::exist($membership),
                    ];
                }),
            'canInvite' => $canInvite,
            'canInviteAdmin' => $user->isPlatformOwner(),
            'billing' => CompanyBilling::summary($company),
            'invitePaths' => $canInvite
                ? $company->learningPaths()
                    ->orderBy('title')
                    ->get(['id', 'title'])
                    ->map(fn ($path) => [
                        'id' => $path->id,
                        'title' => $path->title,
                    ])
                : [],
            'invitations' => $canInvite
                ? $company->invitations()
                    ->with('learningPath:id,title')
                    ->pending()
                    ->orderByDesc('id')
                    ->get()
                    ->map(fn (Invitation $invitation) => [
                        'id' => $invitation->id,
                        'name' => $invitation->name,
                        'email' => $invitation->email,
                        'role' => $invitation->role,
                        'path' => $invitation->learningPath?->title,
                        'expires_at' => $invitation->expires_at->toFormattedDateString(),
                    ])
                : [],
        ]);
    }

    public function person(Request $request, Company $company, Membership $membership): Response
    {
        $this->authorize('view', $company);

        abort_unless($membership->company_id === $company->id, 404);

        $user = $request->user();
        $canManageTraining = (bool) $user?->can('manageTraining', $company);
        abort_unless($canManageTraining || $membership->user_id === $user?->id, 404);

        $membership->load('user:id,name,email,is_platform_owner');

        return Inertia::render('companies/person', [
            'company' => [
                'name' => $company->name,
                'subdomain' => $company->subdomain,
            ],
            'person' => [
                'id' => $membership->id,
                'name' => $membership->user->name,
                'email' => $membership->user->email,
                'mobile' => $membership->mobile,
                'role' => $membership->role,
                'is_active' => $membership->is_active,
            ],
            'canDeactivate' => $this->canChangeStatus($request, $company, $membership) && $membership->is_active,
            'canReactivate' => $this->canChangeStatus($request, $company, $membership) && ! $membership->is_active,
            'canEdit' => $this->canChangeStatus($request, $company, $membership),
            'canSetPassword' => $this->canChangeStatus($request, $company, $membership),
            'canSendPasswordReset' => $this->canChangeStatus($request, $company, $membership),
            'canRemove' => $this->canChangeStatus($request, $company, $membership) && ! PersonRecords::exist($membership),
            'hasTrainingRecords' => PersonRecords::exist($membership),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'canCorrectEmail' => $user->isPlatformOwner(),
            'canResetProgress' => $canManageTraining,
            'canMarkLessonsDone' => $user->isPlatformOwner(),
            'canAssign' => $canManageTraining && CompanyBilling::canAssign($company),
            'enrolPaths' => $canManageTraining
                ? $this->enrolPaths($membership)
                : [],
            'assignments' => $canManageTraining
                ? Assignment::query()
                    ->with('learningPath:id,title,is_starter')
                    ->where('user_id', $membership->user_id)
                    ->orderByDesc('id')
                    ->get()
                    ->map(function (Assignment $assignment) {
                        $progress = PathProgress::forAssignment($assignment);
                        $completedIds = PathProgress::completedLessonIds($assignment);

                        return [
                            'id' => $assignment->id,
                            'learning_path_id' => $assignment->learning_path_id,
                            'title' => $assignment->learningPath->title,
                            'repeat_number' => $assignment->repeat_number,
                            'due_date' => $assignment->due_date?->toDateString(),
                            'progress' => $progress['label'],
                            'status' => $progress['status'],
                            'done' => $progress['done'],
                            'modules' => StarterPathOutline::trackingModules($assignment),
                            'lessons' => LearningPathLesson::query()
                                ->with('lesson:id,title,type')
                                ->where('learning_path_id', $assignment->learning_path_id)
                                ->whereNotNull('lesson_id')
                                ->orderBy('position')
                                ->get()
                                ->filter(fn (LearningPathLesson $item) => $item->lesson?->countsTowardProgress() === true)
                                ->map(fn (LearningPathLesson $item) => [
                                    'id' => $item->lesson->id,
                                    'title' => $item->lesson->title,
                                    'type' => $item->lesson->type,
                                    'done' => $completedIds->contains($item->lesson->id),
                                ])
                                ->values(),
                        ];
                    })
                : [],
        ]);
    }

    public function enrol(StorePersonAssignmentRequest $request, Company $company, Membership $membership, TrainingMessenger $messenger): RedirectResponse
    {
        abort_unless($membership->company_id === $company->id, 404);

        $path = LearningPath::query()
            ->where('company_id', $company->id)
            ->whereKey((int) $request->validated('learning_path_id'))
            ->firstOrFail();

        $membership->load('user:id,name');

        PathEnrolment::assign(
            $company,
            $path,
            $membership->user_id,
            $request->user(),
            $request->validated('due_date'),
            $messenger,
        );

        return back()->with('personNotice', $path->title.' is assigned to '.$membership->user->name.'.');
    }

    public function deactivate(UpdateMembershipStatusRequest $request, Company $company, Membership $membership): RedirectResponse
    {
        abort_unless($membership->company_id === $company->id, 404);

        $membership->forceFill(['is_active' => false])->save();

        return back();
    }

    public function reactivate(UpdateMembershipStatusRequest $request, Company $company, Membership $membership): RedirectResponse
    {
        abort_unless($membership->company_id === $company->id, 404);

        $membership->forceFill(['is_active' => true])->save();

        return back();
    }

    /**
     * @return list<array{id: int, title: string, again: bool}>
     */
    private function enrolPaths(Membership $membership): array
    {
        $paths = LearningPath::query()
            ->orderBy('title')
            ->get(['id', 'title']);

        $options = [];

        foreach ($paths as $path) {
            $hasLesson = LearningPathLesson::query()
                ->where('learning_path_id', $path->id)
                ->whereNotNull('lesson_id')
                ->exists();

            if (! $hasLesson) {
                continue;
            }

            $latest = CurrentAssignment::latest($membership->user_id, $path->id);
            $finished = $latest !== null && PathProgress::forAssignment($latest)['status'] === 'Done';

            if ($latest !== null && ! $finished) {
                continue;
            }

            $options[] = [
                'id' => $path->id,
                'title' => $path->title,
                'again' => $finished,
            ];
        }

        return $options;
    }

    private function canChangeStatus(Request $request, Company $company, Membership $membership): bool
    {
        $user = $request->user();

        if ($user === null || ! $user->can('manageTraining', $company)) {
            return false;
        }

        if ($membership->user_id === $user->id) {
            return false;
        }

        $membership->loadMissing('user');

        if ($membership->user->isPlatformOwner()) {
            return false;
        }

        if ($user->isPlatformOwner()) {
            return true;
        }

        return $membership->role === Membership::ROLE_EMPLOYEE;
    }
}
