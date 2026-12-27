<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResetAssignmentProgressRequest;
use App\Http\Requests\ResetLessonProgressRequest;
use App\Http\Requests\ResetPersonProgressRequest;
use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\Membership;
use App\Support\ProgressReset;
use Illuminate\Http\RedirectResponse;

class ProgressResetController extends Controller
{
    public function resetAssignment(ResetAssignmentProgressRequest $request, Company $company, Assignment $assignment): RedirectResponse
    {
        abort_unless($assignment->company_id === $company->id, 404);

        $actor = $request->user();
        abort_unless($actor !== null, 403);

        ProgressReset::forAssignment($assignment, $actor);

        return back();
    }

    public function resetLesson(ResetLessonProgressRequest $request, Company $company, Assignment $assignment, Lesson $lesson): RedirectResponse
    {
        abort_unless($assignment->company_id === $company->id, 404);
        abort_unless($lesson->company_id === $company->id, 404);
        abort_unless(
            LearningPathLesson::query()
                ->where('learning_path_id', $assignment->learning_path_id)
                ->where('lesson_id', $lesson->id)
                ->exists(),
            404,
        );

        $actor = $request->user();
        abort_unless($actor !== null, 403);

        ProgressReset::forLesson($assignment, $lesson, $actor);

        return back();
    }

    public function resetPerson(ResetPersonProgressRequest $request, Company $company, Membership $membership): RedirectResponse
    {
        abort_unless($membership->company_id === $company->id, 404);

        $assignments = Assignment::query()
            ->where('user_id', $membership->user_id)
            ->orderBy('id')
            ->get();

        $actor = $request->user();
        abort_unless($actor !== null, 403);

        foreach ($assignments as $assignment) {
            ProgressReset::forAssignment($assignment, $actor);
        }

        return back();
    }
}
