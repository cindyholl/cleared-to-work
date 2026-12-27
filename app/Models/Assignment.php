<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Database\Factories\AssignmentFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property int $learning_path_id
 * @property int $assigned_by
 * @property int $repeat_number
 * @property Carbon|null $due_date
 * @property Carbon|null $created_at
 * @property-read User $user
 * @property-read LearningPath $learningPath
 */
#[ScopedBy(CompanyScope::class)]
class Assignment extends Model
{
    /** @use HasFactory<AssignmentFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'learning_path_id',
        'user_id',
        'assigned_by',
        'due_date',
        'repeat_number',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<LearningPath, $this>
     */
    public function learningPath(): BelongsTo
    {
        return $this->belongsTo(LearningPath::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /**
     * @return HasMany<LessonProgress, $this>
     */
    public function lessonProgress(): HasMany
    {
        return $this->hasMany(LessonProgress::class, 'assignment_id');
    }

    /**
     * @return HasOne<PathCertificate, $this>
     */
    public function pathCertificate(): HasOne
    {
        return $this->hasOne(PathCertificate::class);
    }
}
