<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReorderPathLessonsRequest;
use App\Http\Requests\StoreAssignmentRequest;
use App\Http\Requests\StoreLearningPathRequest;
use App\Http\Requests\StorePathLessonRequest;
use App\Http\Requests\StorePathMarkerRequest;
use App\Http\Requests\UpdatePathHeadingRequest;
use App\Http\Requests\UpdatePathTermsRequest;
use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\LearningPathModule;
use App\Models\LearningPathPart;
use App\Models\Lesson;
use App\Models\Membership;
use App\Models\PathCertificate;
use App\Support\CompanyBilling;
use App\Support\CurrentAssignment;
use App\Support\HtmlSanitizer;
use App\Support\LessonSequence;
use App\Support\PathEnrolment;
use App\Support\PathItems;
use App\Support\PathProgress;
use App\Support\StarterPathOutline;
use App\Support\StarterPathSync;
use App\Support\TrainingMessenger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LearningPathController extends Controller
{
    public function index(Request $request, Company $company): Response
    {
        $user = $request->user();
        $canManage = (bool) $user?->can('manageTraining', $company);

        $assignments = CurrentAssignment::currents(
            Assignment::query()
                ->where('user_id', $user?->id)
                ->get(),
        )->keyBy('learning_path_id');

        $paths = $canManage
            ? LearningPath::query()->orderBy('title')->get()
            : LearningPath::query()
                ->whereIn('id', $assignments->keys())
                ->orderBy('title')
                ->get();

        return Inertia::render('companies/paths/index', [
            'company' => $this->companyPayload($company),
            'canManage' => $canManage,
            'paths' => $paths->map(function (LearningPath $path) use ($assignments, $canManage) {
                $assignment = $assignments->get($path->id);
                $progress = $assignment ? PathProgress::forAssignment($assignment) : null;

                return [
                    'id' => $path->id,
                    'title' => ! $canManage && $assignment && $assignment->repeat_number > 1
                        ? $path->title.' retake'
                        : $path->title,
                    'deadline_days' => $path->deadline_days,
                    'due_date' => $assignment?->due_date?->toDateString(),
                    'lessons' => PathProgress::countableLessonIds($path->id)->count(),
                    'progress' => $progress['label'] ?? null,
                    'status' => $progress['status'] ?? null,
                    'done' => $progress['done'] ?? null,
                    'total' => $progress['total'] ?? null,
                    'percent' => $progress['percent'] ?? null,
                ];
            }),
        ]);
    }

    public function store(StoreLearningPathRequest $request, Company $company): RedirectResponse
    {
        $path = LearningPath::query()->create([
            'company_id' => $company->id,
            'title' => $request->validated('title'),
            'deadline_days' => $request->validated('deadline_days'),
        ]);

        return redirect()->route('companies.paths.show', [$company, $path]);
    }

    public function show(Request $request, Company $company, LearningPath $learningPath): Response
    {
        abort_unless($learningPath->company_id === $company->id, 404);

        $user = $request->user();
        $canManage = (bool) $user?->can('manageTraining', $company);
        $assignment = $user
            ? CurrentAssignment::forUserPath($user->id, $learningPath->id)
            : null;

        abort_unless($canManage || $assignment !== null, 404);

        $lessons = $learningPath->pathLessons()->with('lesson')->get();
        $completedIds = $assignment ? PathProgress::completedLessonIds($assignment) : collect();
        $progress = $assignment ? PathProgress::forAssignment($assignment) : null;

        return Inertia::render('companies/paths/show', [
            'company' => $this->companyPayload($company),
            'canManage' => $canManage,
            'canAssign' => $canManage && CompanyBilling::canAssign($company),
            'path' => [
                'id' => $learningPath->id,
                'title' => $learningPath->title,
                'deadline_days' => $learningPath->deadline_days,
                'terms_html' => $canManage ? ($learningPath->terms_html ?? '') : null,
                'has_terms' => HtmlSanitizer::hasContent($learningPath->terms_html),
                'is_starter' => (bool) $learningPath->is_starter,
                'starter_access' => $learningPath->is_starter ? CompanyBilling::starterAccess($company) : 'full',
            ],
            'progress' => $progress,
            'pathCertificateId' => $assignment
                ? PathCertificate::query()->where('assignment_id', $assignment->id)->value('id')
                : null,
            'lessons' => $assignment
                ? LessonSequence::withOpen(PathItems::payload($lessons, $completedIds), $learningPath, $completedIds)
                : PathItems::payload($lessons, $completedIds),
            'modules' => $learningPath->is_starter
                ? StarterPathOutline::companyModules(
                    $learningPath,
                    $completedIds,
                    $assignment ? StarterPathOutline::signedPolicyLessonIds($assignment) : collect(),
                )
                : [],
            'availableLessons' => $canManage
                ? Lesson::query()
                    ->where('type', '!=', Lesson::TYPE_REFERENCE)
                    ->whereNotIn('id', $lessons->pluck('lesson_id')->filter())
                    ->orderBy('title')
                    ->get(['id', 'title', 'type'])
                : [],
            'people' => $canManage
                ? Membership::query()
                    ->with('user:id,name,email')
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->get()
                    ->map(fn (Membership $membership) => [
                        'id' => $membership->user_id,
                        'name' => $membership->user->name,
                        'email' => $membership->user->email,
                    ])
                : [],
            'assignments' => $canManage
                ? $learningPath->assignments()->with(['user:id,name,email', 'pathCertificate:id,assignment_id'])->orderBy('id')->get()
                    ->map(function (Assignment $assignment) {
                        $progress = PathProgress::forAssignment($assignment);

                        return [
                            'id' => $assignment->id,
                            'name' => $assignment->user->name,
                            'email' => $assignment->user->email,
                            'repeat_number' => $assignment->repeat_number,
                            'due_date' => $assignment->due_date?->toDateString(),
                            'progress' => $progress['label'],
                            'status' => $progress['status'],
                            'finished' => $progress['status'] === 'Done',
                            'done' => $progress['done'],
                            'path_certificate_id' => $assignment->pathCertificate?->id,
                        ];
                    })
                : [],
        ]);
    }

    public function addLesson(StorePathLessonRequest $request, Company $company, LearningPath $learningPath): RedirectResponse
    {
        abort_unless($learningPath->company_id === $company->id, 404);

        $lessonId = (int) $request->validated('lesson_id');
        $requestedPosition = $request->validated('position');
        $moduleId = null;
        $partId = null;

        if ($learningPath->is_starter) {
            [$moduleId, $partId] = $this->starterPlacement($learningPath, $request);
        }

        $this->insertPathItem($company, $learningPath, [
            'lesson_id' => $lessonId,
            'kind' => LearningPathLesson::KIND_LESSON,
            'title' => null,
            'learning_path_module_id' => $moduleId,
            'learning_path_part_id' => $partId,
        ], $learningPath->is_starter ? null : $requestedPosition);

        if ($learningPath->is_starter) {
            StarterPathOutline::renumberCompany($learningPath);
        }

        $lesson = Lesson::query()->whereKey($lessonId)->first();

        if ($lesson?->starter_lesson_id !== null) {
            StarterPathSync::forgetRemoval($company, $lesson->starter_lesson_id);
        }

        PathCertificate::query()
            ->where('learning_path_id', $learningPath->id)
            ->delete();

        return redirect()->route('companies.lessons.show', [
            'company' => $company,
            'lesson' => $lessonId,
            'path' => $learningPath->id,
        ]);
    }

    public function updateTerms(UpdatePathTermsRequest $request, Company $company, LearningPath $learningPath): RedirectResponse
    {
        abort_unless($learningPath->company_id === $company->id, 404);
        abort_if($learningPath->is_starter, 404);

        $learningPath->forceFill([
            'terms_html' => HtmlSanitizer::clean($request->validated('terms_html')),
        ])->save();

        return back();
    }

    public function reorderLessons(ReorderPathLessonsRequest $request, Company $company, LearningPath $learningPath): RedirectResponse
    {
        abort_unless($learningPath->company_id === $company->id, 404);

        /** @var list<int> $itemIds */
        $itemIds = array_values(array_map(
            fn (mixed $id): int => (int) $id,
            $request->validated('item_ids'),
        ));

        if ($learningPath->is_starter) {
            $this->reorderStarterGroup($request, $learningPath, $itemIds);

            return back();
        }

        DB::transaction(function () use ($learningPath, $itemIds): void {
            $pathLessons = $learningPath->pathLessons()->get()->keyBy('id');

            foreach ($itemIds as $index => $itemId) {
                $pathLesson = $pathLessons->get($itemId);
                abort_unless($pathLesson instanceof LearningPathLesson, 404);
                $pathLesson->forceFill(['position' => 20000 + $index])->save();
            }

            foreach ($itemIds as $index => $itemId) {
                $pathLesson = $pathLessons->get($itemId);
                abort_unless($pathLesson instanceof LearningPathLesson, 404);
                $pathLesson->forceFill(['position' => $index + 1])->save();
            }
        });

        return back();
    }

    public function addMarker(StorePathMarkerRequest $request, Company $company, LearningPath $learningPath): RedirectResponse
    {
        abort_unless($learningPath->company_id === $company->id, 404);
        abort_if($learningPath->is_starter, 404);

        $kind = (string) $request->validated('kind');
        $title = LearningPathLesson::isTitleMarker($kind)
            ? trim((string) $request->validated('title'))
            : null;

        $this->insertPathItem($company, $learningPath, [
            'lesson_id' => null,
            'kind' => $kind,
            'title' => $title,
        ], $request->validated('position'));

        return back();
    }

    public function updateHeading(UpdatePathHeadingRequest $request, Company $company, LearningPath $learningPath, LearningPathLesson $pathLesson): RedirectResponse
    {
        abort_unless($learningPath->company_id === $company->id, 404);
        abort_unless($pathLesson->learning_path_id === $learningPath->id, 404);
        abort_unless(LearningPathLesson::isTitleMarker($pathLesson->kind), 404);
        abort_unless($pathLesson->starter_path_item_id === null, 404);
        abort_if($learningPath->is_starter, 404);

        $pathLesson->forceFill([
            'title' => trim((string) $request->validated('title')),
        ])->save();

        return back();
    }

    public function removeMarker(Request $request, Company $company, LearningPath $learningPath, LearningPathLesson $pathLesson): RedirectResponse
    {
        abort_unless($request->user()?->can('manageTraining', $company), 404);
        abort_unless($learningPath->company_id === $company->id, 404);
        abort_unless($pathLesson->learning_path_id === $learningPath->id, 404);
        abort_unless(! $pathLesson->isLesson(), 404);
        abort_if($learningPath->is_starter, 404);

        DB::transaction(function () use ($company, $learningPath, $pathLesson): void {
            StarterPathSync::rememberRemoval($company, $pathLesson);
            $pathLesson->delete();

            foreach ($learningPath->pathLessons()->get() as $index => $item) {
                $item->forceFill(['position' => $index + 1])->save();
            }
        });

        return back();
    }

    /**
     * @param  array{lesson_id: int|null, kind: string, title: string|null, learning_path_module_id?: int|null, learning_path_part_id?: int|null}  $attributes
     */
    private function insertPathItem(Company $company, LearningPath $learningPath, array $attributes, mixed $requestedPosition): void
    {
        DB::transaction(function () use ($company, $learningPath, $attributes, $requestedPosition): void {
            $pathLessons = $learningPath->pathLessons()->lockForUpdate()->get();
            $count = $pathLessons->count();
            $position = $requestedPosition === null ? $count + 1 : (int) $requestedPosition;

            if ($position < 1 || $position > $count + 1) {
                throw ValidationException::withMessages([
                    'position' => 'Choose a place in this path.',
                ]);
            }

            foreach ($pathLessons as $index => $pathLesson) {
                $pathLesson->forceFill(['position' => 20000 + $index])->save();
            }

            $created = LearningPathLesson::query()->create([
                'company_id' => $company->id,
                'learning_path_id' => $learningPath->id,
                'lesson_id' => $attributes['lesson_id'],
                'learning_path_module_id' => $attributes['learning_path_module_id'] ?? null,
                'learning_path_part_id' => $attributes['learning_path_part_id'] ?? null,
                'kind' => $attributes['kind'],
                'title' => $attributes['title'],
                'position' => 20000 + $count,
            ]);

            $orderedIds = $pathLessons->pluck('id')->all();
            array_splice($orderedIds, $position - 1, 0, [$created->id]);

            $savedItems = $learningPath->pathLessons()->get()->keyBy('id');

            foreach ($orderedIds as $index => $orderedId) {
                $pathItem = $savedItems->get($orderedId);
                abort_unless($pathItem instanceof LearningPathLesson, 404);
                $pathItem->forceFill(['position' => $index + 1])->save();
            }
        });
    }

    public function removeLesson(Request $request, Company $company, LearningPath $learningPath, LearningPathLesson $pathLesson): RedirectResponse
    {
        abort_unless($request->user()?->can('manageTraining', $company), 404);
        abort_unless($learningPath->company_id === $company->id, 404);
        abort_unless($learningPath->is_starter, 404);
        abort_unless($pathLesson->learning_path_id === $learningPath->id, 404);
        abort_unless($pathLesson->isLesson(), 404);
        abort_if($pathLesson->lesson?->type === Lesson::TYPE_REFERENCE, 404);

        DB::transaction(function () use ($company, $learningPath, $pathLesson): void {
            StarterPathSync::rememberRemoval($company, $pathLesson);
            $pathLesson->delete();

            if ($learningPath->is_starter) {
                StarterPathOutline::renumberCompany($learningPath);
            } else {
                foreach ($learningPath->pathLessons()->get() as $index => $item) {
                    $item->forceFill(['position' => $index + 1])->save();
                }
            }
        });

        PathCertificate::query()
            ->where('learning_path_id', $learningPath->id)
            ->delete();

        return back();
    }

    public function assign(StoreAssignmentRequest $request, Company $company, LearningPath $learningPath, TrainingMessenger $messenger): RedirectResponse
    {
        abort_unless($learningPath->company_id === $company->id, 404);

        $dueDate = $request->validated('due_date');

        if ($dueDate === null && $learningPath->deadline_days !== null) {
            $dueDate = now()->addDays($learningPath->deadline_days)->toDateString();
        }

        PathEnrolment::assign(
            $company,
            $learningPath,
            (int) $request->validated('user_id'),
            $request->user(),
            $dueDate,
            $messenger,
            'user_id',
        );

        return back();
    }

    /**
     * @param  list<int>  $itemIds
     */
    private function reorderStarterGroup(Request $request, LearningPath $learningPath, array $itemIds): void
    {
        $moduleId = (int) $request->input('module_id');
        $partId = $request->filled('part_id') ? (int) $request->input('part_id') : null;

        DB::transaction(function () use ($learningPath, $itemIds, $moduleId, $partId): void {
            $pathLessons = $learningPath->pathLessons()
                ->with('lesson')
                ->where('learning_path_module_id', $moduleId)
                ->where('learning_path_part_id', $partId)
                ->get()
                ->keyBy('id');

            foreach ($itemIds as $index => $itemId) {
                $pathLesson = $pathLessons->get($itemId);
                abort_unless($pathLesson instanceof LearningPathLesson, 404);
                $pathLesson->forceFill(['position' => 20000 + $index])->save();
            }

            foreach ($itemIds as $index => $itemId) {
                $pathLesson = $pathLessons->get($itemId);
                abort_unless($pathLesson instanceof LearningPathLesson, 404);
                $pathLesson->forceFill(['position' => StarterPathOutline::GROUP_REORDER_POSITION + $index])->save();
            }

            StarterPathOutline::renumberCompany($learningPath);
        });
    }

    /**
     * @return array{0: int, 1: int|null}
     */
    private function starterPlacement(LearningPath $learningPath, StorePathLessonRequest $request): array
    {
        $moduleId = (int) $request->input('module_id');
        $partId = $request->filled('part_id') ? (int) $request->input('part_id') : null;

        $module = LearningPathModule::query()
            ->where('learning_path_id', $learningPath->id)
            ->whereKey($moduleId)
            ->first();

        if (! $module instanceof LearningPathModule) {
            throw ValidationException::withMessages([
                'module_id' => 'Choose a module for this lesson.',
            ]);
        }

        if ($partId !== null) {
            $part = LearningPathPart::query()
                ->where('learning_path_module_id', $module->id)
                ->whereKey($partId)
                ->first();

            if (! $part instanceof LearningPathPart) {
                throw ValidationException::withMessages([
                    'part_id' => 'Choose a part in this module.',
                ]);
            }
        }

        return [$module->id, $partId];
    }

    /**
     * @return array{name: string, subdomain: string}
     */
    private function companyPayload(Company $company): array
    {
        return [
            'name' => $company->name,
            'subdomain' => $company->subdomain,
        ];
    }
}
