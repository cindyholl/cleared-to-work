<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLessonFeedbackRequest;
use App\Models\Company;
use App\Models\Lesson;
use App\Support\LessonAssignments;
use App\Support\LessonContinue;
use App\Support\LessonFeedbackRecorder;
use App\Support\LessonFeedbackSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LessonFeedbackController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->isPlatformOwner(), 404);

        return Inertia::render('companies/feedback', [
            'lessons' => LessonFeedbackSummary::acrossCompanies(),
            'anonymisedCount' => LessonFeedbackSummary::anonymisedCount(),
        ]);
    }

    public function store(StoreLessonFeedbackRequest $request, Company $company, Lesson $lesson): RedirectResponse
    {
        return $this->save($request, $company, $lesson, (int) $request->validated('stars'), false);
    }

    public function skip(Request $request, Company $company, Lesson $lesson): RedirectResponse
    {
        abort_unless($lesson->company_id === $company->id, 404);
        abort_unless($request->user() !== null, 404);

        return $this->save($request, $company, $lesson, null, true);
    }

    private function save(Request $request, Company $company, Lesson $lesson, ?int $stars, bool $skipped): RedirectResponse
    {
        abort_unless($request->user()?->can('manageTraining', $company) !== true, 404);
        abort_if(in_array($lesson->type, [Lesson::TYPE_TEXT, Lesson::TYPE_QUIZ, Lesson::TYPE_POLICY], true), 404);

        $assignments = LessonAssignments::forUser($request->user()?->id, $lesson);
        $assignment = LessonContinue::assignmentForRequest($request, $assignments);
        abort_unless($assignment !== null, 404);
        abort_unless(LessonFeedbackRecorder::lessonIsDone($assignment, $lesson), 404);

        LessonFeedbackRecorder::record($assignment, $lesson, $stars, $skipped);

        return LessonContinue::stayOnLesson($request, $company, $lesson, $assignments);
    }
}
