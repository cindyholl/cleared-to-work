<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $lesson_id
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
#[ScopedBy(CompanyScope::class)]
class LessonQuizQuestion extends Model
{
    public const KIND_CHOICE = 'choice';

    public const KIND_TRUE_FALSE = 'true_false';

    public const KIND_BLANK = 'blank';

    public const KIND_RATING = 'rating';

    public const KIND_ORDER = 'order';

    public const KIND_SPOTS = 'spots';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'lesson_id',
        'starter_quiz_question_id',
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

    public function isScored(): bool
    {
        return $this->kind !== self::KIND_RATING;
    }

    /**
     * @return BelongsTo<Lesson, $this>
     */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
