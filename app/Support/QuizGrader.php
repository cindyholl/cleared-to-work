<?php

namespace App\Support;

use App\Models\LessonQuizQuestion;
use Illuminate\Support\Collection;

class QuizGrader
{
    public const PASS_MARK = 80;

    /**
     * @param  Collection<int, LessonQuizQuestion>  $questions
     * @param  array<int|string, mixed>  $answers
     * @return array{passed: bool, score: float|null, missing: bool}
     */
    public static function grade(Collection $questions, array $answers): array
    {
        $scored = 0;
        $correct = 0;
        $missing = false;

        foreach ($questions as $question) {
            $answer = $answers[$question->id] ?? $answers[(string) $question->id] ?? null;

            if ($question->kind === LessonQuizQuestion::KIND_RATING) {
                if (! is_numeric($answer) || (int) $answer < 1 || (int) $answer > 5) {
                    $missing = true;
                }

                continue;
            }

            $scored++;

            if (self::isCorrect($question, $answer)) {
                $correct++;
            } elseif ($answer === null || $answer === '' || self::incomplete($question, $answer)) {
                $missing = true;
            }
        }

        if ($questions->isEmpty() || $missing) {
            return [
                'passed' => false,
                'score' => $scored > 0 ? round(($correct / $scored) * 100, 2) : null,
                'missing' => true,
            ];
        }

        if ($scored === 0) {
            return [
                'passed' => true,
                'score' => null,
                'missing' => false,
            ];
        }

        $score = round(($correct / $scored) * 100, 2);

        return [
            'passed' => $score >= self::PASS_MARK,
            'score' => $score,
            'missing' => false,
        ];
    }

    private static function isCorrect(LessonQuizQuestion $question, mixed $answer): bool
    {
        if ($question->kind === LessonQuizQuestion::KIND_ORDER) {
            return self::orderMatches($question, $answer);
        }

        if ($question->kind === LessonQuizQuestion::KIND_SPOTS) {
            return self::spotsFound($question, $answer);
        }

        if ($question->kind === LessonQuizQuestion::KIND_BLANK) {
            if (! is_string($answer) && ! is_numeric($answer)) {
                return false;
            }

            $given = self::normalize((string) $answer);

            foreach ($question->accepted_answers ?? [] as $accepted) {
                if ($given !== '' && $given === self::normalize((string) $accepted)) {
                    return true;
                }
            }

            return false;
        }

        if (! is_numeric($answer)) {
            return false;
        }

        return (int) $answer === (int) $question->correct_index;
    }

    private static function incomplete(LessonQuizQuestion $question, mixed $answer): bool
    {
        if ($question->kind === LessonQuizQuestion::KIND_ORDER) {
            return count(self::indexes($answer)) !== count($question->choices ?? []);
        }

        if ($question->kind === LessonQuizQuestion::KIND_SPOTS) {
            return count(self::indexes($answer)) < count($question->spots ?? []);
        }

        return false;
    }

    private static function orderMatches(LessonQuizQuestion $question, mixed $answer): bool
    {
        $expected = array_keys($question->choices ?? []);

        return $expected !== [] && self::indexes($answer) === $expected;
    }

    private static function spotsFound(LessonQuizQuestion $question, mixed $answer): bool
    {
        $spots = $question->spots ?? [];
        $found = self::indexes($answer);
        sort($found);

        return $spots !== [] && $found === array_keys($spots);
    }

    /**
     * @return list<int>
     */
    private static function indexes(mixed $answer): array
    {
        if (is_array($answer)) {
            $parts = $answer;
        } elseif (is_string($answer) || is_numeric($answer)) {
            $parts = explode(',', (string) $answer);
        } else {
            return [];
        }

        $indexes = [];

        foreach ($parts as $part) {
            if (! is_numeric($part)) {
                return [];
            }

            $indexes[] = (int) $part;
        }

        return $indexes;
    }

    public static function normalize(string $value): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($value)) ?? '';

        return mb_strtolower($collapsed);
    }
}
