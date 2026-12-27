<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property array<string, mixed>|null $answers
 * @property float|null $score
 * @property Carbon|null $passed_at
 */
#[ScopedBy(CompanyScope::class)]
class LessonQuizProgress extends Model
{
    protected $table = 'lesson_quiz_progress';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'assignment_id',
        'learning_path_id',
        'lesson_id',
        'user_id',
        'answers',
        'score',
        'passed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'score' => 'float',
            'passed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Assignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    /**
     * @return BelongsTo<Lesson, $this>
     */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
