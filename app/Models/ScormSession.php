<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed>|null $cmi
 * @property string|null $lesson_status
 * @property float|null $score
 */
#[ScopedBy(CompanyScope::class)]
class ScormSession extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'assignment_id',
        'learning_path_id',
        'lesson_id',
        'user_id',
        'cmi',
        'lesson_status',
        'score',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cmi' => 'array',
            'score' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Assignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    /**
     * @return BelongsTo<Lesson, $this>
     */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
