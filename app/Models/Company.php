<?php

namespace App\Models;

use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $subdomain
 * @property string|null $logo
 * @property string|null $colour
 * @property string|null $contact_email
 * @property string|null $contact_role
 * @property string|null $contact_name
 * @property string|null $contact_phone
 * @property string|null $sds_location
 * @property string|null $eyewash_location
 * @property string|null $owner_name
 * @property string|null $owner_phone
 * @property string|null $safety_rep
 * @property string|null $first_aid
 * @property Carbon|null $policy_date
 * @property string|null $policy_records_email
 * @property string $status
 * @property Carbon|null $renewal_date
 * @property string $plan
 * @property string $billing_status
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $paid_access_ended_at
 * @property int $paid_seats
 * @property string|null $stripe_customer_id
 * @property string|null $stripe_subscription_id
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    public const PLAN_STANDARD = 'standard';

    public const PLAN_FOUNDING = 'founding';

    public const BILLING_NOT_STARTED = 'not_started';

    public const BILLING_TRIAL = 'trial';

    public const BILLING_TRIAL_ENDED = 'trial_ended';

    public const BILLING_CURRENT = 'current';

    public const BILLING_OVERDUE = 'overdue';

    public const TRIAL_DAYS = 7;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'subdomain',
        'logo',
        'colour',
        'contact_email',
        'contact_role',
        'contact_name',
        'contact_phone',
        'sds_location',
        'eyewash_location',
        'owner_name',
        'owner_phone',
        'safety_rep',
        'first_aid',
        'policy_date',
        'policy_records_email',
        'status',
        'renewal_date',
        'plan',
        'billing_status',
        'trial_ends_at',
        'paid_access_ended_at',
        'paid_seats',
        'stripe_customer_id',
        'stripe_subscription_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'renewal_date' => 'date',
            'policy_date' => 'date',
            'trial_ends_at' => 'datetime',
            'paid_access_ended_at' => 'datetime',
            'paid_seats' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'subdomain';
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * @return HasMany<Invitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    /**
     * @return HasMany<Lesson, $this>
     */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }

    /**
     * @return HasMany<LearningPath, $this>
     */
    public function learningPaths(): HasMany
    {
        return $this->hasMany(LearningPath::class);
    }

    /**
     * @return HasMany<Assignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    /**
     * @return HasMany<LessonProgress, $this>
     */
    public function lessonProgress(): HasMany
    {
        return $this->hasMany(LessonProgress::class);
    }

    /**
     * @return HasMany<Certificate, $this>
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    /**
     * @return HasMany<PathCertificate, $this>
     */
    public function pathCertificates(): HasMany
    {
        return $this->hasMany(PathCertificate::class);
    }

    /**
     * @return HasMany<PolicySignoff, $this>
     */
    public function policySignoffs(): HasMany
    {
        return $this->hasMany(PolicySignoff::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<TrainingMessage, $this>
     */
    public function trainingMessages(): HasMany
    {
        return $this->hasMany(TrainingMessage::class);
    }
}
