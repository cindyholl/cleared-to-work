<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int|null $recorded_by
 * @property string $kind
 * @property string $status
 * @property int $amount_cents
 * @property string $currency
 * @property int $quantity
 * @property string|null $reason
 * @property string|null $stripe_checkout_session_id
 * @property string|null $stripe_payment_intent_id
 * @property string|null $stripe_invoice_id
 * @property Carbon|null $paid_at
 * @property Carbon|null $created_at
 */
#[ScopedBy(CompanyScope::class)]
class Payment extends Model
{
    public const KIND_YEARLY = 'yearly';

    public const KIND_SEATS = 'seats';

    public const KIND_COMPLIMENTARY = 'complimentary';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'recorded_by',
        'kind',
        'status',
        'amount_cents',
        'currency',
        'quantity',
        'reason',
        'stripe_checkout_session_id',
        'stripe_payment_intent_id',
        'stripe_invoice_id',
        'paid_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
