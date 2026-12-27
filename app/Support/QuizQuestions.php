<?php

namespace App\Support;

use App\Models\LessonQuizQuestion;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QuizQuestions
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'questions' => ['required', 'array', 'min:1', 'max:40'],
            'questions.*.id' => ['nullable', 'integer'],
            'questions.*.kind' => ['required', Rule::in([
                LessonQuizQuestion::KIND_CHOICE,
                LessonQuizQuestion::KIND_TRUE_FALSE,
                LessonQuizQuestion::KIND_BLANK,
                LessonQuizQuestion::KIND_RATING,
                LessonQuizQuestion::KIND_ORDER,
                LessonQuizQuestion::KIND_SPOTS,
            ])],
            'questions.*.prompt' => ['required', 'string', 'max:500'],
            'questions.*.choices' => ['nullable', 'array', 'max:8'],
            'questions.*.choices.*' => ['nullable', 'string', 'max:200'],
            'questions.*.correct_index' => ['nullable', 'integer', 'min:0'],
            'questions.*.accepted_answers' => ['nullable', 'array', 'max:10'],
            'questions.*.accepted_answers.*' => ['nullable', 'string', 'max:200'],
            'questions.*.feedback' => ['nullable', 'string', 'max:300'],
            'questions.*.spots' => ['nullable', 'array', 'max:12'],
            'questions.*.spots.*.x' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'questions.*.spots.*.y' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'questions.*.spots.*.label' => ['nullable', 'string', 'max:200'],
            'questions.*.spots.*.feedback' => ['nullable', 'string', 'max:300'],
            'questions.*.image' => ['nullable', 'image', 'max:4096'],
        ];
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array{position: int, kind: string, prompt: string, choices: list<string>|null, correct_index: int|null, accepted_answers: list<string>|null, feedback: string|null, image_path: string|null, spots: list<array{x: float, y: float, label: string, feedback: string}>|null}
     */
    public static function fromInput(array $question, int $index): array
    {
        $kind = (string) $question['kind'];
        $prompt = trim((string) $question['prompt']);
        $feedback = trim((string) ($question['feedback'] ?? ''));

        if ($kind === LessonQuizQuestion::KIND_RATING) {
            return self::row($index, $kind, $prompt);
        }

        if ($kind === LessonQuizQuestion::KIND_BLANK) {
            $accepted = [];

            foreach ($question['accepted_answers'] ?? [] as $answer) {
                $value = trim((string) $answer);

                if ($value !== '') {
                    $accepted[] = $value;
                }
            }

            if ($accepted === []) {
                throw ValidationException::withMessages([
                    'questions' => 'Add at least one accepted answer for each fill in the blank question.',
                ]);
            }

            return self::row($index, $kind, $prompt, accepted: $accepted);
        }

        if ($kind === LessonQuizQuestion::KIND_ORDER) {
            $choices = self::texts($question['choices'] ?? []);

            if (count($choices) < 2) {
                throw ValidationException::withMessages([
                    'questions' => 'An order question needs at least two steps.',
                ]);
            }

            return self::row($index, $kind, $prompt, choices: $choices, feedback: $feedback !== '' ? $feedback : null);
        }

        if ($kind === LessonQuizQuestion::KIND_SPOTS) {
            $spots = [];

            foreach ($question['spots'] ?? [] as $spot) {
                if (! is_array($spot)) {
                    continue;
                }

                $label = trim((string) ($spot['label'] ?? ''));

                if ($label === '') {
                    continue;
                }

                $spots[] = [
                    'x' => round((float) ($spot['x'] ?? 0), 2),
                    'y' => round((float) ($spot['y'] ?? 0), 2),
                    'label' => $label,
                    'feedback' => trim((string) ($spot['feedback'] ?? '')),
                ];
            }

            if ($spots === []) {
                throw ValidationException::withMessages([
                    'questions' => 'Add at least one spot on each photo question.',
                ]);
            }

            return self::row($index, $kind, $prompt, spots: $spots);
        }

        $choices = $kind === LessonQuizQuestion::KIND_TRUE_FALSE
            ? ['True', 'False']
            : self::texts($question['choices'] ?? []);

        if ($kind === LessonQuizQuestion::KIND_CHOICE && count($choices) < 2) {
            throw ValidationException::withMessages([
                'questions' => 'Multiple choice questions need at least two answers.',
            ]);
        }

        $correct = (int) ($question['correct_index'] ?? -1);

        if ($correct < 0 || $correct >= count($choices)) {
            throw ValidationException::withMessages([
                'questions' => 'Choose the correct answer for each scored question.',
            ]);
        }

        return self::row($index, $kind, $prompt, choices: $choices, correct: $correct);
    }

    /**
     * @param  list<string>|null  $choices
     * @param  list<string>|null  $accepted
     * @param  list<array{x: float, y: float, label: string, feedback: string}>|null  $spots
     * @return array{position: int, kind: string, prompt: string, choices: list<string>|null, correct_index: int|null, accepted_answers: list<string>|null, feedback: string|null, image_path: string|null, spots: list<array{x: float, y: float, label: string, feedback: string}>|null}
     */
    private static function row(
        int $index,
        string $kind,
        string $prompt,
        ?array $choices = null,
        ?int $correct = null,
        ?array $accepted = null,
        ?string $feedback = null,
        ?array $spots = null,
    ): array {
        return [
            'position' => $index + 1,
            'kind' => $kind,
            'prompt' => $prompt,
            'choices' => $choices,
            'correct_index' => $correct,
            'accepted_answers' => $accepted,
            'feedback' => $feedback,
            'image_path' => null,
            'spots' => $spots,
        ];
    }

    /**
     * @return list<string>
     */
    private static function texts(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        return array_values(array_filter(
            array_map(fn (mixed $value) => trim((string) $value), $values),
            fn (string $value) => $value !== '',
        ));
    }
}
