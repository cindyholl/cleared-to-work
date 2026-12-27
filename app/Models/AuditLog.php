<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Database\Factories\AuditLogFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ScopedBy(CompanyScope::class)]
class AuditLog extends Model
{
    /** @use HasFactory<AuditLogFactory> */
    use HasFactory;

    public const ACTION_EMAIL_CORRECTED = 'email_corrected';

    public const ACTION_PROGRESS_RESET = 'progress_reset';

    public const ACTION_LESSON_MARKED = 'lesson_marked';

    public const ACTION_PLAN_CHANGED = 'plan_changed';

    public const ACTION_SEATS_GRANTED = 'seats_granted';

    public const ACTION_SEATS_REDUCED = 'seats_reduced';

    public const ACTION_PERSON_UPDATED = 'person_updated';

    public const ACTION_PASSWORD_SET = 'password_set';

    public const ACTION_PASSWORD_RESET_SENT = 'password_reset_sent';

    public const ACTION_PERSON_ARCHIVED = 'person_archived';

    public const ACTION_PERSON_RESTORED = 'person_restored';

    public const ACTION_PERSON_REMOVED = 'person_removed';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'user_id',
        'changed_by',
        'action',
        'old_email',
        'new_email',
        'details',
    ];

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
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
