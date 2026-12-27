<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Database\Factories\LearningPathLessonFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $learning_path_id
 * @property int|null $learning_path_module_id
 * @property int|null $learning_path_part_id
 * @property int|null $lesson_id
 * @property int|null $starter_path_item_id
 * @property string $kind
 * @property string|null $title
 * @property int $position
 * @property-read Lesson|null $lesson
 */
#[ScopedBy(CompanyScope::class)]
class LearningPathLesson extends Model
{
    /** @use HasFactory<LearningPathLessonFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    public const KIND_LESSON = 'lesson';

    public const KIND_HEADING = 'heading';

    public const KIND_SUBHEADING = 'subheading';

    public const KIND_BREAK = 'break';

    public static function isTitleMarker(string $kind): bool
    {
        return in_array($kind, [self::KIND_HEADING, self::KIND_SUBHEADING], true);
    }

    protected $fillable = [
        'company_id',
        'learning_path_id',
        'learning_path_module_id',
        'learning_path_part_id',
        'lesson_id',
        'starter_path_item_id',
        'kind',
        'title',
        'position',
    ];

    public function isLesson(): bool
    {
        return $this->lesson_id !== null;
    }

    /**
     * @return BelongsTo<LearningPath, $this>
     */
    public function learningPath(): BelongsTo
    {
        return $this->belongsTo(LearningPath::class);
    }

    /**
     * @return BelongsTo<Lesson, $this>
     */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
