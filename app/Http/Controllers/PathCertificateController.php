<?php

namespace App\Http\Controllers;

use App\Http\Requests\SignPathCertificateRequest;
use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\LessonProgress;
use App\Models\PathCertificate;
use App\Support\CurrentAssignment;
use App\Support\HtmlSanitizer;
use App\Support\LessonRecordedBy;
use App\Support\PathCertificateHtml;
use App\Support\PathProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PathCertificateController extends Controller
{
    public function create(Request $request, Company $company, LearningPath $learningPath): Response|RedirectResponse
    {
        abort_unless($learningPath->company_id === $company->id, 404);
        abort_if($learningPath->is_starter, 404);

        $user = $request->user();
        abort_unless($user !== null, 404);

        $assignment = $this->assignmentFor($user->id, $learningPath);
        abort_unless($assignment !== null, 404);

        $existing = PathCertificate::query()->where('assignment_id', $assignment->id)->first();

        if ($existing !== null) {
            return redirect()->route('companies.path-certificates.show', [$company, $existing]);
        }

        $progress = PathProgress::forAssignment($assignment);
        abort_unless($progress['lessons_complete'], 404);
        abort_unless(HtmlSanitizer::hasContent($learningPath->terms_html), 404);

        return Inertia::render('companies/paths/sign', [
            'company' => [
                'name' => $company->name,
                'subdomain' => $company->subdomain,
            ],
            'path' => [
                'id' => $learningPath->id,
                'title' => $learningPath->title,
            ],
            'terms_html' => HtmlSanitizer::clean($learningPath->terms_html),
            'lessons' => $this->lessonSnapshot($assignment),
            'account_name' => $user->name,
        ]);
    }

    public function store(SignPathCertificateRequest $request, Company $company, LearningPath $learningPath): RedirectResponse
    {
        abort_unless($learningPath->company_id === $company->id, 404);
        abort_if($learningPath->is_starter, 404);

        $user = $request->user();
        abort_unless($user !== null, 404);

        $assignment = $this->assignmentFor($user->id, $learningPath);
        abort_unless($assignment !== null, 404);

        $existing = PathCertificate::query()->where('assignment_id', $assignment->id)->first();

        if ($existing !== null) {
            return redirect()->route('companies.path-certificates.show', [$company, $existing]);
        }

        $progress = PathProgress::forAssignment($assignment);
        abort_unless($progress['lessons_complete'], 404);

        $terms = HtmlSanitizer::clean($learningPath->terms_html);
        abort_unless($terms !== null, 404);

        $signedName = trim((string) $request->validated('signed_name'));

        if (mb_strtolower($signedName) !== mb_strtolower(trim($user->name))) {
            throw ValidationException::withMessages([
                'signed_name' => 'Type your full name as it appears on this account.',
            ]);
        }

        $certificate = PathCertificate::query()->create([
            'company_id' => $company->id,
            'assignment_id' => $assignment->id,
            'user_id' => $user->id,
            'learning_path_id' => $learningPath->id,
            'signed_name' => $user->name,
            'signed_at' => now(),
            'terms_html' => $terms,
            'lessons' => $this->lessonSnapshot($assignment),
        ]);

        return redirect()->route('companies.path-certificates.show', [$company, $certificate]);
    }

    public function show(Request $request, Company $company, PathCertificate $pathCertificate): Response
    {
        abort_unless($pathCertificate->company_id === $company->id, 404);

        $user = $request->user();
        $canManage = (bool) $user?->can('manageTraining', $company);
        abort_unless($canManage || $pathCertificate->user_id === $user?->id, 404);

        $pathCertificate->load(['learningPath:id,title', 'user:id,name']);

        return Inertia::render('companies/path-certificates/show', [
            'company' => [
                'name' => $company->name,
                'subdomain' => $company->subdomain,
            ],
            'certificate' => [
                'id' => $pathCertificate->id,
                'path' => $pathCertificate->learningPath->title,
                'signed_name' => $pathCertificate->signed_name,
                'signed_at' => $pathCertificate->signed_at
                    ->timezone((string) config('app.timezone'))
                    ->format('j M Y H:i'),
                'terms_html' => $pathCertificate->terms_html,
                'lessons' => $pathCertificate->lessons,
            ],
            'canManage' => $canManage,
        ]);
    }

    public function download(Request $request, Company $company, PathCertificate $pathCertificate): HttpResponse
    {
        abort_unless($pathCertificate->company_id === $company->id, 404);

        $user = $request->user();
        $canManage = (bool) $user?->can('manageTraining', $company);
        abort_unless($canManage || $pathCertificate->user_id === $user?->id, 404);

        $pathCertificate->load(['learningPath:id,title']);
        $html = PathCertificateHtml::document(
            $pathCertificate,
            $company->name,
            $pathCertificate->learningPath->title,
        );

        $filename = $company->subdomain.'-path-certificate-'.$pathCertificate->id.'.html';

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    private function assignmentFor(int $userId, LearningPath $learningPath): ?Assignment
    {
        return CurrentAssignment::forUserPath($userId, $learningPath->id);
    }

    /**
     * @return list<array{title: string, recorded_by: string|null, completed_at: string|null}>
     */
    private function lessonSnapshot(Assignment $assignment): array
    {
        $progress = LessonProgress::query()
            ->where('assignment_id', $assignment->id)
            ->where('status', LessonProgress::STATUS_COMPLETED)
            ->get()
            ->keyBy('lesson_id');

        $rows = LearningPathLesson::query()
            ->with('lesson:id,title,type')
            ->where('learning_path_id', $assignment->learning_path_id)
            ->whereNotNull('lesson_id')
            ->orderBy('position')
            ->get()
            ->filter(fn (LearningPathLesson $item) => $item->lesson?->countsTowardProgress() === true)
            ->map(function (LearningPathLesson $item) use ($progress) {
                $lesson = $item->lesson;
                abort_unless($lesson !== null, 404);

                $completion = $progress->get($item->lesson_id);
                $recorded = LessonRecordedBy::label($completion?->recorded_by);

                return [
                    'title' => $lesson->title,
                    'recorded_by' => $recorded,
                    'completed_at' => $completion?->completed_at
                        ? $completion->completed_at->timezone((string) config('app.timezone'))->format('j M Y H:i')
                        : null,
                ];
            })
            ->values()
            ->all();

        return array_values($rows);
    }
}
