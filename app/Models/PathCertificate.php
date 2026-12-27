<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Database\Factories\PathCertificateFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int $assignment_id
 * @property int $user_id
 * @property int $learning_path_id
 * @property string $signed_name
 * @property Carbon $signed_at
 * @property string $terms_html
 * @property list<array<string, mixed>> $lessons
 * @property-read User $user
 * @property-read LearningPath $learningPath
 * @property-read Company $company
 */
#[ScopedBy(CompanyScope::class)]
class PathCertificate extends Model
{
    /** @use HasFactory<PathCertificateFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'assignment_id',
        'user_id',
        'learning_path_id',
        'signed_name',
        'signed_at',
        'terms_html',
        'lessons',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
            'lessons' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<LearningPath, $this>
     */
    public function learningPath(): BelongsTo
    {
        return $this->belongsTo(LearningPath::class);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<Assignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }
}
