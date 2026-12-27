<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Payment;
use Stripe\Checkout\Session;
use Stripe\StripeClient;

class StripeCheckout
{
    public function configured(): bool
    {
        return filled(config('billing.stripe_secret'));
    }

    public function yearlyUrl(Company $company, Payment $payment): string
    {
        $session = $this->client()->checkout->sessions->create([
            ...$this->baseSession($company, $payment),
            'mode' => 'subscription',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'cad',
                    'unit_amount' => CompanyBilling::yearlyCents($company),
                    'recurring' => ['interval' => 'year'],
                    'product_data' => [
                        'name' => $company->name.' yearly portal',
                    ],
                ],
            ]],
            'subscription_data' => [
                'metadata' => [
                    'company_id' => (string) $company->id,
                ],
            ],
        ]);

        $payment->forceFill([
            'stripe_checkout_session_id' => $session->id,
        ])->save();

        return (string) $session->url;
    }

    public function seatsUrl(Company $company, Payment $payment, int $quantity): string
    {
        $session = $this->client()->checkout->sessions->create([
            ...$this->baseSession($company, $payment),
            'mode' => 'payment',
            'line_items' => [[
                'quantity' => $quantity,
                'price_data' => [
                    'currency' => 'cad',
                    'unit_amount' => CompanyBilling::seatCents($company),
                    'product_data' => [
                        'name' => 'Employee seat',
                    ],
                ],
            ]],
        ]);

        $payment->forceFill([
            'stripe_checkout_session_id' => $session->id,
        ])->save();

        return (string) $session->url;
    }

    public function portalUrl(Company $company): string
    {
        abort_unless(is_string($company->stripe_customer_id) && $company->stripe_customer_id !== '', 404);

        $session = $this->client()->billingPortal->sessions->create([
            'customer' => $company->stripe_customer_id,
            'return_url' => route('companies.subscription.show', $company),
        ]);

        return (string) $session->url;
    }

    public function session(string $sessionId): Session
    {
        return $this->client()->checkout->sessions->retrieve($sessionId);
    }

    /**
     * @return array<string, mixed>
     */
    private function baseSession(Company $company, Payment $payment): array
    {
        $payload = [
            'client_reference_id' => (string) $company->id,
            'success_url' => route('companies.subscription.show', $company).'?checkout=success&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('companies.subscription.show', $company).'?checkout=cancelled',
            'metadata' => [
                'company_id' => (string) $company->id,
                'payment_id' => (string) $payment->id,
                'kind' => $payment->kind,
            ],
        ];

        if (is_string($company->stripe_customer_id) && $company->stripe_customer_id !== '') {
            $payload['customer'] = $company->stripe_customer_id;
        } elseif (is_string($company->contact_email) && $company->contact_email !== '') {
            $payload['customer_email'] = $company->contact_email;
        }

        return $payload;
    }

    private function client(): StripeClient
    {
        return new StripeClient((string) config('billing.stripe_secret'));
    }
}
