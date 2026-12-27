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
 * @property int $user_id
 * @property int $learning_path_module_id
 * @property int $policy_signoff_id
 * @property int $pack
 * @property string $status
 * @property list<string>|null $missing_fields
 * @property CarbonImmutable|null $held_notice_sent_at
 * @property CarbonImmutable|null $sent_at
 */
#[ScopedBy(CompanyScope::class)]
class ModuleCompletionMail extends Model
{
    public const STATUS_HELD = 'held';

    public const STATUS_SENT = 'sent';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'assignment_id',
        'user_id',
        'learning_path_module_id',
        'policy_signoff_id',
        'pack',
        'status',
        'missing_fields',
        'held_notice_sent_at',
        'sent_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'missing_fields' => 'array',
            'held_notice_sent_at' => 'datetime',
            'sent_at' => 'datetime',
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
     * @return BelongsTo<PolicySignoff, $this>
     */
    public function policySignoff(): BelongsTo
    {
        return $this->belongsTo(PolicySignoff::class);
    }
}
