<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Database\Factories\LessonFeedbackFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $company_id
 * @property int|null $user_id
 * @property int|null $assignment_id
 * @property int|null $learning_path_id
 * @property int|null $lesson_id
 * @property int|null $stars
 * @property bool $skipped
 * @property string $lesson_type
 * @property Carbon $rated_at
 * @property Carbon|null $anonymised_at
 */
#[ScopedBy(CompanyScope::class)]
class LessonFeedback extends Model
{
    /** @use HasFactory<LessonFeedbackFactory> */
    use HasFactory;

    protected $table = 'lesson_feedback';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'user_id',
        'assignment_id',
        'learning_path_id',
        'lesson_id',
        'stars',
        'skipped',
        'lesson_type',
        'rated_at',
        'anonymised_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stars' => 'integer',
            'skipped' => 'boolean',
            'rated_at' => 'datetime',
            'anonymised_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<Lesson, $this>
     */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /**
     * @return BelongsTo<Assignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }
}
