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
 * @property int $learning_path_id
 * @property int|null $starter_path_module_id
 * @property string $title
 * @property int $position
 */
#[ScopedBy(CompanyScope::class)]
class LearningPathModule extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'learning_path_id',
        'starter_path_module_id',
        'title',
        'position',
    ];

    /**
     * @return BelongsTo<LearningPath, $this>
     */
    public function learningPath(): BelongsTo
    {
        return $this->belongsTo(LearningPath::class);
    }

    /**
     * @return HasMany<LearningPathPart, $this>
     */
    public function parts(): HasMany
    {
        return $this->hasMany(LearningPathPart::class)->orderBy('position');
    }
}
