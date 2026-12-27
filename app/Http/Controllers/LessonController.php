<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompleteLessonRequest;
use App\Http\Requests\StoreLessonRequest;
use App\Models\Assignment;
use App\Models\AudioSection;
use App\Models\Certificate;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LessonQuizProgress;
use App\Models\LessonQuizQuestion;
use App\Models\PolicySignoff;
use App\Models\ScormSession;
use App\Models\User;
use App\Support\AudioProgress;
use App\Support\CaptionParser;
use App\Support\CompanyBilling;
use App\Support\CompanyContact;
use App\Support\HtmlSanitizer;
use App\Support\LessonAssignments;
use App\Support\LessonBody;
use App\Support\LessonContinue;
use App\Support\LessonFeedbackRecorder;
use App\Support\LessonFeedbackSummary;
use App\Support\LessonLinks;
use App\Support\LessonRecordedBy;
use App\Support\LessonSequence;
use App\Support\PathProgress;
use App\Support\QuizPayload;
use App\Support\ReferenceHtml;
use App\Support\ScormPackage;
use App\Support\StarterAccess;
use App\Support\SymbolLesson;
use App\Support\TranscriptSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LessonController extends Controller
{
    public function index(Request $request, Company $company): Response
    {
        abort_unless($request->user()?->can('manageTraining', $company), 404);

        $lessons = Lesson::query()
            ->with(['pathLessons.learningPath:id,title'])
            ->orderBy('title')
            ->get();
        $ratings = LessonFeedbackSummary::forLessons($lessons);

        return Inertia::render('companies/lessons/index', [
            'company' => $this->companyPayload($company),
            'lessons' => $lessons
                ->map(fn (Lesson $lesson) => [
                    'id' => $lesson->id,
                    'title' => $lesson->title,
                    'type' => $lesson->type,
                    'provider' => $lesson->provider,
                    'paths' => $lesson->pathLessons
                        ->map(fn ($pathLesson) => $pathLesson->learningPath?->title)
                        ->filter()
                        ->unique()
                        ->sort()
                        ->values()
                        ->all(),
                    'rating_average' => $ratings[$lesson->id]['average'] ?? null,
                    'rating_count' => $ratings[$lesson->id]['count'] ?? 0,
                ]),
            'canUploadScorm' => CompanyBilling::canUploadScorm($company),
            'canCreateAudio' => (bool) $request->user()?->isPlatformOwner(),
        ]);
    }

    public function store(StoreLessonRequest $request, Company $company): RedirectResponse
    {
        $type = $request->validated('type');

        if ($type === Lesson::TYPE_SCORM) {
            return $this->storeScorm($request, $company);
        }

        if (in_array($type, [Lesson::TYPE_AUDIO, Lesson::TYPE_QUIZ, Lesson::TYPE_POLICY], true)) {
            if ($type === Lesson::TYPE_AUDIO) {
                abort_unless($request->user()?->isPlatformOwner(), 404);
            }

            $body = null;

            if ($type === Lesson::TYPE_POLICY) {
                $body = HtmlSanitizer::clean($request->validated('body'));
            }

            $lesson = Lesson::query()->create([
                'company_id' => $company->id,
                'title' => $request->validated('title'),
                'type' => $type,
                'body' => $body,
                'content_version' => 1,
            ]);

            if ($type === Lesson::TYPE_AUDIO) {
                AudioSection::query()->create([
                    'company_id' => $company->id,
                    'lesson_id' => $lesson->id,
                    'position' => 1,
                    'title' => $lesson->title,
                    'phone_needed' => false,
                ]);
            }

            return redirect()->route('companies.lessons.show', [$company, $lesson]);
        }

        $url = $type === Lesson::TYPE_TEXT ? null : $request->validated('url');
        $body = $type === Lesson::TYPE_TEXT ? $this->savedTextBody($request->validated('body')) : null;

        $lesson = Lesson::query()->create([
            'company_id' => $company->id,
            'title' => $request->validated('title'),
            'type' => $type,
            'body' => $body,
            'url' => $url,
            'provider' => $type === Lesson::TYPE_VIDEO ? LessonLinks::videoProvider($url) : null,
        ]);

        return redirect()->route('companies.lessons.show', [$company, $lesson]);
    }

    public function updateBody(Request $request, Company $company, Lesson $lesson): RedirectResponse
    {
        abort_unless($request->user()?->can('manageTraining', $company), 404);
        abort_unless($lesson->company_id === $company->id, 404);
        abort_unless(! $lesson->locked || $lesson->companyCanEditStarterText(), 404);
        abort_unless(in_array($lesson->type, [Lesson::TYPE_TEXT, Lesson::TYPE_POLICY], true), 404);
        abort_if($lesson->locked && $lesson->type !== Lesson::TYPE_TEXT, 404);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:50000'],
            'hide_title' => ['sometimes', 'boolean'],
        ]);

        $body = $lesson->type === Lesson::TYPE_TEXT
            ? $this->savedTextBody($validated['body'])
            : HtmlSanitizer::clean($validated['body']);

        if ($body === null) {
            throw ValidationException::withMessages([
                'body' => 'Add the lesson wording before saving.',
            ]);
        }

        $update = [
            'body' => $body,
            'starter_text_saved' => $lesson->companyCanEditStarterText() ? true : $lesson->starter_text_saved,
        ];

        if ($lesson->type === Lesson::TYPE_TEXT) {
            $htmlTitle = HtmlSanitizer::documentTitle($validated['body']);

            if ($htmlTitle !== null) {
                $update['title'] = $htmlTitle;
            }

            $update['hide_title'] = $request->boolean('hide_title');
        }

        $lesson->update($update);
        $lesson->bumpContentVersion();

        return back();
    }

    public function show(Request $request, Company $company, Lesson $lesson): Response
    {
        abort_unless($lesson->company_id === $company->id, 404);
        abort_unless($this->canView($request, $company, $lesson), 404);

        $user = $request->user();
        $assignments = $this->assignmentsForLesson($user?->id, $lesson);
        $sequenceBlocked = LessonSequence::blocks($request, $company, $lesson);
        $waitingOn = $sequenceBlocked ? $this->waitingOnLesson($request, $assignments, $lesson) : null;
        $completed = $assignments->isNotEmpty()
            && $assignments->every(fn (Assignment $assignment) => LessonProgress::query()
                ->where('assignment_id', $assignment->id)
                ->where('lesson_id', $lesson->id)
                ->where('status', LessonProgress::STATUS_COMPLETED)
                ->exists());

        $certificate = $user
            ? Certificate::query()
                ->where('lesson_id', $lesson->id)
                ->where('user_id', $user->id)
                ->first()
            : null;

        $canManage = (bool) $user?->can('manageTraining', $company);
        $canEditAudio = $lesson->type === Lesson::TYPE_AUDIO && ! $lesson->locked && (bool) $user?->isPlatformOwner();

        if ($canEditAudio && ! AudioSection::query()->where('lesson_id', $lesson->id)->exists()) {
            AudioSection::query()->create([
                'company_id' => $company->id,
                'lesson_id' => $lesson->id,
                'position' => 1,
                'title' => $lesson->title,
                'phone_needed' => false,
            ]);
        }

        return Inertia::render('companies/lessons/show', [
            'company' => $this->companyPayload($company),
            'lesson' => [
                'id' => $lesson->id,
                'title' => $lesson->title,
                'hide_title' => (bool) $lesson->hide_title,
                'type' => $lesson->type,
                'body' => $sequenceBlocked ? null : $lesson->body,
                'body_html' => $sequenceBlocked ? null : $this->shownBodyHtml($lesson, $company),
                'reference_html' => ! $sequenceBlocked && $lesson->type === Lesson::TYPE_REFERENCE
                    ? ReferenceHtml::preview($lesson->body)
                    : null,
                'editor_html' => LessonBody::editorHtml($lesson->body),
                'url' => $sequenceBlocked ? null : $lesson->url,
                'provider' => $sequenceBlocked ? null : $lesson->provider,
                'symbols' => $sequenceBlocked ? null : SymbolLesson::payload($lesson),
            ],
            'canManage' => $canManage,
            'canComplete' => ! $sequenceBlocked
                && $assignments->isNotEmpty()
                && ! StarterAccess::blocksCompletion($company, $lesson)
                && ! in_array($lesson->type, [Lesson::TYPE_SCORM, Lesson::TYPE_AUDIO, Lesson::TYPE_QUIZ, Lesson::TYPE_POLICY, Lesson::TYPE_REFERENCE], true),
            'completed' => $completed,
            'completionLabel' => $completed
                ? LessonRecordedBy::label(
                    LessonProgress::query()
                        ->where('lesson_id', $lesson->id)
                        ->whereIn('assignment_id', $assignments->pluck('id'))
                        ->where('status', LessonProgress::STATUS_COMPLETED)
                        ->value('recorded_by'),
                )
                : null,
            'canUploadCertificate' => $lesson->type === Lesson::TYPE_LINK
                && $assignments->isNotEmpty()
                && $certificate === null,
            'certificate' => $certificate ? [
                'id' => $certificate->id,
                'original_name' => $certificate->original_name,
                'expires_on' => $certificate->expires_on?->toDateString(),
            ] : null,
            'returnPath' => $canManage
                ? $this->managerReturnPath($request, $company, $lesson)
                : $this->returnPath($request, $assignments),
            'lessonPlace' => $canManage ? null : $this->lessonPlace($request, $assignments, $lesson),
            'nextLesson' => $canManage ? null : $this->nextLesson($request, $assignments, $lesson),
            'scorm' => $sequenceBlocked ? null : $this->scormPayload($request, $company, $lesson, $assignments, $user instanceof User ? $user : null),
            'audio' => $sequenceBlocked ? null : $this->audioPayload($request, $company, $lesson, $assignments, $canManage),
            'canEditAudio' => $canEditAudio,
            'locked' => (bool) $lesson->locked,
            'canEditStarterText' => $canManage && $lesson->companyCanEditStarterText(),
            'starterAccess' => StarterAccess::forLesson($company, $lesson),
            'starterBlocked' => StarterAccess::blocksLesson($company, $lesson),
            'sequenceBlocked' => $sequenceBlocked,
            'waitingOn' => $waitingOn,
            'canUpgrade' => (bool) $user?->can('manageTraining', $company),
            'quiz' => $sequenceBlocked ? null : $this->quizPayload($request, $company, $lesson, $assignments, $canManage),
            'policy' => $sequenceBlocked ? null : $this->policyPayload($request, $company, $lesson, $assignments, $canManage, $user instanceof User ? $user : null),
            'policyDetails' => $canManage && $lesson->type === Lesson::TYPE_POLICY ? [
                'owner_name' => $company->owner_name,
                'owner_phone' => $company->owner_phone,
                'safety_rep' => $company->safety_rep,
                'first_aid' => $company->first_aid,
                'policy_date' => $company->policy_date?->toDateString(),
            ] : null,
            'feedback' => $canManage
                ? null
                : LessonFeedbackRecorder::learnerState(
                    LessonContinue::assignmentForRequest($request, $assignments),
                    $lesson,
                    $completed,
                ),
        ]);
    }

    public function complete(CompleteLessonRequest $request, Company $company, Lesson $lesson): RedirectResponse
    {
        abort_unless($lesson->company_id === $company->id, 404);
        abort_unless(! StarterAccess::blocksCompletion($company, $lesson), 404);
        LessonSequence::abortIfBlocked($request, $company, $lesson);
        abort_unless(in_array($lesson->type, [Lesson::TYPE_TEXT, Lesson::TYPE_VIDEO, Lesson::TYPE_LINK], true), 404);

        $assignments = $this->assignmentsForLesson($request->user()?->id, $lesson);
        abort_unless($assignments->isNotEmpty(), 404);

        foreach ($assignments as $assignment) {
            LessonProgress::query()->firstOrCreate(
                [
                    'assignment_id' => $assignment->id,
                    'lesson_id' => $lesson->id,
                ],
                [
                    'company_id' => $company->id,
                    'learning_path_id' => $assignment->learning_path_id,
                    'user_id' => $assignment->user_id,
                    'status' => LessonProgress::STATUS_COMPLETED,
                    'recorded_by' => LessonProgress::RECORDED_BY_EMPLOYEE,
                    'completed_at' => now(),
                ],
            );
        }

        if (SymbolLesson::matches($lesson)) {
            return LessonContinue::afterCurrentLesson($request, $company, $lesson, $assignments);
        }

        return LessonContinue::stayOnLesson($request, $company, $lesson, $assignments);
    }

    private function storeScorm(StoreLessonRequest $request, Company $company): RedirectResponse
    {
        $file = $request->file('package');

        if ($file === null) {
            throw ValidationException::withMessages([
                'package' => 'Upload a SCORM zip package.',
            ]);
        }

        $zipPath = $file->getRealPath();

        if (! is_string($zipPath) || $zipPath === '') {
            throw ValidationException::withMessages([
                'package' => 'Upload a SCORM zip package.',
            ]);
        }

        $info = ScormPackage::inspect($zipPath);

        $lesson = Lesson::query()->create([
            'company_id' => $company->id,
            'title' => $request->validated('title'),
            'type' => Lesson::TYPE_SCORM,
            'body' => null,
            'url' => null,
            'provider' => null,
            'scorm_version' => $info['version'],
            'scorm_launch_path' => $info['launch_path'],
            'scorm_original_name' => $file->getClientOriginalName(),
        ]);

        try {
            $diskPath = ScormPackage::extract($zipPath, $company->id, $lesson->id);
            $lesson->update(['scorm_disk_path' => $diskPath]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->deleteDirectory('scorm/'.$company->id.'/'.$lesson->id);
            $lesson->delete();

            throw $exception;
        }

        return redirect()->route('companies.lessons.show', [$company, $lesson]);
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     * @return array{version: string, launchUrl: string, commitUrl: string, cmi: array<string, string>, learnerId: string, learnerName: string, canTrack: bool}|null
     */
    private function scormPayload(Request $request, Company $company, Lesson $lesson, Collection $assignments, ?User $user): ?array
    {
        if ($lesson->type !== Lesson::TYPE_SCORM || ! is_string($lesson->scorm_launch_path) || $lesson->scorm_launch_path === '') {
            return null;
        }

        $assignment = $assignments->first();
        $session = $assignment
            ? ScormSession::query()
                ->where('assignment_id', $assignment->id)
                ->where('lesson_id', $lesson->id)
                ->first()
            : null;

        $cmi = [];
        $stored = $session?->cmi;

        if (is_array($stored)) {
            foreach ($stored as $key => $value) {
                if (is_string($value)) {
                    $cmi[$key] = $value;
                }
            }
        }

        $launchPath = collect(explode('/', $lesson->scorm_launch_path))
            ->map(fn (string $segment) => rawurlencode($segment))
            ->implode('/');

        return [
            'version' => $lesson->scorm_version === '2004' ? '2004' : '1.2',
            'launchUrl' => url('/companies/'.$company->subdomain.'/lessons/'.$lesson->id.'/scorm/'.$launchPath),
            'commitUrl' => route('companies.lessons.scorm.commit', [$company, $lesson]),
            'cmi' => $cmi,
            'learnerId' => $user === null ? '' : (string) $user->id,
            'learnerName' => $user === null ? 'Learner' : $user->name,
            'canTrack' => $assignments->isNotEmpty(),
        ];
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     * @return array<string, mixed>|null
     */
    private function audioPayload(Request $request, Company $company, Lesson $lesson, Collection $assignments, bool $canManage): ?array
    {
        if ($lesson->type !== Lesson::TYPE_AUDIO || StarterAccess::blocksLesson($company, $lesson)) {
            return null;
        }

        $assignment = $this->assignmentForRequest($request, $assignments);
        $progress = $assignment ? AudioProgress::forAssignment($assignment, $lesson) : collect();
        $sections = AudioSection::query()
            ->where('lesson_id', $lesson->id)
            ->orderBy('position')
            ->get()
            ->map(function (AudioSection $section) use ($company, $lesson, $progress) {
                $row = $progress->get($section->id);

                return [
                    'id' => $section->id,
                    'title' => $section->title,
                    'duration_ms' => $section->duration_ms,
                    'transcript' => $section->transcript,
                    'transcript_html' => TranscriptSanitizer::html($section->transcript),
                    'phone_needed' => $section->phone_needed,
                    'captions_name' => $section->captions_original_name,
                    'captions' => CaptionParser::fromDisk($section->captions_path),
                    'audio_url' => $section->audio_path
                        ? route('companies.lessons.audio.file', [$company, $lesson, $section, 'audio'])
                        : null,
                    'cover_url' => $section->cover_path
                        ? route('companies.lessons.audio.file', [$company, $lesson, $section, 'cover'])
                        : null,
                    'progress' => $row ? [
                        'position_ms' => $row->position_ms,
                        'furthest_ms' => $row->furthest_ms,
                        'transcript_confirmed' => $row->transcript_confirmed_at !== null,
                        'phone_needed_viewed' => $row->phone_needed_viewed_at !== null,
                        'completed' => $row->completed_at !== null,
                    ] : null,
                ];
            })
            ->values();

        return [
            'content_version' => $lesson->content_version,
            'can_track' => $assignment !== null,
            'path_id' => $assignment?->learning_path_id,
            'progress_url' => route('companies.lessons.audio.progress', [$company, $lesson]),
            'transcript_url' => route('companies.lessons.audio.transcript', [$company, $lesson]),
            'viewed_url' => route('companies.lessons.audio.viewed', [$company, $lesson]),
            'sections' => $sections,
            'can_manage_preview' => $canManage,
            'trial_preview' => StarterAccess::previewLimitMs($company, $lesson) === null ? null : [
                'limit_ms' => StarterAccess::PREVIEW_MS,
                'can_upgrade' => $canManage,
                'upgrade_url' => $canManage ? route('companies.subscription.show', $company) : null,
            ],
        ];
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     * @return array<string, mixed>|null
     */
    private function quizPayload(Request $request, Company $company, Lesson $lesson, Collection $assignments, bool $canManage): ?array
    {
        if ($lesson->type !== Lesson::TYPE_QUIZ) {
            return null;
        }

        $assignment = LessonAssignments::fromRequest($request, $assignments);
        $progress = $assignment
            ? LessonQuizProgress::query()
                ->where('assignment_id', $assignment->id)
                ->where('lesson_id', $lesson->id)
                ->first()
            : null;
        $completed = $assignment !== null && LessonProgress::query()
            ->where('assignment_id', $assignment->id)
            ->where('lesson_id', $lesson->id)
            ->where('status', LessonProgress::STATUS_COMPLETED)
            ->exists();

        $questions = LessonQuizQuestion::query()
            ->where('lesson_id', $lesson->id)
            ->orderBy('position')
            ->get()
            ->map(fn (LessonQuizQuestion $question) => QuizPayload::question(
                $question,
                $canManage,
                $question->image_path
                    ? route('companies.lessons.quiz.image', [$company, $lesson, $question])
                    : null,
            ))
            ->values();

        return [
            'can_track' => $assignment !== null,
            'path_id' => $assignment?->learning_path_id,
            'pass_mark' => 80,
            'completed' => $completed,
            'last_score' => $progress?->score,
            'last_passed' => $progress?->passed_at !== null,
            'questions' => $questions,
            'save_url' => route('companies.lessons.quiz.save', [$company, $lesson]),
            'submit_url' => route('companies.lessons.quiz.submit', [$company, $lesson]),
        ];
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     * @return array<string, mixed>|null
     */
    private function policyPayload(
        Request $request,
        Company $company,
        Lesson $lesson,
        Collection $assignments,
        bool $canManage,
        ?User $user,
    ): ?array {
        if ($lesson->type !== Lesson::TYPE_POLICY) {
            return null;
        }

        $assignment = LessonAssignments::fromRequest($request, $assignments);
        $signoff = $assignment
            ? PolicySignoff::query()
                ->where('assignment_id', $assignment->id)
                ->where('lesson_id', $lesson->id)
                ->first()
            : null;

        return [
            'can_track' => $assignment !== null,
            'path_id' => $assignment?->learning_path_id,
            'account_name' => $user?->name,
            'reached_end' => $signoff?->reached_end_at !== null,
            'signed' => $signoff?->signed_at !== null,
            'lesson_done' => $assignment !== null && LessonProgress::query()
                ->where('assignment_id', $assignment->id)
                ->where('lesson_id', $lesson->id)
                ->where('status', LessonProgress::STATUS_COMPLETED)
                ->exists(),
            'signed_name' => $signoff?->signed_name,
            'signed_at' => $signoff?->signed_at
                ? $signoff->signed_at->timezone((string) config('app.timezone'))->format('j M Y H:i')
                : null,
            'signature_url' => $signoff?->signature_path
                ? route('companies.policy-signoffs.signature', [$company, $signoff])
                : null,
            'read_url' => route('companies.lessons.policy.read', [$company, $lesson]),
            'sign_url' => route('companies.lessons.policy.sign', [$company, $lesson]),
            'can_manage' => $canManage,
        ];
    }

    private function shownBodyHtml(Lesson $lesson, Company $company): ?string
    {
        if ($lesson->type === Lesson::TYPE_REFERENCE) {
            return $lesson->body;
        }

        if (! LessonBody::isHtml($lesson->body)) {
            return null;
        }

        if ($lesson->type === Lesson::TYPE_TEXT) {
            return HtmlSanitizer::previewDocument(
                CompanyContact::fill(HtmlSanitizer::clean($lesson->body, true), $company),
            );
        }

        if ($lesson->type === Lesson::TYPE_POLICY) {
            return CompanyContact::fill(HtmlSanitizer::clean($lesson->body), $company);
        }

        return HtmlSanitizer::clean($lesson->body);
    }

    private function savedTextBody(mixed $body): string
    {
        $raw = is_string($body) ? $body : '';
        $clean = LessonBody::isHtml($raw) ? HtmlSanitizer::clean($raw, true) : trim($raw);

        if (! is_string($clean) || $clean === '') {
            throw ValidationException::withMessages([
                'body' => 'Add the lesson wording before saving.',
            ]);
        }

        return $clean;
    }

    private function canView(Request $request, Company $company, Lesson $lesson): bool
    {
        $user = $request->user();

        if ($user === null) {
            return false;
        }

        if ($user->can('manageTraining', $company)) {
            return true;
        }

        return $this->assignmentsForLesson($user->id, $lesson)->isNotEmpty();
    }

    /**
     * @return Collection<int, Assignment>
     */
    private function assignmentsForLesson(?int $userId, Lesson $lesson): Collection
    {
        if ($userId === null) {
            return collect();
        }

        return LessonAssignments::forUser($userId, $lesson);
    }

    /**
     * @return array{id: int, title: string}|null
     */
    private function managerReturnPath(Request $request, Company $company, Lesson $lesson): ?array
    {
        $pathId = $request->integer('path');

        if ($pathId < 1) {
            return null;
        }

        $path = LearningPath::query()
            ->where('company_id', $company->id)
            ->whereKey($pathId)
            ->first();

        if (! $path instanceof LearningPath) {
            return null;
        }

        $inPath = LearningPathLesson::query()
            ->where('learning_path_id', $path->id)
            ->where('lesson_id', $lesson->id)
            ->exists();

        if (! $inPath) {
            return null;
        }

        return [
            'id' => $path->id,
            'title' => $path->title,
        ];
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     * @return array{id: int, title: string}|null
     */
    private function returnPath(Request $request, Collection $assignments): ?array
    {
        $assignment = $this->assignmentForRequest($request, $assignments);

        if ($assignment === null) {
            return null;
        }

        return [
            'id' => $assignment->learning_path_id,
            'title' => $assignment->learningPath->title,
        ];
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     * @return array{number: int, total: int}|null
     */
    private function lessonPlace(Request $request, Collection $assignments, Lesson $lesson): ?array
    {
        $assignment = $this->assignmentForRequest($request, $assignments);

        if ($assignment === null) {
            return null;
        }

        $lessonIds = PathProgress::countableLessonIds($assignment->learning_path_id)->values();

        $index = $lessonIds->search($lesson->id);

        if ($index === false) {
            return null;
        }

        return [
            'number' => $index + 1,
            'total' => $lessonIds->count(),
        ];
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     * @return array{id: int, title: string}|null
     */
    private function nextLesson(Request $request, Collection $assignments, Lesson $lesson): ?array
    {
        $assignment = $this->assignmentForRequest($request, $assignments);

        if ($assignment === null) {
            return null;
        }

        $nextLesson = LessonSequence::nextLesson($assignment, $lesson);

        if ($nextLesson === null) {
            return null;
        }

        return [
            'id' => $nextLesson->id,
            'title' => $nextLesson->title,
        ];
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     * @return array{id: int, title: string}|null
     */
    private function waitingOnLesson(Request $request, Collection $assignments, Lesson $lesson): ?array
    {
        $assignment = $this->assignmentForRequest($request, $assignments);

        if ($assignment === null) {
            return null;
        }

        $waitingOn = LessonSequence::waitingOn($assignment, $lesson);

        if ($waitingOn === null) {
            return null;
        }

        return [
            'id' => $waitingOn->id,
            'title' => $waitingOn->title,
        ];
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     */
    private function assignmentForRequest(Request $request, Collection $assignments): ?Assignment
    {
        if ($assignments->isEmpty()) {
            return null;
        }

        $requestedPathId = $request->integer('path');
        $assignment = $requestedPathId > 0
            ? $assignments->firstWhere('learning_path_id', $requestedPathId)
            : null;

        return $assignment ?? $assignments->first();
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
