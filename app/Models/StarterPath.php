<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $title
 * @property int $content_version
 * @property Carbon|null $published_at
 */
class StarterPath extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'content_version',
        'published_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'content_version' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<StarterPathItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(StarterPathItem::class)->orderBy('position');
    }

    /**
     * @return HasMany<StarterPathModule, $this>
     */
    public function modules(): HasMany
    {
        return $this->hasMany(StarterPathModule::class)->orderBy('position');
    }
}
