<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $starter_path_module_id
 * @property string $title
 * @property int $position
 */
class StarterPathPart extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'starter_path_module_id',
        'title',
        'position',
    ];

    /**
     * @return BelongsTo<StarterPathModule, $this>
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(StarterPathModule::class, 'starter_path_module_id');
    }

    /**
     * @return HasMany<StarterPathItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(StarterPathItem::class)->orderBy('position');
    }
}
