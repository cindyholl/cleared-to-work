<?php

namespace App\Http\Controllers;

use App\Http\Requests\BuySeatsRequest;
use App\Http\Requests\GrantSeatsRequest;
use App\Http\Requests\ReduceSeatsRequest;
use App\Http\Requests\UpdateCompanyPlanRequest;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Payment;
use App\Support\BillingEvents;
use App\Support\CompanyBilling;
use App\Support\StripeCheckout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class BillingController extends Controller
{
    public function show(Request $request, Company $company, StripeCheckout $checkout): Response
    {
        $user = $request->user();
        abort_unless($user !== null && $user->can('manageTraining', $company), 404);

        $sessionId = $request->query('session_id');

        if (is_string($sessionId) && $sessionId !== '' && $checkout->configured()) {
            try {
                BillingEvents::checkoutCompleted($checkout->session($sessionId)->toArray());
                $company->refresh();
            } catch (\Throwable) {
                // The webhook can still finish the payment if this lookup fails.
            }
        }

        return Inertia::render('companies/subscription', [
            'company' => [
                'name' => $company->name,
                'subdomain' => $company->subdomain,
            ],
            'billing' => CompanyBilling::summary($company),
            'canManagePlan' => $user->isPlatformOwner(),
            'hasStripeCustomer' => filled($company->stripe_customer_id),
            'localCheckout' => app()->environment(['local', 'testing']) && ! filled(config('billing.stripe_secret')),
            'payments' => Payment::query()
                ->where('company_id', $company->id)
                ->orderByDesc('id')
                ->get()
                ->map(fn (Payment $payment) => [
                    'id' => $payment->id,
                    'kind' => $this->kindLabel($payment),
                    'status' => $payment->status === Payment::STATUS_PAID ? 'Paid' : ($payment->status === Payment::STATUS_FAILED ? 'Failed' : 'Pending'),
                    'amount' => CompanyBilling::money($payment->amount_cents),
                    'quantity' => $payment->quantity,
                    'reason' => $payment->reason,
                    'paid_at' => $payment->paid_at
                        ? $payment->paid_at->timezone((string) config('app.timezone'))->format('j M Y H:i')
                        : $payment->created_at?->timezone((string) config('app.timezone'))->format('j M Y H:i'),
                ]),
        ]);
    }

    public function yearly(Request $request, Company $company, StripeCheckout $checkout): RedirectResponse|SymfonyResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->can('manageTraining', $company), 404);

        $payment = Payment::query()->create([
            'company_id' => $company->id,
            'recorded_by' => $user->id,
            'kind' => Payment::KIND_YEARLY,
            'status' => Payment::STATUS_PENDING,
            'amount_cents' => CompanyBilling::yearlyCents($company),
            'currency' => 'cad',
            'quantity' => 1,
        ]);

        if (! $checkout->configured()) {
            if (app()->environment(['local', 'testing'])) {
                CompanyBilling::markYearlyPaid($company, $payment);

                return redirect()
                    ->route('companies.subscription.show', $company)
                    ->with('billingNotice', 'Local test payment recorded. Stripe keys are not set, so the card page was skipped.');
            }

            $payment->forceFill(['status' => Payment::STATUS_FAILED])->save();

            return back()->with('billingNotice', 'Stripe is not connected yet.');
        }

        return Inertia::location($checkout->yearlyUrl($company, $payment));
    }

    public function seats(BuySeatsRequest $request, Company $company, StripeCheckout $checkout): RedirectResponse|SymfonyResponse
    {
        if (! CompanyBilling::isCurrent($company)) {
            return back()->with('billingNotice', 'Pay the yearly fee before buying seats.');
        }

        $quantity = (int) $request->validated('quantity');

        $payment = Payment::query()->create([
            'company_id' => $company->id,
            'recorded_by' => $request->user()?->id,
            'kind' => Payment::KIND_SEATS,
            'status' => Payment::STATUS_PENDING,
            'amount_cents' => CompanyBilling::seatCents($company) * $quantity,
            'currency' => 'cad',
            'quantity' => $quantity,
        ]);

        if (! $checkout->configured()) {
            if (app()->environment(['local', 'testing'])) {
                CompanyBilling::addPaidSeats($company, $quantity, $payment);

                return redirect()
                    ->route('companies.subscription.show', $company)
                    ->with('billingNotice', 'Local test seat payment recorded. Stripe keys are not set, so the card page was skipped.');
            }

            $payment->forceFill(['status' => Payment::STATUS_FAILED])->save();

            return back()->with('billingNotice', 'Stripe is not connected yet.');
        }

        return Inertia::location($checkout->seatsUrl($company, $payment, $quantity));
    }

    public function reduceSeats(ReduceSeatsRequest $request, Company $company): RedirectResponse
    {
        $seats = (int) $request->validated('seats');
        $previous = $company->paid_seats;

        $company->forceFill([
            'paid_seats' => $seats,
        ])->save();

        AuditLog::query()->create([
            'company_id' => $company->id,
            'user_id' => $request->user()->id,
            'changed_by' => $request->user()->id,
            'action' => AuditLog::ACTION_SEATS_REDUCED,
            'old_email' => $request->user()->email,
            'new_email' => $request->user()->email,
            'details' => 'Seats changed from '.$previous.' to '.$seats.'.',
        ]);

        return back()->with('billingNotice', 'Seat count updated.');
    }

    public function portal(Request $request, Company $company, StripeCheckout $checkout): RedirectResponse|SymfonyResponse
    {
        abort_unless($request->user()?->can('manageTraining', $company), 404);
        abort_unless($checkout->configured() && filled($company->stripe_customer_id), 404);

        return Inertia::location($checkout->portalUrl($company));
    }

    public function updatePlan(UpdateCompanyPlanRequest $request, Company $company): RedirectResponse
    {
        $old = $company->plan;
        $company->forceFill([
            'plan' => $request->validated('plan'),
        ])->save();

        AuditLog::query()->create([
            'company_id' => $company->id,
            'user_id' => $request->user()->id,
            'changed_by' => $request->user()->id,
            'action' => AuditLog::ACTION_PLAN_CHANGED,
            'old_email' => $request->user()->email,
            'new_email' => $request->user()->email,
            'details' => 'Plan changed from '.$old.' to '.$company->plan.'.',
        ]);

        return back()->with('billingNotice', 'Plan saved.');
    }

    public function grantSeats(GrantSeatsRequest $request, Company $company): RedirectResponse
    {
        $quantity = (int) $request->validated('quantity');
        $reason = (string) $request->validated('reason');

        $payment = Payment::query()->create([
            'company_id' => $company->id,
            'recorded_by' => $request->user()?->id,
            'kind' => Payment::KIND_COMPLIMENTARY,
            'status' => Payment::STATUS_PAID,
            'amount_cents' => 0,
            'currency' => 'cad',
            'quantity' => $quantity,
            'reason' => $reason,
            'paid_at' => now(),
        ]);

        CompanyBilling::addPaidSeats($company, $quantity, $payment);

        AuditLog::query()->create([
            'company_id' => $company->id,
            'user_id' => $request->user()->id,
            'changed_by' => $request->user()->id,
            'action' => AuditLog::ACTION_SEATS_GRANTED,
            'old_email' => $request->user()->email,
            'new_email' => $request->user()->email,
            'details' => $quantity.' complimentary seats. '.$reason,
        ]);

        return back()->with('billingNotice', 'Complimentary seats added.');
    }

    private function kindLabel(Payment $payment): string
    {
        return match ($payment->kind) {
            Payment::KIND_YEARLY => 'Yearly fee',
            Payment::KIND_SEATS => 'Employee seats',
            Payment::KIND_COMPLIMENTARY => 'Complimentary seats',
            default => $payment->kind,
        };
    }
}
