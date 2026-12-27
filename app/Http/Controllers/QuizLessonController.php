<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LessonQuizProgress;
use App\Models\LessonQuizQuestion;
use App\Support\LessonAssignments;
use App\Support\LessonSequence;
use App\Support\QuizGrader;
use App\Support\QuizSave;
use App\Support\StarterAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class QuizLessonController extends Controller
{
    public function save(Request $request, Company $company, Lesson $lesson): RedirectResponse
    {
        $this->authorizeEditor($request, $company, $lesson);

        QuizSave::company($request, $company, $lesson);

        $lesson->bumpContentVersion();

        return back();
    }

    public function image(Request $request, Company $company, Lesson $lesson, LessonQuizQuestion $question): BinaryFileResponse
    {
        abort_unless($lesson->company_id === $company->id && $lesson->type === Lesson::TYPE_QUIZ, 404);
        abort_unless($question->lesson_id === $lesson->id && $question->company_id === $company->id, 404);
        abort_unless($this->canView($request, $company, $lesson), 404);
        abort_unless(! StarterAccess::blocksLesson($company, $lesson), 404);
        LessonSequence::abortIfBlocked($request, $company, $lesson);

        $path = $question->image_path;
        abort_unless(is_string($path) && $path !== '' && Storage::disk('local')->exists($path), 404);

        $absolute = Storage::disk('local')->path($path);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        return response()->file($absolute, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    public function submit(Request $request, Company $company, Lesson $lesson): RedirectResponse
    {
        abort_unless($lesson->company_id === $company->id && $lesson->type === Lesson::TYPE_QUIZ, 404);

        $assignments = LessonAssignments::forUser($request->user()?->id, $lesson);
        $assignment = LessonAssignments::fromRequest($request, $assignments);
        abort_unless($assignment !== null, 404);
        abort_if(StarterAccess::blocksCompletion($company, $lesson), 404);
        LessonSequence::abortIfBlocked($request, $company, $lesson);

        $alreadyPassed = LessonProgress::query()
            ->where('assignment_id', $assignment->id)
            ->where('lesson_id', $lesson->id)
            ->where('status', LessonProgress::STATUS_COMPLETED)
            ->exists();

        if ($alreadyPassed) {
            return back();
        }

        $questions = LessonQuizQuestion::query()
            ->where('lesson_id', $lesson->id)
            ->orderBy('position')
            ->get();

        if ($questions->isEmpty()) {
            throw ValidationException::withMessages([
                'answers' => 'This quiz has no questions yet.',
            ]);
        }

        $validated = $request->validate([
            'answers' => ['required', 'array'],
        ]);

        $answers = [];

        foreach ($questions as $question) {
            $answers[$question->id] = $validated['answers'][$question->id]
                ?? $validated['answers'][(string) $question->id]
                ?? null;
        }

        $result = QuizGrader::grade($questions, $answers);

        if ($result['missing']) {
            throw ValidationException::withMessages([
                'answers' => 'Answer every question before submitting.',
            ]);
        }

        LessonQuizProgress::query()->updateOrCreate(
            [
                'assignment_id' => $assignment->id,
                'lesson_id' => $lesson->id,
            ],
            [
                'company_id' => $company->id,
                'learning_path_id' => $assignment->learning_path_id,
                'user_id' => $assignment->user_id,
                'answers' => $answers,
                'score' => $result['score'],
                'passed_at' => $result['passed'] ? now() : null,
            ],
        );

        if (! $result['passed']) {
            return back()->with('quiz_result', [
                'passed' => false,
                'score' => $result['score'],
            ]);
        }

        LessonProgress::query()->updateOrCreate(
            [
                'assignment_id' => $assignment->id,
                'lesson_id' => $lesson->id,
            ],
            [
                'company_id' => $company->id,
                'learning_path_id' => $assignment->learning_path_id,
                'user_id' => $assignment->user_id,
                'status' => LessonProgress::STATUS_COMPLETED,
                'recorded_by' => LessonProgress::RECORDED_BY_QUIZ,
                'score' => $result['score'],
                'content_version' => $lesson->content_version,
                'completed_at' => now(),
            ],
        );

        return back()->with('quiz_result', [
            'passed' => true,
            'score' => $result['score'],
        ]);
    }

    private function authorizeEditor(Request $request, Company $company, Lesson $lesson): void
    {
        abort_unless($request->user()?->can('manageTraining', $company), 404);
        abort_unless($lesson->company_id === $company->id && $lesson->type === Lesson::TYPE_QUIZ, 404);
        abort_unless(! $lesson->locked, 404);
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

        return LessonAssignments::forUser($user->id, $lesson)->isNotEmpty();
    }
}
