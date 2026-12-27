<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use App\Support\SymbolLesson;
use Database\Factories\LessonFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $company_id
 * @property string $title
 * @property bool $hide_title
 * @property string $type
 * @property bool $locked
 * @property bool $starter_text_saved
 * @property int|null $starter_lesson_id
 * @property int $content_version
 */
#[ScopedBy(CompanyScope::class)]
class Lesson extends Model
{
    /** @use HasFactory<LessonFactory> */
    use HasFactory;

    public const TYPE_TEXT = 'text';

    public const TYPE_VIDEO = 'video';

    public const TYPE_LINK = 'link';

    public const TYPE_SCORM = 'scorm';

    public const TYPE_AUDIO = 'audio';

    public const TYPE_QUIZ = 'quiz';

    public const TYPE_POLICY = 'policy';

    public const TYPE_REFERENCE = 'reference';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'title',
        'hide_title',
        'type',
        'locked',
        'starter_text_saved',
        'starter_lesson_id',
        'body',
        'url',
        'provider',
        'scorm_version',
        'scorm_launch_path',
        'scorm_disk_path',
        'scorm_original_name',
        'content_version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'content_version' => 'integer',
            'locked' => 'boolean',
            'hide_title' => 'boolean',
            'starter_text_saved' => 'boolean',
        ];
    }

    public function companyCanEditStarterText(): bool
    {
        return $this->locked
            && $this->starter_lesson_id !== null
            && $this->type === self::TYPE_TEXT
            && ! SymbolLesson::matches($this);
    }

    public function countsTowardProgress(): bool
    {
        return $this->type !== self::TYPE_REFERENCE;
    }

    public function bumpContentVersion(): void
    {
        $this->increment('content_version');
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return HasMany<AudioSection, $this>
     */
    public function audioSections(): HasMany
    {
        return $this->hasMany(AudioSection::class)->orderBy('position');
    }

    /**
     * @return HasMany<LessonQuizQuestion, $this>
     */
    public function quizQuestions(): HasMany
    {
        return $this->hasMany(LessonQuizQuestion::class)->orderBy('position');
    }

    /**
     * @return HasMany<LearningPathLesson, $this>
     */
    public function pathLessons(): HasMany
    {
        return $this->hasMany(LearningPathLesson::class);
    }

    /**
     * @return HasMany<AudioSection, $this>
     */
    public function sections(): HasMany
    {
        return $this->audioSections();
    }
}
