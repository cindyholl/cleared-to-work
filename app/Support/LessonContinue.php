<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\Lesson;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class LessonContinue
{
    /**
     * @param  Collection<int, Assignment>  $assignments
     */
    public static function stayOnLesson(Request $request, Company $company, Lesson $lesson, Collection $assignments): RedirectResponse
    {
        $assignment = self::assignmentForRequest($request, $assignments);

        if ($assignment === null) {
            return back();
        }

        return redirect()->route('companies.lessons.show', [
            'company' => $company,
            'lesson' => $lesson,
            'path' => $assignment->learning_path_id,
        ]);
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     */
    public static function afterLesson(Request $request, Company $company, Collection $assignments): RedirectResponse
    {
        $assignment = self::assignmentForRequest($request, $assignments);

        if ($assignment === null) {
            return back();
        }

        $nextLesson = self::firstOpenLesson($assignment);

        if ($nextLesson !== null) {
            return redirect()->route('companies.lessons.show', [
                'company' => $company,
                'lesson' => $nextLesson->id,
                'path' => $assignment->learning_path_id,
            ]);
        }

        return redirect()->route('companies.paths.show', [$company, $assignment->learning_path_id]);
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     */
    public static function afterCurrentLesson(Request $request, Company $company, Lesson $lesson, Collection $assignments): RedirectResponse
    {
        $assignment = self::assignmentForRequest($request, $assignments);

        if ($assignment === null) {
            return back();
        }

        $nextLesson = LessonSequence::nextLesson($assignment, $lesson);

        if ($nextLesson !== null) {
            return redirect()->route('companies.lessons.show', [
                'company' => $company,
                'lesson' => $nextLesson->id,
                'path' => $assignment->learning_path_id,
            ]);
        }

        return redirect()->route('companies.paths.show', [$company, $assignment->learning_path_id]);
    }

    private static function firstOpenLesson(Assignment $assignment): ?Lesson
    {
        $path = $assignment->learningPath;

        if (! $path instanceof LearningPath) {
            return null;
        }

        $completedIds = PathProgress::completedLessonIds($assignment);
        $openIds = LessonSequence::openLessonIds($path, $completedIds);

        foreach (PathProgress::countableLessonIds($assignment->learning_path_id) as $lessonId) {
            if (! $completedIds->contains($lessonId) && $openIds->contains($lessonId)) {
                return Lesson::query()->whereKey($lessonId)->first();
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, Assignment>  $assignments
     */
    public static function assignmentForRequest(Request $request, Collection $assignments): ?Assignment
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
}
