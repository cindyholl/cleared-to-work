<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $learning_path_module_id
 * @property int|null $starter_path_part_id
 * @property string $title
 * @property int $position
 */
#[ScopedBy(CompanyScope::class)]
class LearningPathPart extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'learning_path_module_id',
        'starter_path_part_id',
        'title',
        'position',
    ];

    /**
     * @return BelongsTo<LearningPathModule, $this>
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(LearningPathModule::class, 'learning_path_module_id');
    }
}
