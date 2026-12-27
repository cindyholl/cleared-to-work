<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Database\Factories\LessonProgressFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $lesson_id
 * @property string|null $recorded_by
 * @property Carbon|null $completed_at
 */
#[ScopedBy(CompanyScope::class)]
class LessonProgress extends Model
{
    /** @use HasFactory<LessonProgressFactory> */
    use HasFactory;

    public const STATUS_COMPLETED = 'completed';

    public const RECORDED_BY_EMPLOYEE = 'employee';

    public const RECORDED_BY_SCORM = 'scorm';

    public const RECORDED_BY_AUDIO = 'audio';

    public const RECORDED_BY_QUIZ = 'quiz';

    public const RECORDED_BY_POLICY = 'policy';

    public const RECORDED_BY_PLATFORM = 'platform';

    protected $table = 'lesson_progress';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'assignment_id',
        'learning_path_id',
        'lesson_id',
        'user_id',
        'status',
        'recorded_by',
        'score',
        'content_version',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
            'score' => 'float',
            'content_version' => 'integer',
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
