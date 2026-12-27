<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Database\Factories\LearningPathFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $company_id
 * @property string $title
 * @property bool $is_starter
 * @property int|null $starter_path_id
 * @property string|null $terms_html
 */
#[ScopedBy(CompanyScope::class)]
class LearningPath extends Model
{
    /** @use HasFactory<LearningPathFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'title',
        'is_starter',
        'starter_path_id',
        'deadline_days',
        'terms_html',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deadline_days' => 'integer',
            'is_starter' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return HasMany<LearningPathLesson, $this>
     */
    public function pathLessons(): HasMany
    {
        return $this->hasMany(LearningPathLesson::class)->orderBy('position');
    }

    /**
     * @return HasMany<LearningPathModule, $this>
     */
    public function modules(): HasMany
    {
        return $this->hasMany(LearningPathModule::class)->orderBy('position');
    }

    /**
     * @return HasMany<Assignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }
}
