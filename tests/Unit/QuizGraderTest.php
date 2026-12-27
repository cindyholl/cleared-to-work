<?php

namespace Tests\Unit;

use App\Models\LessonQuizQuestion;
use App\Support\QuizGrader;
use Tests\TestCase;

class QuizGraderTest extends TestCase
{
    public function test_fill_in_the_blank_ignores_capital_letters_and_extra_spaces(): void
    {
        $question = new LessonQuizQuestion([
            'kind' => LessonQuizQuestion::KIND_BLANK,
            'accepted_answers' => ['Safety gear'],
        ]);
        $question->id = 4;

        $result = QuizGrader::grade(collect([$question]), [
            4 => '  safety   GEAR ',
        ]);

        $this->assertTrue($result['passed']);
        $this->assertSame(100.0, $result['score']);
        $this->assertFalse($result['missing']);
    }

    public function test_rating_answers_do_not_change_the_score(): void
    {
        $choice = new LessonQuizQuestion([
            'kind' => LessonQuizQuestion::KIND_CHOICE,
            'correct_index' => 0,
        ]);
        $choice->id = 1;
        $rating = new LessonQuizQuestion([
            'kind' => LessonQuizQuestion::KIND_RATING,
        ]);
        $rating->id = 2;

        $result = QuizGrader::grade(collect([$choice, $rating]), [
            1 => 0,
            2 => 3,
        ]);

        $this->assertTrue($result['passed']);
        $this->assertSame(100.0, $result['score']);
    }

    public function test_order_and_spot_answers_must_match_every_item(): void
    {
        $order = new LessonQuizQuestion([
            'kind' => LessonQuizQuestion::KIND_ORDER,
            'choices' => ['Tell your supervisor', 'Wait somewhere safe'],
        ]);
        $order->id = 8;
        $spots = new LessonQuizQuestion([
            'kind' => LessonQuizQuestion::KIND_SPOTS,
            'spots' => [
                ['x' => 10, 'y' => 20, 'label' => 'Cord', 'feedback' => 'Move it'],
                ['x' => 40, 'y' => 50, 'label' => 'Exit', 'feedback' => 'Clear it'],
            ],
        ]);
        $spots->id = 9;

        $wrong = QuizGrader::grade(collect([$order, $spots]), [
            8 => '1,0',
            9 => '1,0',
        ]);

        $this->assertFalse($wrong['passed']);
        $this->assertSame(50.0, $wrong['score']);
        $this->assertFalse($wrong['missing']);

        $right = QuizGrader::grade(collect([$order, $spots]), [
            8 => '0,1',
            9 => '1,0',
        ]);

        $this->assertTrue($right['passed']);
        $this->assertSame(100.0, $right['score']);

        $missing = QuizGrader::grade(collect([$order, $spots]), [
            8 => '0',
            9 => '0',
        ]);

        $this->assertTrue($missing['missing']);
    }
}
