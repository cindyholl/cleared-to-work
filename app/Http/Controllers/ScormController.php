<?php

namespace App\Http\Controllers;

use App\Http\Requests\CommitScormRequest;
use App\Models\Assignment;
use App\Models\Company;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\ScormSession;
use App\Support\LessonAssignments;
use App\Support\LessonSequence;
use App\Support\ScormPackage;
use App\Support\StarterAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ScormController extends Controller
{
    public function file(Request $request, Company $company, Lesson $lesson, string $path): BinaryFileResponse
    {
        abort_unless($lesson->company_id === $company->id, 404);
        abort_unless($lesson->type === Lesson::TYPE_SCORM, 404);
        abort_unless($this->canView($request, $company, $lesson), 404);
        abort_if(StarterAccess::blocksLesson($company, $lesson), 404);
        LessonSequence::abortIfBlocked($request, $company, $lesson);
        abort_unless(is_string($lesson->scorm_disk_path) && $lesson->scorm_disk_path !== '', 404);

        $file = ScormPackage::filePath($lesson->scorm_disk_path, $path);
        abort_unless($file !== null, 404);

        return response()->file($file, [
            'Content-Type' => ScormPackage::mimeType($file),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    public function commit(CommitScormRequest $request, Company $company, Lesson $lesson): JsonResponse
    {
        abort_unless($lesson->company_id === $company->id, 404);
        abort_if(StarterAccess::blocksCompletion($company, $lesson), 404);
        LessonSequence::abortIfBlocked($request, $company, $lesson);

        $assignments = $this->assignmentsForLesson($request->user()?->id, $lesson);

        if ($assignments->isEmpty()) {
            return response()->json(['saved' => false, 'completed' => false]);
        }

        /** @var array<string, string|null> $cmi */
        $cmi = $request->validated('cmi');
        $status = $this->statusFromCommit($lesson, $cmi, $request->validated('lesson_status'));
        $score = $request->validated('score');
        $completed = ScormPackage::isFinished($status);

        foreach ($assignments as $assignment) {
            ScormSession::query()->updateOrCreate(
                [
                    'assignment_id' => $assignment->id,
                    'lesson_id' => $lesson->id,
                ],
                [
                    'company_id' => $company->id,
                    'learning_path_id' => $assignment->learning_path_id,
                    'user_id' => $assignment->user_id,
                    'cmi' => $cmi,
                    'lesson_status' => $status,
                    'score' => is_numeric($score) ? $score : null,
                ],
            );

            if ($completed) {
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
                        'recorded_by' => LessonProgress::RECORDED_BY_SCORM,
                        'completed_at' => now(),
                    ],
                );
            }
        }

        return response()->json([
            'saved' => true,
            'completed' => $completed,
        ]);
    }

    /**
     * @param  array<string, string|null>  $cmi
     */
    private function statusFromCommit(Lesson $lesson, array $cmi, mixed $fallback): ?string
    {
        if ($lesson->scorm_version === '2004') {
            $success = $cmi['cmi.success_status'] ?? null;
            $completion = $cmi['cmi.completion_status'] ?? null;

            if (is_string($success) && ScormPackage::isFinished($success)) {
                return $success;
            }

            if (is_string($completion) && $completion !== '') {
                return $completion;
            }
        }

        $status = $cmi['cmi.core.lesson_status'] ?? $fallback;

        return is_string($status) && $status !== '' ? $status : null;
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
}
