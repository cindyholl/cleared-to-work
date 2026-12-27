<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $audio_section_id
 * @property string $prompt
 * @property list<string> $choices
 * @property int $correct_index
 */
#[ScopedBy(CompanyScope::class)]
class AudioQuizQuestion extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'audio_section_id',
        'position',
        'prompt',
        'choices',
        'correct_index',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'choices' => 'array',
            'correct_index' => 'integer',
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
