<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $starter_lesson_id
 * @property int $position
 * @property string $kind
 * @property string $prompt
 * @property list<string>|null $choices
 * @property int|null $correct_index
 * @property list<string>|null $accepted_answers
 * @property string|null $feedback
 * @property string|null $image_path
 * @property list<array{x: float, y: float, label: string, feedback: string}>|null $spots
 */
class StarterQuizQuestion extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'starter_lesson_id',
        'position',
        'kind',
        'prompt',
        'choices',
        'correct_index',
        'accepted_answers',
        'feedback',
        'image_path',
        'spots',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'choices' => 'array',
            'correct_index' => 'integer',
            'accepted_answers' => 'array',
            'spots' => 'array',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StarterLesson, $this>
     */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(StarterLesson::class, 'starter_lesson_id');
    }
}
