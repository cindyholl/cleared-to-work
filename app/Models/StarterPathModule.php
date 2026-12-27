<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $starter_path_id
 * @property string $title
 * @property int $position
 */
class StarterPathModule extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'starter_path_id',
        'title',
        'position',
    ];

    /**
     * @return BelongsTo<StarterPath, $this>
     */
    public function starterPath(): BelongsTo
    {
        return $this->belongsTo(StarterPath::class);
    }

    /**
     * @return HasMany<StarterPathPart, $this>
     */
    public function parts(): HasMany
    {
        return $this->hasMany(StarterPathPart::class)->orderBy('position');
    }

    /**
     * @return HasMany<StarterPathItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(StarterPathItem::class)->orderBy('position');
    }
}
