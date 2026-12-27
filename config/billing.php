<?php

return [
    'currency' => 'cad',
    'stripe_key' => env('STRIPE_KEY'),
    'stripe_secret' => env('STRIPE_SECRET'),
    'stripe_webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    'plans' => [
        'standard' => [
            'label' => 'Standard',
            'yearly_cents' => 79500,
            'seat_cents' => 2500,
        ],
        'founding' => [
            'label' => 'Founding',
            'yearly_cents' => 49500,
            'seat_cents' => 2000,
        ],
    ],
];
