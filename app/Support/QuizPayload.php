<?php

namespace App\Support;

use App\Models\LessonQuizQuestion;
use App\Models\StarterQuizQuestion;

class QuizPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function question(StarterQuizQuestion|LessonQuizQuestion $question, bool $reveal, ?string $imageUrl): array
    {
        $row = [
            'id' => $question->id,
            'kind' => $question->kind,
            'prompt' => $question->prompt,
            'choices' => $question->choices,
            'feedback' => $question->kind === LessonQuizQuestion::KIND_ORDER ? $question->feedback : null,
            'image_url' => $imageUrl,
            'spots' => $question->kind === LessonQuizQuestion::KIND_SPOTS ? ($question->spots ?? []) : null,
        ];

        if ($question->kind === LessonQuizQuestion::KIND_ORDER && ! $reveal) {
            $row['choices'] = self::shuffled($question->choices ?? []);
        }

        if ($reveal) {
            $row['correct_index'] = $question->correct_index;
            $row['accepted_answers'] = $question->accepted_answers;
            $row['feedback'] = $question->feedback;
        }

        return $row;
    }

    /**
     * @param  list<string>  $choices
     * @return list<array{index: int, label: string}>
     */
    private static function shuffled(array $choices): array
    {
        $steps = [];

        foreach ($choices as $index => $label) {
            $steps[] = [
                'index' => $index,
                'label' => $label,
            ];
        }

        if (count($steps) > 1) {
            shuffle($steps);

            if (array_column($steps, 'index') === array_keys($choices)) {
                $steps = array_reverse($steps);
            }
        }

        return $steps;
    }
}
