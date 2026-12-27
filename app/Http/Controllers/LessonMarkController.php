<?php

namespace App\Http\Controllers;

use App\Http\Requests\MarkLessonProgressRequest;
use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Support\LessonMark;
use Illuminate\Http\RedirectResponse;

class LessonMarkController extends Controller
{
    public function markLesson(MarkLessonProgressRequest $request, Company $company, Assignment $assignment, Lesson $lesson): RedirectResponse
    {
        abort_unless($assignment->company_id === $company->id, 404);
        abort_unless($lesson->company_id === $company->id, 404);
        abort_unless($lesson->countsTowardProgress(), 404);
        abort_unless(
            LearningPathLesson::query()
                ->where('learning_path_id', $assignment->learning_path_id)
                ->where('lesson_id', $lesson->id)
                ->exists(),
            404,
        );

        $actor = $request->user();
        abort_unless($actor !== null, 403);

        LessonMark::forLesson($assignment, $lesson, $actor);

        return back();
    }
}
