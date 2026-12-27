<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $assignment_id
 * @property int $lesson_id
 * @property int $user_id
 * @property string|null $signed_name
 * @property string|null $signature_path
 * @property CarbonImmutable|null $reached_end_at
 * @property CarbonImmutable|null $signed_at
 */
#[ScopedBy(CompanyScope::class)]
class PolicySignoff extends Model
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
        'reached_end_at',
        'signed_name',
        'signature_path',
        'signed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reached_end_at' => 'datetime',
            'signed_at' => 'datetime',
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
