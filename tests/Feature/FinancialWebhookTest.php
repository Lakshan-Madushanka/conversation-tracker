<?php

declare(strict_types=1);

use App\Enums\FinancialDirection;
use App\Enums\FinancialTransactionType;
use App\Models\FinancialTransaction;
use App\Models\User;

beforeEach(function (): void {
    config([
        'cashier.webhook.secret' => 'whsec_test',
    ]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function financeInvoiceLine(array $overrides = []): array
{
    return ['proration' => false] + $overrides;
}

it('records a subscription payment with its plan and period', function (): void {
    $this->freezeTime();

    $user = User::factory()->create(['stripe_id' => 'cus_finance']);

    $body = json_encode(stripeEvent('evt_paid', 'invoice.paid', [
        'id' => 'in_finance',
        'customer' => 'cus_finance',
        'amount_paid' => 1200,
        'currency' => 'usd',
        'billing_reason' => 'subscription_cycle',
        'lines' => ['data' => [financeInvoiceLine([
            'price' => ['id' => 'price_plus'],
            'period' => [
                'start' => now()->getTimestamp(),
                'end' => now()->addMonth()->getTimestamp(),
            ],
        ])]],
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $row = FinancialTransaction::query()->sole();

    expect($row->type)->toBe(FinancialTransactionType::SubscriptionPayment)
        ->and($row->direction)->toBe(FinancialDirection::Income)
        ->and($row->amount_cents)->toBe(1200)
        ->and($row->plan)->toBe('plus')
        ->and($row->user_id)->toBe($user->id)
        ->and($row->stripe_ref)->toBe('in_finance')
        ->and($row->meta['period_start'])->toBe(now()->toDateString())
        ->and($row->meta['period_end'])->toBe(now()->addMonth()->toDateString());
});

it('records the plan from the current Stripe invoice line price shape', function (): void {
    $this->freezeTime();

    $user = User::factory()->create(['stripe_id' => 'cus_current_line_price']);

    $body = json_encode(stripeEvent('evt_current_line_price', 'invoice.payment_succeeded', [
        'id' => 'in_current_line_price',
        'customer' => 'cus_current_line_price',
        'amount_paid' => 1200,
        'currency' => 'usd',
        'billing_reason' => 'subscription_create',
        'lines' => ['data' => [[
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
                'end' => now()->addMonth()->getTimestamp(),
            ],
        ]]],
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $payment = FinancialTransaction::query()->where('stripe_ref', 'in_current_line_price')->sole();

    expect($payment->plan)->toBe('plus');
});

it('records the plan slug for a payment on a superseded price', function (): void {
    $this->freezeTime();

    $plan = billingPlan('starter');
    $plan->prices()->create([
        'stripe_price_id' => 'price_starter_v2',
        'amount_cents' => 600,
        'currency' => 'usd',
        'interval' => 'month',
    ]);
    $plan->forceFill(['stripe_price_id' => 'price_starter_v2', 'price_cents' => 600])->save();

    $user = User::factory()->create(['stripe_id' => 'cus_old_price']);

    $body = json_encode(stripeEvent('evt_old_price', 'invoice.paid', [
        'id' => 'in_old_price',
        'customer' => 'cus_old_price',
        'amount_paid' => 500,
        'currency' => 'usd',
        'billing_reason' => 'subscription_cycle',
        'lines' => ['data' => [financeInvoiceLine([
            'price' => ['id' => 'price_starter'],
            'period' => [
                'start' => now()->getTimestamp(),
                'end' => now()->addMonth()->getTimestamp(),
            ],
        ])]],
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $row = FinancialTransaction::query()->sole();

    expect($row->plan)->toBe('starter')
        ->and($row->user_id)->toBe($user->id)
        ->and($row->amount_cents)->toBe(500);
});

it('writes the same invoice payment only once', function (): void {
    $this->freezeTime();

    User::factory()->create(['stripe_id' => 'cus_finance_twice']);

    $invoice = [
        'id' => 'in_twice',
        'customer' => 'cus_finance_twice',
        'amount_paid' => 500,
        'currency' => 'usd',
        'billing_reason' => 'subscription_create',
        'lines' => ['data' => [financeInvoiceLine([
            'price' => ['id' => 'price_starter'],
            'period' => [
                'start' => now()->getTimestamp(),
                'end' => now()->addMonth()->getTimestamp(),
            ],
        ])]],
    ];

    $first = json_encode(stripeEvent('evt_finance_a', 'invoice.paid', $invoice));
    $second = json_encode(stripeEvent('evt_finance_b', 'invoice.paid', $invoice));

    postStripeWebhook($first, stripeSignature($first))->assertOk();
    postStripeWebhook($second, stripeSignature($second))->assertOk();

    expect(FinancialTransaction::query()->count())->toBe(1);
});

it('records a completed top-up as income', function (): void {
    $user = User::factory()->premium()->create();
    $user->forceFill(['stripe_id' => 'cus_topup_finance'])->save();

    $body = json_encode(stripeEvent('evt_topup_finance', 'checkout.session.completed', [
        'id' => 'cs_topup_finance',
        'customer' => 'cus_topup_finance',
        'amount_total' => 100,
        'currency' => 'usd',
        'payment_intent' => 'pi_topup_finance',
        'metadata' => ['purpose' => 'topup'],
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $row = FinancialTransaction::query()->sole();

    expect($row->type)->toBe(FinancialTransactionType::Topup)
        ->and($row->direction)->toBe(FinancialDirection::Income)
        ->and($row->amount_cents)->toBe(100)
        ->and($row->user_id)->toBe($user->id)
        ->and($row->stripe_ref)->toBe('cs_topup_finance')
        ->and($row->meta['payment_intent'])->toBe('pi_topup_finance');
});

it('attributes a refund to the original payment', function (): void {
    $user = User::factory()->create();

    FinancialTransaction::factory()->create([
        'user_id' => $user->id,
        'type' => FinancialTransactionType::SubscriptionPayment,
        'direction' => FinancialDirection::Income,
        'amount_cents' => 1200,
        'plan' => 'plus',
        'meta' => ['payment_intent' => 'pi_refunded'],
    ]);

    $body = json_encode(stripeEvent('evt_refund', 'refund.created', [
        'id' => 're_finance',
        'amount' => 400,
        'currency' => 'usd',
        'status' => 'succeeded',
        'payment_intent' => 'pi_refunded',
        'charge' => 'ch_refunded',
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $refund = FinancialTransaction::query()
        ->where('type', FinancialTransactionType::Refund->value)
        ->sole();

    expect($refund->direction)->toBe(FinancialDirection::Outcome)
        ->and($refund->amount_cents)->toBe(400)
        ->and($refund->user_id)->toBe($user->id)
        ->and($refund->plan)->toBe('plus')
        ->and($refund->stripe_ref)->toBe('re_finance');
});

it('records a dispute as outcome', function (): void {
    $body = json_encode(stripeEvent('evt_dispute', 'charge.dispute.created', [
        'id' => 'dp_finance',
        'amount' => 1200,
        'currency' => 'usd',
        'status' => 'needs_response',
        'reason' => 'fraudulent',
        'charge' => 'ch_disputed',
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $row = FinancialTransaction::query()->sole();

    expect($row->type)->toBe(FinancialTransactionType::Dispute)
        ->and($row->direction)->toBe(FinancialDirection::Outcome)
        ->and($row->amount_cents)->toBe(1200)
        ->and($row->stripe_ref)->toBe('dp_finance');
});
