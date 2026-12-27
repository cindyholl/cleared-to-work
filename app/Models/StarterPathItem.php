<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $starter_path_id
 * @property int|null $starter_path_module_id
 * @property int|null $starter_path_part_id
 * @property int|null $starter_lesson_id
 * @property string $kind
 * @property string|null $title
 * @property int $position
 * @property-read StarterLesson|null $lesson
 */
class StarterPathItem extends Model
{
    public const KIND_LESSON = 'lesson';

    public const KIND_HEADING = 'heading';

    public const KIND_SUBHEADING = 'subheading';

    public const KIND_BREAK = 'break';

    public static function isTitleMarker(string $kind): bool
    {
        return in_array($kind, [self::KIND_HEADING, self::KIND_SUBHEADING], true);
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'starter_path_id',
        'starter_path_module_id',
        'starter_path_part_id',
        'starter_lesson_id',
        'kind',
        'title',
        'position',
    ];

    public function isLesson(): bool
    {
        return $this->starter_lesson_id !== null;
    }

    /**
     * @return BelongsTo<StarterPath, $this>
     */
    public function starterPath(): BelongsTo
    {
        return $this->belongsTo(StarterPath::class);
    }

    /**
     * @return BelongsTo<StarterLesson, $this>
     */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(StarterLesson::class, 'starter_lesson_id');
    }
}
