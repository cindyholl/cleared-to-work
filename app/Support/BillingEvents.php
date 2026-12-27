<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Payment;
use Illuminate\Support\Carbon;

class BillingEvents
{
    /**
     * @param  array<string, mixed>  $event
     */
    public static function handle(array $event): void
    {
        $type = $event['type'] ?? null;
        $object = $event['data']['object'] ?? null;

        if (! is_string($type) || ! is_array($object)) {
            return;
        }

        match ($type) {
            'checkout.session.completed' => self::checkoutCompleted($object),
            'invoice.paid' => self::invoicePaid($object),
            'invoice.payment_failed' => self::invoiceFailed($object),
            'customer.subscription.deleted' => self::subscriptionEnded($object),
            'customer.subscription.updated' => self::subscriptionUpdated($object),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $session
     */
    public static function checkoutCompleted(array $session): void
    {
        $paymentId = $session['metadata']['payment_id'] ?? null;
        $companyId = $session['metadata']['company_id'] ?? $session['client_reference_id'] ?? null;

        if (! is_numeric($paymentId) || ! is_numeric($companyId)) {
            return;
        }

        $company = Company::query()->find((int) $companyId);
        $payment = Payment::query()->withoutGlobalScopes()->find((int) $paymentId);

        if ($company === null || $payment === null || $payment->company_id !== $company->id) {
            return;
        }

        if (($session['payment_status'] ?? null) !== 'paid' && ($session['status'] ?? null) !== 'complete') {
            return;
        }

        $customer = $session['customer'] ?? null;
        $subscription = $session['subscription'] ?? null;

        $company->forceFill([
            'stripe_customer_id' => is_string($customer) ? $customer : $company->stripe_customer_id,
            'stripe_subscription_id' => is_string($subscription) ? $subscription : $company->stripe_subscription_id,
        ])->save();

        if (is_string($session['id'] ?? null)) {
            $payment->forceFill([
                'stripe_checkout_session_id' => $session['id'],
            ])->save();
        }

        if ($payment->kind === Payment::KIND_YEARLY) {
            CompanyBilling::markYearlyPaid($company, $payment);

            return;
        }

        if ($payment->kind === Payment::KIND_SEATS) {
            if ($payment->status === Payment::STATUS_PAID) {
                return;
            }

            CompanyBilling::addPaidSeats($company, $payment->quantity, $payment);
        }
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private static function invoicePaid(array $invoice): void
    {
        $subscription = $invoice['subscription'] ?? null;
        $invoiceId = $invoice['id'] ?? null;
        $reason = $invoice['billing_reason'] ?? null;

        if (! is_string($subscription) || $subscription === '') {
            return;
        }

        $company = Company::query()->where('stripe_subscription_id', $subscription)->first();

        if ($company === null) {
            return;
        }

        if ($reason === 'subscription_cycle') {
            CompanyBilling::markYearlyPaid($company);

            if (is_string($invoiceId) && $invoiceId !== '') {
                Payment::query()->withoutGlobalScopes()->firstOrCreate(
                    ['stripe_invoice_id' => $invoiceId],
                    [
                        'company_id' => $company->id,
                        'kind' => Payment::KIND_YEARLY,
                        'status' => Payment::STATUS_PAID,
                        'amount_cents' => (int) ($invoice['amount_paid'] ?? CompanyBilling::yearlyCents($company)),
                        'currency' => 'cad',
                        'quantity' => 1,
                        'paid_at' => Carbon::now(),
                    ],
                );
            }

            return;
        }

        CompanyBilling::markYearlyPaid($company);
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private static function invoiceFailed(array $invoice): void
    {
        $subscription = $invoice['subscription'] ?? null;

        if (! is_string($subscription) || $subscription === '') {
            return;
        }

        $company = Company::query()->where('stripe_subscription_id', $subscription)->first();

        if ($company !== null) {
            CompanyBilling::markOverdue($company);
        }
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private static function subscriptionEnded(array $subscription): void
    {
        $id = $subscription['id'] ?? null;

        if (! is_string($id) || $id === '') {
            return;
        }

        $company = Company::query()->where('stripe_subscription_id', $id)->first();

        if ($company !== null) {
            CompanyBilling::markPaidAccessEnded($company);
        }
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private static function subscriptionUpdated(array $subscription): void
    {
        $id = $subscription['id'] ?? null;
        $status = $subscription['status'] ?? null;

        if (! is_string($id) || $id === '') {
            return;
        }

        $company = Company::query()->where('stripe_subscription_id', $id)->first();

        if ($company === null) {
            return;
        }

        if (in_array($status, ['canceled', 'incomplete_expired'], true)) {
            CompanyBilling::markPaidAccessEnded($company);

            return;
        }

        if (in_array($status, ['past_due', 'unpaid'], true)) {
            CompanyBilling::markOverdue($company);

            return;
        }

        if (in_array($status, ['active', 'trialing'], true)) {
            CompanyBilling::markYearlyPaid($company);
        }
    }
}
