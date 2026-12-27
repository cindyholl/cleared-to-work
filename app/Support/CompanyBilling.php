<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Payment;

class CompanyBilling
{
    public static function planLabel(Company $company): string
    {
        return (string) config('billing.plans.'.$company->plan.'.label', 'Standard');
    }

    public static function yearlyCents(Company $company): int
    {
        return (int) config('billing.plans.'.$company->plan.'.yearly_cents', 79500);
    }

    public static function seatCents(Company $company): int
    {
        return (int) config('billing.plans.'.$company->plan.'.seat_cents', 2500);
    }

    public static function money(int $cents): string
    {
        $decimals = $cents % 100 === 0 ? 0 : 2;

        return '$'.number_format($cents / 100, $decimals);
    }

    public static function statusLabel(Company $company): string
    {
        self::syncTrial($company);

        return match ($company->billing_status) {
            Company::BILLING_CURRENT => 'Current',
            Company::BILLING_OVERDUE => 'Overdue',
            Company::BILLING_TRIAL => 'Free trial',
            Company::BILLING_TRIAL_ENDED => 'Trial ended',
            default => 'Not started',
        };
    }

    public static function isCurrent(Company $company): bool
    {
        return $company->billing_status === Company::BILLING_CURRENT;
    }

    public static function syncTrial(Company $company): void
    {
        if ($company->billing_status !== Company::BILLING_TRIAL) {
            return;
        }

        if ($company->trial_ends_at !== null && $company->trial_ends_at->isFuture()) {
            return;
        }

        $company->forceFill([
            'billing_status' => Company::BILLING_TRIAL_ENDED,
        ])->save();

        LessonFeedbackAnonymiser::forCompany($company);
    }

    public static function isTrialActive(Company $company): bool
    {
        self::syncTrial($company);

        return $company->billing_status === Company::BILLING_TRIAL
            && $company->trial_ends_at !== null
            && $company->trial_ends_at->isFuture();
    }

    public static function canInvite(Company $company): bool
    {
        return self::isCurrent($company) || self::isTrialActive($company);
    }

    public static function canAssign(Company $company): bool
    {
        return self::canInvite($company);
    }

    public static function canUploadScorm(Company $company): bool
    {
        return self::isCurrent($company);
    }

    public static function canUsePrefilledPath(Company $company): bool
    {
        return self::isCurrent($company);
    }

    public static function starterAccess(Company $company): string
    {
        self::syncTrial($company);

        if (self::isTrialActive($company)) {
            return 'preview';
        }

        if ($company->billing_status === Company::BILLING_TRIAL_ENDED) {
            return 'locked';
        }

        return 'full';
    }

    public static function needsPaidSeat(Company $company): bool
    {
        return ! self::isTrialActive($company);
    }

    public static function startTrial(Company $company): void
    {
        $company->forceFill([
            'billing_status' => Company::BILLING_TRIAL,
            'trial_ends_at' => now()->addDays(Company::TRIAL_DAYS),
            'paid_seats' => 0,
        ])->save();
    }

    /**
     * @return array{paid: int, used: int, held: int, free: int, minimum: int}
     */
    public static function seats(Company $company): array
    {
        $used = Membership::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('role', Membership::ROLE_EMPLOYEE)
            ->count();

        $held = Invitation::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('role', Membership::ROLE_EMPLOYEE)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->count();

        $paid = $company->paid_seats;
        $free = max(0, $paid - $used - $held);

        return [
            'paid' => $paid,
            'used' => $used,
            'held' => $held,
            'free' => $free,
            'minimum' => $used + $held,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function summary(Company $company): array
    {
        $seats = self::seats($company);

        self::syncTrial($company);

        return [
            'plan' => $company->plan,
            'plan_label' => self::planLabel($company),
            'billing_status' => $company->billing_status,
            'billing_status_label' => self::statusLabel($company),
            'renewal_date' => $company->renewal_date?->toDateString(),
            'trial_ends_at' => $company->trial_ends_at?->toDateString(),
            'yearly_fee' => self::money(self::yearlyCents($company)),
            'seat_fee' => self::money(self::seatCents($company)),
            'yearly_cents' => self::yearlyCents($company),
            'seat_cents' => self::seatCents($company),
            'seats_paid' => $seats['paid'],
            'seats_used' => $seats['used'],
            'seats_held' => $seats['held'],
            'seats_free' => $seats['free'],
            'seats_minimum' => $seats['minimum'],
            'can_invite' => self::canInvite($company),
            'can_assign' => self::canAssign($company),
            'can_upload_scorm' => self::canUploadScorm($company),
            'can_use_prefilled_path' => self::canUsePrefilledPath($company),
            'needs_paid_seat' => self::needsPaidSeat($company),
            'stripe_ready' => filled(config('billing.stripe_secret')),
        ];
    }

    public static function markYearlyPaid(Company $company, ?Payment $payment = null): void
    {
        $company->forceFill([
            'billing_status' => Company::BILLING_CURRENT,
            'renewal_date' => now()->addYear()->toDateString(),
            'paid_access_ended_at' => null,
        ])->save();

        if ($payment !== null && $payment->status !== Payment::STATUS_PAID) {
            $payment->forceFill([
                'status' => Payment::STATUS_PAID,
                'paid_at' => now(),
            ])->save();
        }
    }

    public static function addPaidSeats(Company $company, int $quantity, ?Payment $payment = null): void
    {
        $company->forceFill([
            'paid_seats' => $company->paid_seats + $quantity,
        ])->save();

        if ($payment !== null && $payment->status !== Payment::STATUS_PAID) {
            $payment->forceFill([
                'status' => Payment::STATUS_PAID,
                'paid_at' => now(),
            ])->save();
        }
    }

    public static function markOverdue(Company $company): void
    {
        if ($company->billing_status === Company::BILLING_NOT_STARTED) {
            return;
        }

        $company->forceFill([
            'billing_status' => Company::BILLING_OVERDUE,
        ])->save();
    }

    public static function markPaidAccessEnded(Company $company): void
    {
        if ($company->billing_status === Company::BILLING_NOT_STARTED) {
            return;
        }

        $company->forceFill([
            'billing_status' => Company::BILLING_OVERDUE,
            'paid_access_ended_at' => $company->paid_access_ended_at ?? now(),
        ])->save();

        LessonFeedbackAnonymiser::forCompany($company);
    }
}
