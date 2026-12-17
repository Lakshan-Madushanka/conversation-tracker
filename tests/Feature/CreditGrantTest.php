<?php

declare(strict_types=1);

use App\Enums\CreditGrantType;
use App\Models\CreditGrant;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    config([
        'cashier.webhook.secret' => 'whsec_test',
    ]);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function invoiceLine(array $overrides = []): array
{
    return ['proration' => false] + $overrides;
}

it('funds the trial with 250 credits expiring when the trial does', function (): void {
    $this->freezeTime();

    $user = User::factory()->create();

    $this->actingAs($user)->post(route('billing.trial'), ['accepted' => true]);

    $grant = CreditGrant::query()->ownedBy($user->id)->sole();

    expect($grant->type)->toBe(CreditGrantType::Trial)
        ->and($grant->credits)->toBe('250.00000000')
        ->and($grant->credits_remaining)->toBe('250.00000000')
        ->and($grant->credit_value)->toBe('0.01000000')
        ->and($grant->expires_at->toDateTimeString())
        ->toBe($user->refresh()->trial_ends_at->toDateTimeString());
});

it('forfeits the untouched trial credits when the first subscription invoice is paid', function (): void {
    $this->freezeTime();

    $user = User::factory()->create(['stripe_id' => 'cus_forfeit']);

    $this->actingAs($user)->post(route('billing.trial'), ['accepted' => true]);
    $trial = CreditGrant::query()->ownedBy($user->id)->sole();

    $body = json_encode(stripeEvent('evt_forfeit', 'invoice.paid', [
        'id' => 'in_forfeit',
        'customer' => 'cus_forfeit',
        'billing_reason' => 'subscription_create',
        'lines' => ['data' => [invoiceLine([
            'price' => ['id' => 'price_starter'],
            'period' => [
                'start' => now()->getTimestamp(),
                'end' => now()->addMonth()->getTimestamp(),
            ],
        ])]],
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    // Subscribing ends the trial at once: its whole 250 expire and the plan's
    // allowance takes their place on the same day.
    expect($trial->refresh()->expires_at->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and(CreditGrant::query()->ownedBy($user->id)->where('type', CreditGrantType::Trial->value)
            ->where('expires_at', '>', now())->exists())->toBeFalse()
        ->and(CreditGrant::query()->ownedBy($user->id)
            ->where('stripe_ref', 'in_forfeit')
            ->sole()->credits)->toBe('500.00000000');
});

it('grants the period credits and expires the old allowance when an invoice is paid', function (): void {
    $this->freezeTime();

    $user = User::factory()->create(['stripe_id' => 'cus_cycle']);

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_cycle',
        'stripe_status' => 'active',
        'stripe_price' => 'price_starter',
    ]);

    $old = CreditGrant::factory()->for($user)->remaining(200)->create([
        'expires_at' => now()->addDays(20),
    ]);

    $body = json_encode(stripeEvent('evt_cycle', 'invoice.paid', [
        'id' => 'in_cycle',
        'customer' => 'cus_cycle',
        'billing_reason' => 'subscription_cycle',
        'lines' => ['data' => [invoiceLine([
            'price' => ['id' => 'price_starter'],
            'period' => [
                'start' => now()->addDays(20)->subMonth()->getTimestamp(),
                'end' => now()->addDays(20)->getTimestamp(),
            ],
        ])]],
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $grant = CreditGrant::query()->ownedBy($user->id)
        ->where('stripe_ref', 'in_cycle')
        ->sole();

    expect($grant->type)->toBe(CreditGrantType::Plan)
        ->and($grant->credits)->toBe('500.00000000')
        ->and($grant->credit_value)->toBe('0.01000000')
        ->and($grant->stripe_ref)->toBe('in_cycle')
        ->and($grant->expires_at->toDateTimeString())
        ->toBe(now()->addDays(20)->toDateTimeString())
        ->and($old->refresh()->expires_at->lessThanOrEqualTo(now()))->toBeTrue();
});

it('grants the plan allowance when the configured invoice payment succeeds webhook arrives', function (): void {
    $this->freezeTime();

    $user = User::factory()->create(['stripe_id' => 'cus_payment_succeeded']);

    $body = json_encode(stripeEvent('evt_payment_succeeded', 'invoice.payment_succeeded', [
        'id' => 'in_payment_succeeded',
        'customer' => 'cus_payment_succeeded',
        'amount_paid' => 500,
        'currency' => 'usd',
        'billing_reason' => 'subscription_create',
        'lines' => ['data' => [[
            'pricing' => [
                'type' => 'price_details',
                'price_details' => [
                    'price' => 'price_starter',
                    'product' => 'prod_starter',
                ],
            ],
            'parent' => [
                'type' => 'subscription_item_details',
                'subscription_item_details' => ['proration' => false],
            ],
            'period' => [
                'start' => now()->getTimestamp(),
                'end' => now()->addMonth()->getTimestamp(),
            ],
        ]]],
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $grant = CreditGrant::query()->ownedBy($user->id)->sole();

    expect($grant->type)->toBe(CreditGrantType::Plan)
        ->and($grant->credits)->toBe('500.00000000')
        ->and($grant->stripe_ref)->toBe('in_payment_succeeded');
});

it('grants the plan\'s current credits for an invoice on a superseded price', function (): void {
    $this->freezeTime();

    $plan = billingPlan('starter');
    $plan->prices()->create([
        'stripe_price_id' => 'price_starter_v2',
        'amount_cents' => 600,
        'currency' => 'usd',
        'interval' => 'month',
    ]);
    $plan->forceFill([
        'stripe_price_id' => 'price_starter_v2',
        'price_cents' => 600,
        'credits' => 700,
    ])->save();

    $user = User::factory()->create(['stripe_id' => 'cus_old_grant']);

    $body = json_encode(stripeEvent('evt_old_grant', 'invoice.paid', [
        'id' => 'in_old_grant',
        'customer' => 'cus_old_grant',
        'billing_reason' => 'subscription_cycle',
        'lines' => ['data' => [invoiceLine([
            'price' => ['id' => 'price_starter'],
            'period' => [
                'start' => now()->getTimestamp(),
                'end' => now()->addMonth()->getTimestamp(),
            ],
        ])]],
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $grant = CreditGrant::query()->ownedBy($user->id)
        ->where('stripe_ref', 'in_old_grant')
        ->sole();

    expect($grant->type)->toBe(CreditGrantType::Plan)
        ->and($grant->credits)->toBe('700.00000000');
});

it('grants the same invoice only once, even under a fresh event id', function (): void {
    $this->freezeTime();

    $user = User::factory()->create(['stripe_id' => 'cus_twice']);

    $invoice = [
        'id' => 'in_twice',
        'customer' => 'cus_twice',
        'billing_reason' => 'subscription_cycle',
        'lines' => ['data' => [invoiceLine([
            'price' => ['id' => 'price_starter'],
            'period' => [
                'start' => now()->getTimestamp(),
                'end' => now()->addMonth()->getTimestamp(),
            ],
        ])]],
    ];

    $first = json_encode(stripeEvent('evt_a', 'invoice.paid', $invoice));
    $second = json_encode(stripeEvent('evt_b', 'invoice.paid', $invoice));

    postStripeWebhook($first, stripeSignature($first))->assertOk();
    postStripeWebhook($second, stripeSignature($second))->assertOk();

    expect(CreditGrant::query()->ownedBy($user->id)->count())->toBe(1);
});

it('grants a prorated upgrade difference without expiring the paid period', function (): void {
    $this->freezeTime();

    $user = User::factory()->create(['stripe_id' => 'cus_upgrade']);

    // The period spans 30 days and 20 of them remain after the upgrade, so
    // half the Starter-to-Plus difference (1,000 credits) rounds to 667.
    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_upgrade',
        'stripe_status' => 'active',
        'stripe_price' => 'price_plus',
    ]);

    $held = CreditGrant::factory()->for($user)->remaining(300)->create([
        'expires_at' => now()->addDays(20),
    ]);

    $body = json_encode(stripeEvent('evt_upgrade', 'invoice.payment_succeeded', [
        'id' => 'in_upgrade',
        'customer' => 'cus_upgrade',
        'billing_reason' => 'subscription_update',
        'lines' => ['data' => [
            [
                'pricing' => [
                    'type' => 'price_details',
                    'price_details' => [
                        'price' => 'price_starter',
                        'product' => 'prod_starter',
                    ],
                ],
                'parent' => [
                    'type' => 'subscription_item_details',
                    'subscription_item_details' => ['proration' => true],
                ],
                'period' => [
                    'start' => now()->subDays(10)->getTimestamp(),
                    'end' => now()->getTimestamp(),
                ],
            ],
            [
                'pricing' => [
                    'type' => 'price_details',
                    'price_details' => [
                        'price' => 'price_plus',
                        'product' => 'prod_plus',
                    ],
                ],
                'parent' => [
                    'type' => 'subscription_item_details',
                    'subscription_item_details' => ['proration' => false],
                ],
                'period' => [
                    'start' => now()->getTimestamp(),
                    'end' => now()->addDays(20)->getTimestamp(),
                ],
            ],
        ]],
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $difference = CreditGrant::query()->ownedBy($user->id)
        ->where('stripe_ref', 'in_upgrade')
        ->sole();

    expect($difference->credits)->toBe('667.00000000')
        ->and($difference->credit_value)->toBe('0.00800000')
        ->and($difference->expires_at->toDateTimeString())
        ->toBe(now()->addDays(20)->toDateTimeString())
        ->and($held->refresh()->credits_remaining)->toBe('300.00000000')
        ->and($held->expires_at->greaterThan(now()))->toBeTrue();
});

it('grants nothing for an invoice on an unrecognised plan', function (): void {
    $user = User::factory()->create(['stripe_id' => 'cus_unknown']);

    $body = json_encode(stripeEvent('evt_unknown_plan', 'invoice.paid', [
        'id' => 'in_unknown',
        'customer' => 'cus_unknown',
        'billing_reason' => 'subscription_cycle',
        'lines' => ['data' => [invoiceLine([
            'price' => ['id' => 'price_unseen'],
            'period' => ['start' => now()->getTimestamp(), 'end' => now()->addMonth()->getTimestamp()],
        ])]],
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    expect(CreditGrant::query()->ownedBy($user->id)->count())->toBe(0);
});
