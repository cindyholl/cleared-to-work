<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Lesson;
use App\Models\LessonQuizQuestion;
use App\Models\StarterLesson;
use App\Models\StarterQuizQuestion;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class QuizSave
{
    public static function starter(Request $request, StarterLesson $lesson): void
    {
        $previous = StarterQuizQuestion::query()
            ->where('starter_lesson_id', $lesson->id)
            ->get()
            ->keyBy('id');

        $rows = self::rows($request, $previous->all(), 'starter-quiz/'.$lesson->id);

        StarterQuizQuestion::query()->where('starter_lesson_id', $lesson->id)->delete();

        $kept = [];

        foreach ($rows as $row) {
            StarterQuizQuestion::query()->create([
                'starter_lesson_id' => $lesson->id,
                ...$row,
            ]);

            if (is_string($row['image_path']) && $row['image_path'] !== '') {
                $kept[] = $row['image_path'];
            }
        }

        QuizImage::forgetUnused(
            $previous->pluck('image_path')->filter()->values()->all(),
            $kept,
        );
    }

    public static function company(Request $request, Company $company, Lesson $lesson): void
    {
        $previous = LessonQuizQuestion::query()
            ->where('lesson_id', $lesson->id)
            ->get()
            ->keyBy('id');

        $rows = self::rows($request, $previous->all(), 'quiz/'.$company->id.'/'.$lesson->id);

        LessonQuizQuestion::query()->where('lesson_id', $lesson->id)->delete();

        $kept = [];

        foreach ($rows as $row) {
            LessonQuizQuestion::query()->create([
                'company_id' => $company->id,
                'lesson_id' => $lesson->id,
                ...$row,
            ]);

            if (is_string($row['image_path']) && $row['image_path'] !== '') {
                $kept[] = $row['image_path'];
            }
        }

        QuizImage::forgetUnused(
            $previous->pluck('image_path')->filter()->values()->all(),
            $kept,
        );
    }

    /**
     * @param  array<int, StarterQuizQuestion|LessonQuizQuestion>  $previous
     * @return list<array<string, mixed>>
     */
    private static function rows(Request $request, array $previous, string $folder): array
    {
        $validated = $request->validate(QuizQuestions::rules());
        $rows = [];

        foreach (array_values($validated['questions']) as $index => $question) {
            $row = QuizQuestions::fromInput($question, $index);

            if ($row['kind'] === LessonQuizQuestion::KIND_SPOTS) {
                $row['image_path'] = self::imagePath($request, $question, $previous, $folder, $index);
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $question
     * @param  array<int, StarterQuizQuestion|LessonQuizQuestion>  $previous
     */
    private static function imagePath(Request $request, array $question, array $previous, string $folder, int $index): string
    {
        $file = $request->file('questions.'.$index.'.image');

        if ($file instanceof UploadedFile) {
            return QuizImage::store($file, $folder);
        }

        $id = isset($question['id']) ? (int) $question['id'] : 0;
        $existing = $previous[$id] ?? null;
        $path = $existing?->image_path;

        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages([
                'questions' => 'Add a photo to each photo question.',
            ]);
        }

        return $path;
    }
}
