<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Billing
|--------------------------------------------------------------------------
|
| Premium mode prices, the trial and the credit model in one place. Dollar
| amounts are stored as integer cents and the value of one credit as a
| decimal string, so a plan can be tuned here without a code change or a
| loss of precision.
|
*/

return [

    'currency' => 'usd',

    /*
     * Bump this whenever the agreement text changes. An acceptance of an
     * older version no longer counts, and every acceptance stores the exact
     * version it accepted.
     */
    'agreement_version' => '2026-12-11',

    /*
     * The card-free trial is a Cashier generic trial: no Stripe subscription
     * exists until the learner picks a plan. Its credits are valued at the
     * Starter rate and expire when the trial does.
     */
    'trial' => [
        'days' => 7,
        'credits' => 250,
        'credit_value' => '0.01',
        // The day-5 notice: sent when this many days are left.
        'reminder_days' => 2,
    ],

    /*
     * A top-up is offered only when the plan's credit limit is reached, and
     * its credits expire at the end of the current billing period.
     */
    'topup' => [
        'price_cents' => 100,
        'credits' => 75,
    ],

    /*
     * The platform keeps a share of every AI charge as margin.
     * total_charge = ai_charge + (ai_charge * platform_charge_rate).
     */
    'platform_charge_rate' => '0.60',

    /*
     * The daily ai:sync-pricing run. Neither OpenAI nor Google publishes an
     * official pricing API, so the trusted source is the versioned JSON file
     * committed to the repository. A rate change larger than the jump
     * threshold (a fraction: 0.5 means 50%) is never applied automatically;
     * it is reported to admins, who apply it by hand after review.
     */
    'pricing_sync' => [
        'source' => base_path('pricing/ai-models.json'),
        'jump_threshold' => '0.5',
    ],

    /* Financial records are kept for this many years. */
    'retention_years' => 7,

    /*
     * The plans a learner can pick. Stripe price IDs stay in the environment
     * because they differ per Stripe account; a plan without one is shown as
     * unavailable rather than sending the learner to a broken checkout.
     */
    'plans' => [
        'starter' => [
            'label' => 'Starter',
            'price_cents' => 500,
            'credits' => 500,
            'credit_value' => '0.01',
            'stripe_price_id' => env('STRIPE_PRICE_STARTER'),
        ],

        'plus' => [
            'label' => 'Plus',
            'price_cents' => 1200,
            'credits' => 1500,
            'credit_value' => '0.008',
            'stripe_price_id' => env('STRIPE_PRICE_PLUS'),
        ],

        'pro' => [
            'label' => 'Pro',
            'price_cents' => 2500,
            'credits' => 4000,
            'credit_value' => '0.00625',
            'stripe_price_id' => env('STRIPE_PRICE_PRO'),
        ],
    ],

    /*
     * A curated blocklist for the trial. Matching is exact and includes
     * subdomains, so an address on a listed domain cannot start a trial.
     */
    'disposable_email_domains' => [
        '10minutemail.com',
        'dispostable.com',
        'getnada.com',
        'guerrillamail.com',
        'mailinator.com',
        'sharklasers.com',
        'temp-mail.org',
        'throwawaymail.com',
        'trashmail.com',
        'yopmail.com',
    ],

];
