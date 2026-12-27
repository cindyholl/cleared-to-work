<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $company_id
 * @property int $lesson_id
 * @property int $position
 * @property string $title
 * @property string|null $audio_path
 * @property int|null $duration_ms
 * @property string|null $cover_path
 * @property string|null $captions_path
 * @property string|null $captions_original_name
 * @property string|null $background_path
 * @property string|null $transcript
 * @property bool $phone_needed
 * @property string|null $recap
 */
#[ScopedBy(CompanyScope::class)]
class AudioSection extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'lesson_id',
        'starter_audio_section_id',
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
     * @return BelongsTo<Lesson, $this>
     */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /**
     * @return HasMany<AudioCue, $this>
     */
    public function cues(): HasMany
    {
        return $this->hasMany(AudioCue::class)->orderBy('start_ms')->orderBy('position');
    }

    /**
     * @return HasMany<AudioQuizQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(AudioQuizQuestion::class)->orderBy('position');
    }
}
