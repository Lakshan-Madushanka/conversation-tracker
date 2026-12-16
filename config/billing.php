<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Billing
|--------------------------------------------------------------------------
|
| Premium mode prices, the trial and the credit model in one place. The plan
| catalogue lives in the database and is managed by an admin; the trial,
| top-up and margin settings below stay configuration. Dollar amounts are
| stored as integer cents and the value of one credit as a decimal string, so
| nothing loses precision.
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
     * The plans a learner can pick live in the subscription_plans table and
     * are managed on the admin Plans screen. The app creates, updates and
     * archives each plan's Stripe product and monthly price in this currency
     * and keeps every past price linked. The migration seeds Starter, Plus and
     * Pro deactivated, with optional legacy STRIPE_PRICE_* values as initial
     * price pointers; a plan without a Stripe price is shown as unavailable
     * rather than sending the learner to a broken checkout.
     */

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
