<?php

namespace App\Support;

use App\Models\Lesson;
use App\Models\StarterLesson;

class SymbolLesson
{
    public const TITLE = 'Read the Label: The Symbols';

    public static function matches(Lesson|StarterLesson $lesson): bool
    {
        if ($lesson->type !== Lesson::TYPE_TEXT || $lesson->title !== self::TITLE) {
            return false;
        }

        if ($lesson instanceof StarterLesson) {
            return true;
        }

        return $lesson->locked && $lesson->starter_lesson_id !== null;
    }

    /**
     * @return list<array{file: string, title: string, text: string, alt: string}>
     */
    public static function cards(): array
    {
        return [
            ['file' => 'flame.svg', 'title' => 'Flame', 'text' => 'Can catch fire.', 'alt' => 'Flame symbol'],
            ['file' => 'flame-over-circle.svg', 'title' => 'Flame over a circle', 'text' => 'Can start a fire, or make one burn harder.', 'alt' => 'Flame over a circle symbol'],
            ['file' => 'exploding-bomb.svg', 'title' => 'Exploding bomb', 'text' => 'Can explode.', 'alt' => 'Exploding bomb symbol'],
            ['file' => 'gas-cylinder.svg', 'title' => 'Gas cylinder', 'text' => 'Gas under pressure.', 'alt' => 'Gas cylinder symbol'],
            ['file' => 'corrosion.svg', 'title' => 'Corrosion', 'text' => 'Can burn skin, damage eyes or eat into metal.', 'alt' => 'Corrosion symbol'],
            ['file' => 'skull.svg', 'title' => 'Skull and crossbones', 'text' => 'Can poison or kill, even in small amounts.', 'alt' => 'Skull and crossbones symbol'],
            ['file' => 'health-hazard.svg', 'title' => 'Health hazard', 'text' => 'Can cause serious or long-term harm, such as cancer.', 'alt' => 'Health hazard symbol'],
            ['file' => 'exclamation.svg', 'title' => 'Exclamation mark', 'text' => 'Can cause less serious harm, such as irritated skin or eyes.', 'alt' => 'Exclamation mark symbol'],
            ['file' => 'biohazard.svg', 'title' => 'Biohazard', 'text' => 'Contains germs or toxins that can make you sick.', 'alt' => 'Biohazard symbol'],
        ];
    }

    /**
     * @return array{intro: string, cards: list<array{src: string, title: string, text: string, alt: string}>, note: string, next: string}|null
     */
    public static function payload(Lesson|StarterLesson $lesson): ?array
    {
        if (! self::matches($lesson)) {
            return null;
        }

        $cards = [];

        foreach (self::cards() as $card) {
            $cards[] = [
                'src' => '/lesson-symbols/'.$card['file'],
                'title' => $card['title'],
                'text' => $card['text'],
                'alt' => $card['alt'],
            ];
        }

        return [
            'intro' => "These are the warning symbols you'll see on hazardous products at work. You don't need to memorize them. You need to stop and look when you see one.",
            'cards' => $cards,
            'note' => "Not sure what's in it? Don't use it. Ask your supervisor first.",
            'next' => "Next up: a short quiz. You'll read a label.",
        ];
    }
}
