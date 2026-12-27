<?php

namespace App\Http\Controllers;

use App\Support\BillingEvents;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

class StripeWebhookController extends Controller
{
    public function handle(Request $request): Response
    {
        $payload = $request->getContent();
        $secret = (string) config('billing.stripe_webhook_secret');

        if ($secret !== '') {
            try {
                $event = Webhook::constructEvent(
                    $payload,
                    (string) $request->header('Stripe-Signature'),
                    $secret,
                );
            } catch (UnexpectedValueException|SignatureVerificationException) {
                return response('Invalid payload', 400);
            }

            BillingEvents::handle($event->toArray());

            return response('ok');
        }

        if (! app()->environment(['local', 'testing'])) {
            return response('Webhook secret missing', 400);
        }

        $decoded = json_decode($payload, true);

        if (! is_array($decoded)) {
            return response('Invalid payload', 400);
        }

        BillingEvents::handle($decoded);

        return response('ok');
    }
}
