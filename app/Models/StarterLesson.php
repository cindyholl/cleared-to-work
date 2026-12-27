<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $title
 * @property bool $hide_title
 * @property string $type
 * @property string|null $body
 * @property string|null $url
 * @property string|null $provider
 * @property string|null $scorm_version
 * @property string|null $scorm_launch_path
 * @property string|null $scorm_disk_path
 * @property string|null $scorm_original_name
 * @property int $content_version
 */
class StarterLesson extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'hide_title',
        'type',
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
            'hide_title' => 'boolean',
        ];
    }

    public function bumpContentVersion(): void
    {
        $this->increment('content_version');
    }

    public function isReference(): bool
    {
        return $this->type === Lesson::TYPE_REFERENCE;
    }

    /**
     * @return HasMany<StarterAudioSection, $this>
     */
    public function audioSections(): HasMany
    {
        return $this->hasMany(StarterAudioSection::class)->orderBy('position');
    }

    /**
     * @return HasMany<StarterQuizQuestion, $this>
     */
    public function quizQuestions(): HasMany
    {
        return $this->hasMany(StarterQuizQuestion::class)->orderBy('position');
    }
}
