<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $assignment_id
 * @property int $audio_section_id
 * @property int $position_ms
 * @property int $furthest_ms
 * @property list<array{0: int, 1: int}>|null $played_ranges
 * @property Carbon|null $transcript_confirmed_at
 * @property Carbon|null $phone_needed_viewed_at
 * @property float|null $quiz_score
 * @property Carbon|null $quiz_passed_at
 * @property Carbon|null $completed_at
 */
#[ScopedBy(CompanyScope::class)]
class AudioSectionProgress extends Model
{
    protected $table = 'audio_section_progress';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'assignment_id',
        'learning_path_id',
        'lesson_id',
        'audio_section_id',
        'user_id',
        'position_ms',
        'furthest_ms',
        'played_ranges',
        'transcript_confirmed_at',
        'phone_needed_viewed_at',
        'quiz_score',
        'quiz_passed_at',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'played_ranges' => 'array',
            'quiz_score' => 'float',
            'transcript_confirmed_at' => 'datetime',
            'phone_needed_viewed_at' => 'datetime',
            'quiz_passed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<AudioSection, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(AudioSection::class, 'audio_section_id');
    }
}
