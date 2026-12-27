<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $starter_audio_section_id
 * @property int $start_ms
 * @property int $end_ms
 * @property string $type
 * @property string|null $content
 * @property string|null $image_path
 */
class StarterAudioCue extends Model
{
    public const TYPE_WORDS = 'words';

    public const TYPE_IMAGE = 'image';

    public const TYPE_CAPTION = 'caption';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'starter_audio_section_id',
        'start_ms',
        'end_ms',
        'type',
        'content',
        'image_path',
        'position',
    ];

    /**
     * @return BelongsTo<StarterAudioSection, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(StarterAudioSection::class, 'starter_audio_section_id');
    }
}
