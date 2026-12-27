<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Certificate;
use App\Models\Company;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Membership;
use App\Models\PathCertificate;
use App\Models\PolicySignoff;
use App\Models\ScormSession;
use App\Models\User;
use App\Support\LessonRecordedBy;
use App\Support\PathCertificateHtml;
use App\Support\PathProgress;
use App\Support\StarterPathOutline;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class RecordsController extends Controller
{
    public function index(Request $request, Company $company): Response
    {
        abort_unless($request->user()?->can('manageTraining', $company), 404);

        $rows = $this->assignmentRows();
        $certificateCount = PathCertificate::query()->count();

        return Inertia::render('companies/records/index', [
            'company' => [
                'name' => $company->name,
                'subdomain' => $company->subdomain,
            ],
            'summary' => [
                'assigned' => count($rows),
                'finished' => count(array_filter($rows, fn (array $row) => $row['finished'])),
                'in_progress' => count(array_filter($rows, fn (array $row) => $row['status'] === 'In progress')),
                'ready_to_sign' => count(array_filter($rows, fn (array $row) => $row['status'] === 'Ready to sign')),
                'not_started' => count(array_filter($rows, fn (array $row) => $row['status'] === 'Not started')),
                'overdue' => count(array_filter($rows, fn (array $row) => $row['overdue'])),
                'certificates' => $certificateCount,
            ],
            'rows' => $rows,
            'canMarkLessonsDone' => (bool) $request->user()?->isPlatformOwner(),
        ]);
    }

    public function export(Request $request, Company $company): StreamedResponse
    {
        abort_unless($request->user()?->can('manageTraining', $company), 404);

        $filename = $company->subdomain.'-training-records.csv';

        return response()->streamDownload(function () use ($company): void {
            $handle = fopen('php://output', 'w');
            abort_unless($handle !== false, 500);
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Company',
                'Assignment ID',
                'User ID',
                'Person',
                'Email',
                'Mobile',
                'Role',
                'Account status',
                'Learning path',
                'Path ID',
                'Assigned at',
                'Assigned by',
                'Due date',
                'Overdue',
                'Lessons done',
                'Lessons total',
                'Path progress',
                'Path status',
                'Lesson order',
                'Lesson ID',
                'Lesson',
                'Lesson type',
                'Lesson status',
                'Completed at',
                'Recorded by',
                'Score',
                'SCORM status',
                'Policy signed name',
                'Policy signed at',
                'Uploaded certificate',
                'Uploaded certificate ID',
                'Uploaded certificate file',
                'Uploaded certificate uploaded at',
                'Uploaded certificate expiry',
                'Signed name',
                'Signed at',
                'Path certificate ID',
            ]);

            foreach ($this->exportRows($company) as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function certificates(Request $request, Company $company): BinaryFileResponse
    {
        abort_unless($request->user()?->can('manageTraining', $company), 404);

        $certificates = PathCertificate::query()
            ->with(['user:id,name,email', 'learningPath:id,title'])
            ->orderBy('id')
            ->get();

        abort_unless($certificates->isNotEmpty(), 404);

        $tmp = tempnam(sys_get_temp_dir(), 'certs');
        abort_unless(is_string($tmp), 500);

        $zip = new ZipArchive;
        abort_unless($zip->open($tmp, ZipArchive::OVERWRITE) === true, 500);

        $usedNames = [];
        $entries = [];
        $added = 0;

        foreach ($certificates as $certificate) {
            $html = PathCertificateHtml::document(
                $certificate,
                $company->name,
                $certificate->learningPath->title,
            );
            $entry = $this->pathCertificateZipName($certificate, $usedNames);
            $entries[$certificate->id] = $entry;
            $zip->addFromString($entry, $html);
            $added++;
        }

        $index = fopen('php://temp', 'r+');
        abort_unless($index !== false, 500);
        fwrite($index, "\xEF\xBB\xBF");
        fputcsv($index, [
            'Person',
            'Email',
            'Learning path',
            'Signed name',
            'Signed at',
            'Certificate file',
        ]);

        foreach ($certificates as $certificate) {
            fputcsv($index, [
                $certificate->user->name,
                $certificate->user->email,
                $certificate->learningPath->title,
                $certificate->signed_name,
                $certificate->signed_at->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
                $entries[$certificate->id],
            ]);
        }

        rewind($index);
        $indexCsv = stream_get_contents($index);
        fclose($index);
        abort_unless(is_string($indexCsv), 500);
        $zip->addFromString('certificates-index.csv', $indexCsv);

        $zip->close();

        abort_unless($added > 0, 404);

        return response()
            ->download($tmp, $company->subdomain.'-certificates.zip')
            ->deleteFileAfterSend(true);
    }

    public function proof(Request $request, Company $company): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->belongsToCompany($company), 404);

        $rows = $this->proofRows($user->id, $user->name);
        abort_unless($rows !== [], 404);

        $filename = $company->subdomain.'-my-proof.csv';

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            abort_unless($handle !== false, 500);

            fputcsv($handle, [
                'Name',
                'Learning path',
                'Lesson',
                'Completion date',
            ]);

            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function assignmentRows(): array
    {
        $memberships = Membership::query()
            ->get(['id', 'user_id', 'role', 'mobile', 'is_active'])
            ->keyBy('user_id');
        $assigners = User::query()
            ->whereIn('id', Assignment::query()->pluck('assigned_by')->unique()->filter()->all())
            ->get(['id', 'name'])
            ->keyBy('id');

        $rows = Assignment::query()
            ->with(['user:id,name,email', 'learningPath:id,title,is_starter'])
            ->orderBy('id')
            ->get()
            ->map(function (Assignment $assignment) use ($memberships, $assigners) {
                $progress = PathProgress::forAssignment($assignment);
                $membership = $memberships->get($assignment->user_id);
                $lessons = $this->lessonRows($assignment);
                $pathCertificate = PathCertificate::query()
                    ->where('assignment_id', $assignment->id)
                    ->first();
                $policySignoff = $pathCertificate === null && $assignment->learningPath->is_starter
                    ? PolicySignoff::query()
                        ->where('assignment_id', $assignment->id)
                        ->whereNotNull('signed_at')
                        ->orderByDesc('signed_at')
                        ->first()
                    : null;
                $signedAt = $pathCertificate?->signed_at ?? $policySignoff?->signed_at;
                $overdue = $assignment->due_date !== null
                    && $assignment->due_date->lt(Carbon::today())
                    && $progress['status'] !== 'Done';

                return [
                    'id' => $assignment->id,
                    'membership_id' => $membership?->id,
                    'name' => $assignment->user->name,
                    'email' => $assignment->user->email,
                    'mobile' => $membership?->mobile,
                    'role' => $this->roleLabel($membership?->role),
                    'is_active' => $membership instanceof Membership ? $membership->is_active : true,
                    'path' => $assignment->repeat_number > 1
                        ? $assignment->learningPath->title.', take '.$assignment->repeat_number
                        : $assignment->learningPath->title,
                    'progress' => $progress['label'],
                    'status' => $progress['status'],
                    'finished' => $progress['status'] === 'Done',
                    'done' => $progress['done'],
                    'total' => $progress['total'],
                    'percent' => $progress['percent'],
                    'assigned_at' => $assignment->created_at
                        ? $assignment->created_at->timezone((string) config('app.timezone'))->format('j M Y')
                        : null,
                    'assigned_by' => $assigners->get($assignment->assigned_by)?->name,
                    'due_date' => $assignment->due_date?->toDateString(),
                    'overdue' => $overdue,
                    'certificate_count' => count(array_filter($lessons, fn (array $lesson) => $lesson['certificate_id'] !== null)),
                    'path_certificate_id' => $pathCertificate?->id,
                    'starter' => (bool) $assignment->learningPath->is_starter,
                    'signed_name' => $pathCertificate?->signed_name ?? $policySignoff?->signed_name,
                    'signed_at' => $signedAt
                        ? $signedAt->timezone((string) config('app.timezone'))->format('j M Y H:i')
                        : null,
                    'lessons' => $lessons,
                    'modules' => StarterPathOutline::trackingModules($assignment),
                ];
            })
            ->values()
            ->all();

        usort($rows, function (array $left, array $right): int {
            $leftRank = $this->statusRank($left);
            $rightRank = $this->statusRank($right);

            if ($leftRank !== $rightRank) {
                return $leftRank <=> $rightRank;
            }

            return strcasecmp((string) $left['name'], (string) $right['name']);
        });

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lessonRows(Assignment $assignment): array
    {
        $completed = LessonProgress::query()
            ->where('assignment_id', $assignment->id)
            ->where('status', LessonProgress::STATUS_COMPLETED)
            ->get(['lesson_id', 'completed_at', 'recorded_by', 'score', 'content_version'])
            ->keyBy('lesson_id');

        $certificates = Certificate::query()
            ->where('user_id', $assignment->user_id)
            ->get(['id', 'lesson_id', 'original_name', 'expires_on'])
            ->keyBy('lesson_id');

        $sessions = ScormSession::query()
            ->where('assignment_id', $assignment->id)
            ->get(['lesson_id', 'score', 'lesson_status'])
            ->keyBy('lesson_id');

        $signoffs = PolicySignoff::query()
            ->where('assignment_id', $assignment->id)
            ->get()
            ->keyBy('lesson_id');

        $company = Company::query()->findOrFail($assignment->company_id);

        $rows = LearningPathLesson::query()
            ->with('lesson:id,title,type')
            ->where('learning_path_id', $assignment->learning_path_id)
            ->whereNotNull('lesson_id')
            ->orderBy('position')
            ->get()
            ->filter(fn (LearningPathLesson $item) => $item->lesson?->countsTowardProgress() === true)
            ->map(function (LearningPathLesson $item) use ($company, $completed, $certificates, $sessions, $signoffs) {
                $lesson = $item->lesson;
                abort_unless($lesson !== null, 404);

                $progress = $completed->get($item->lesson_id);
                $certificate = $certificates->get($item->lesson_id);
                $session = $sessions->get($item->lesson_id);
                $signoff = $signoffs->get($item->lesson_id);

                return [
                    'id' => $lesson->id,
                    'title' => $lesson->title,
                    'type' => $lesson->type,
                    'done' => $progress !== null,
                    'completed_at' => $progress?->completed_at
                        ? $progress->completed_at->timezone((string) config('app.timezone'))->format('j M Y')
                        : null,
                    'recorded_by' => LessonRecordedBy::label($progress?->recorded_by),
                    'scorm_score' => $session?->score !== null
                        ? (string) $session->score
                        : ($progress?->score !== null ? (string) $progress->score : null),
                    'scorm_status' => $session?->lesson_status
                        ?? ($progress?->content_version !== null ? 'Content version '.$progress->content_version : null),
                    'certificate_id' => $certificate?->id,
                    'certificate_name' => $certificate?->original_name,
                    'certificate_expires_on' => $certificate?->expires_on?->toDateString(),
                    'policy_signed_name' => $signoff?->signed_name,
                    'policy_signed_at' => $signoff?->signed_at
                        ? $signoff->signed_at->timezone((string) config('app.timezone'))->format('j M Y H:i')
                        : null,
                    'policy_signature_url' => $signoff?->signature_path
                        ? route('companies.policy-signoffs.signature', [$company, $signoff])
                        : null,
                ];
            })
            ->values()
            ->all();

        return array_values($rows);
    }

    /**
     * @return list<list<string|null>>
     */
    private function exportRows(Company $company): array
    {
        $rows = [];
        $memberships = Membership::query()
            ->get(['user_id', 'role', 'mobile', 'is_active'])
            ->keyBy('user_id');
        $assigners = User::query()
            ->whereIn('id', Assignment::query()->pluck('assigned_by')->unique()->filter()->all())
            ->get(['id', 'name'])
            ->keyBy('id');

        $assignments = Assignment::query()
            ->with(['user:id,name,email', 'learningPath:id,title'])
            ->orderBy('id')
            ->get();

        foreach ($assignments as $assignment) {
            $progress = PathProgress::forAssignment($assignment);
            $membership = $memberships->get($assignment->user_id);
            $pathCertificate = PathCertificate::query()
                ->where('assignment_id', $assignment->id)
                ->first();
            $overdue = $assignment->due_date !== null
                && $assignment->due_date->lt(Carbon::today())
                && $progress['status'] !== 'Done';
            $lessons = LearningPathLesson::query()
                ->with('lesson:id,title,type')
                ->where('learning_path_id', $assignment->learning_path_id)
                ->orderBy('position')
                ->get();

            foreach ($lessons as $item) {
                $lesson = $item->lesson;

                if ($lesson === null || ! $lesson->countsTowardProgress()) {
                    continue;
                }

                $completion = LessonProgress::query()
                    ->where('assignment_id', $assignment->id)
                    ->where('lesson_id', $item->lesson_id)
                    ->where('status', LessonProgress::STATUS_COMPLETED)
                    ->first();

                $certificate = Certificate::query()
                    ->where('user_id', $assignment->user_id)
                    ->where('lesson_id', $item->lesson_id)
                    ->first();

                $session = ScormSession::query()
                    ->where('assignment_id', $assignment->id)
                    ->where('lesson_id', $item->lesson_id)
                    ->first();

                $signoff = PolicySignoff::query()
                    ->where('assignment_id', $assignment->id)
                    ->where('lesson_id', $item->lesson_id)
                    ->first();

                $rows[] = [
                    $company->name,
                    (string) $assignment->id,
                    (string) $assignment->user_id,
                    $assignment->user->name,
                    $assignment->user->email,
                    $membership?->mobile,
                    $this->roleLabel($membership?->role),
                    $membership?->is_active ? 'Active' : 'Inactive',
                    $assignment->learningPath->title,
                    (string) $assignment->learning_path_id,
                    $assignment->created_at?->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
                    $assigners->get($assignment->assigned_by)?->name,
                    $assignment->due_date?->toDateString(),
                    $overdue ? 'Yes' : 'No',
                    (string) $progress['done'],
                    (string) $progress['total'],
                    $progress['label'],
                    $progress['status'],
                    (string) $item->position,
                    (string) $lesson->id,
                    $lesson->title,
                    $this->lessonTypeLabel($lesson),
                    $completion ? 'Done' : 'Still to do',
                    $completion?->completed_at?->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
                    LessonRecordedBy::label($completion?->recorded_by),
                    $session?->score !== null
                        ? (string) $session->score
                        : ($completion?->score !== null ? (string) $completion->score : null),
                    $session?->lesson_status
                        ?? ($completion?->content_version !== null ? 'Content version '.$completion->content_version : null),
                    $signoff?->signed_name,
                    $signoff?->signed_at?->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
                    $certificate ? 'Yes' : 'No',
                    $certificate !== null ? (string) $certificate->id : null,
                    $certificate?->original_name,
                    $certificate?->created_at?->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
                    $certificate?->expires_on?->toDateString(),
                    $pathCertificate?->signed_name,
                    $pathCertificate?->signed_at?->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
                    $pathCertificate !== null ? (string) $pathCertificate->id : null,
                ];
            }
        }

        return $rows;
    }

    /**
     * @return list<list<string|null>>
     */
    private function proofRows(int $userId, string $name): array
    {
        $rows = [];

        $assignments = Assignment::query()
            ->with(['learningPath:id,title'])
            ->where('user_id', $userId)
            ->orderBy('id')
            ->get();

        foreach ($assignments as $assignment) {
            if (PathProgress::forAssignment($assignment)['status'] !== 'Done') {
                continue;
            }

            $lessons = LearningPathLesson::query()
                ->with('lesson:id,title,type')
                ->where('learning_path_id', $assignment->learning_path_id)
                ->orderBy('position')
                ->get();

            foreach ($lessons as $item) {
                $lesson = $item->lesson;

                if ($lesson === null || ! $lesson->countsTowardProgress()) {
                    continue;
                }

                $completion = LessonProgress::query()
                    ->where('assignment_id', $assignment->id)
                    ->where('user_id', $userId)
                    ->where('lesson_id', $item->lesson_id)
                    ->where('status', LessonProgress::STATUS_COMPLETED)
                    ->first();

                $rows[] = [
                    $name,
                    $assignment->learningPath->title,
                    $lesson->title,
                    $completion?->completed_at?->timezone((string) config('app.timezone'))->format('j M Y H:i'),
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function statusRank(array $row): int
    {
        if (($row['overdue'] ?? false) === true) {
            return 0;
        }

        return match ($row['status'] ?? '') {
            'Ready to sign' => 1,
            'In progress' => 2,
            'Not started' => 3,
            'Done' => 4,
            default => 5,
        };
    }

    private function lessonTypeLabel(Lesson $lesson): string
    {
        return LessonRecordedBy::lessonTypeLabel($lesson->type);
    }

    private function roleLabel(?string $role): ?string
    {
        return match ($role) {
            Membership::ROLE_ADMIN => 'Admin',
            Membership::ROLE_EMPLOYEE => 'Employee',
            default => $role,
        };
    }

    /**
     * @param  array<string, true>  $usedNames
     */
    private function pathCertificateZipName(PathCertificate $certificate, array &$usedNames): string
    {
        $person = $this->safeName($certificate->user->name);
        $path = $this->safeName($certificate->learningPath->title);
        $entry = $person.'/'.$path.'-certificate.html';

        if (isset($usedNames[$entry])) {
            $entry = $person.'/'.$path.'-'.$certificate->id.'-certificate.html';
        }

        $usedNames[$entry] = true;

        return $entry;
    }

    private function safeName(string $value): string
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '-', $value) ?? 'file';
        $safe = trim($safe, '-');

        return $safe !== '' ? $safe : 'file';
    }
}
