<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $starter_lesson_id
 * @property int $position
 * @property string $title
 * @property string|null $audio_path
 * @property string|null $audio_original_name
 * @property int|null $duration_ms
 * @property string|null $cover_path
 * @property string|null $captions_path
 * @property string|null $captions_original_name
 * @property string|null $background_path
 * @property string|null $transcript
 * @property bool $phone_needed
 * @property string|null $recap
 */
class StarterAudioSection extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'starter_lesson_id',
        'position',
        'title',
        'audio_path',
        'audio_original_name',
        'duration_ms',
        'cover_path',
        'captions_path',
        'captions_original_name',
        'background_path',
        'transcript',
        'phone_needed',
        'recap',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'phone_needed' => 'boolean',
            'duration_ms' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StarterLesson, $this>
     */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(StarterLesson::class, 'starter_lesson_id');
    }

    /**
     * @return HasMany<StarterAudioCue, $this>
     */
    public function cues(): HasMany
    {
        return $this->hasMany(StarterAudioCue::class)->orderBy('start_ms')->orderBy('position');
    }
}
