<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Database\Factories\TrainingMessageFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ScopedBy(CompanyScope::class)]
class TrainingMessage extends Model
{
    /** @use HasFactory<TrainingMessageFactory> */
    use HasFactory;

    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_TEXT = 'text';

    public const KIND_ASSIGNED = 'assigned';

    public const KIND_REMINDER = 'reminder';

    public const STATUS_SENT = 'sent';

    public const STATUS_LOGGED = 'logged';

    public const STATUS_SKIPPED = 'skipped';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'user_id',
        'assignment_id',
        'channel',
        'kind',
        'recipient',
        'subject',
        'body',
        'status',
        'skip_reason',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Assignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
