<?php

declare(strict_types=1);

use App\Enums\BillingEvent;
use App\Models\CreditGrant;
use App\Models\ProcessedWebhookEvent;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\BillingNotice;
use App\Support\StripeBilling;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;

beforeEach(function (): void {
    config(['cashier.webhook.secret' => 'whsec_test']);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * A signed invoice.paid body for a customer, billed for the plan price over a
 * month starting now.
 *
 * @param  array<string, mixed>  $overrides
 */
function webhookTestInvoicePaid(string $eventId, string $invoiceId, string $customer, string $reason, array $overrides = []): string
{
    return json_encode(stripeEvent($eventId, 'invoice.paid', array_merge([
        'id' => $invoiceId,
        'customer' => $customer,
        'amount_paid' => 500,
        'currency' => 'usd',
        'billing_reason' => $reason,
        'lines' => ['data' => [[
            'proration' => false,
            'price' => ['id' => 'price_starter'],
            'period' => ['start' => now()->getTimestamp(), 'end' => now()->addMonth()->getTimestamp()],
        ]]],
    ], $overrides)));
}

it('refuses a webhook without a valid signature', function (): void {
    $body = json_encode(stripeEvent('evt_unsigned', 'invoice.paid', [
        'id' => 'in_unsigned',
        'customer' => 'cus_unsigned',
    ]));

    postStripeWebhook($body, 't=1,v1=deadbeef')->assertForbidden();
    postStripeWebhook($body)->assertForbidden();

    expect(ProcessedWebhookEvent::query()->count())->toBe(0);
});

it('stores the event id when a signed webhook is handled', function (): void {
    $body = json_encode(stripeEvent('evt_paid', 'invoice.paid', [
        'id' => 'in_paid',
        'customer' => 'cus_missing',
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $event = ProcessedWebhookEvent::query()->sole();

    expect($event->stripe_event_id)->toBe('evt_paid')
        ->and($event->type)->toBe('invoice.paid')
        ->and($event->processed_at)->not->toBeNull();
});

it('treats a replayed event as a no-op and notifies only once', function (): void {
    Notification::fake();

    $user = User::factory()->create(['stripe_id' => 'cus_failed']);

    $body = json_encode(stripeEvent('evt_failed', 'invoice.payment_failed', [
        'id' => 'in_failed',
        'customer' => 'cus_failed',
    ]));

    $signature = stripeSignature($body);

    postStripeWebhook($body, $signature)->assertOk();
    postStripeWebhook($body, $signature)->assertOk();

    expect(ProcessedWebhookEvent::query()->count())->toBe(1);

    Notification::assertSentToTimes(
        $user,
        BillingNotice::class,
        1,
        fn (BillingNotice $notice): bool => $notice->event === BillingEvent::PaymentFailed
            && $notice->invoiceId === 'in_failed',
    );
});

it('applies a scheduled downgrade when the renewal invoice is upcoming', function (): void {
    $user = User::factory()->create([
        'stripe_id' => 'cus_downgrade',
        'pending_plan' => 'starter',
    ]);

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_downgrade',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro',
    ]);

    $this->mock(StripeBilling::class, function (MockInterface $mock) use ($user): void {
        $mock->shouldReceive('change')
            ->once()
            ->withArgs(fn (
                User $given,
                SubscriptionPlan $plan,
                bool $prorate,
            ): bool => $given->is($user)
                && $plan->slug === 'starter'
                && $prorate === false);
    });

    $body = json_encode(stripeEvent('evt_upcoming', 'invoice.upcoming', [
        'id' => 'in_upcoming',
        'customer' => 'cus_downgrade',
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    expect($user->refresh()->pending_plan)->toBeNull();
});

it('records an event type the app does not handle and changes nothing', function (): void {
    $body = json_encode(stripeEvent('evt_unknown', 'customer.discount.created', [
        'id' => 'di_unknown',
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    expect(ProcessedWebhookEvent::query()->count())->toBe(1);
});

it('ends premium access when the subscription-deleted event arrives', function (): void {
    $user = User::factory()->create(['stripe_id' => 'cus_end']);

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_end',
        'stripe_status' => 'active',
        'stripe_price' => 'price_starter',
    ]);

    $this->actingAs($user)
        ->get(route('review.index'))
        ->assertOk();

    $body = json_encode(stripeEvent('evt_deleted', 'customer.subscription.deleted', [
        'id' => 'sub_end',
        'customer' => 'cus_end',
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    expect($user->subscription('default')->refresh()->stripe_status)->toBe('canceled');

    $this->actingAs($user)
        ->get(route('review.index'))
        ->assertRedirect(route('plans.index'));
});

it('still grants a paid invoice that arrives after the subscription ended, without reopening premium', function (): void {
    $user = User::factory()->create(['stripe_id' => 'cus_late']);

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_late',
        'stripe_status' => 'active',
        'stripe_price' => 'price_starter',
    ]);

    $deleted = json_encode(stripeEvent('evt_late_del', 'customer.subscription.deleted', [
        'id' => 'sub_late',
        'customer' => 'cus_late',
    ]));
    postStripeWebhook($deleted, stripeSignature($deleted))->assertOk();

    // The renewal was already paid, so its money and credits are real even
    // though the end notice reached the app first. Access itself stays closed.
    $this->freezeTime();

    $paid = json_encode(stripeEvent('evt_late_paid', 'invoice.paid', [
        'id' => 'in_late',
        'customer' => 'cus_late',
        'amount_paid' => 500,
        'currency' => 'usd',
        'billing_reason' => 'subscription_cycle',
        'lines' => ['data' => [['proration' => false, 'price' => ['id' => 'price_starter'], 'period' => [
            'start' => now()->getTimestamp(),
            'end' => now()->addMonth()->getTimestamp(),
        ]]]],
    ]));
    postStripeWebhook($paid, stripeSignature($paid))->assertOk();

    expect(CreditGrant::query()->ownedBy($user->id)
        ->where('stripe_ref', 'in_late')
        ->sole()->credits)->toBe('500.00000000');

    $this->actingAs($user)
        ->get(route('review.index'))
        ->assertRedirect(route('plans.index'));
});

it('leaves premium access to Stripe after a failed renewal charge', function (): void {
    Notification::fake();

    $user = User::factory()->create(['stripe_id' => 'cus_dunning']);

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_dunning',
        'stripe_status' => 'active',
        'stripe_price' => 'price_starter',
    ]);

    $body = json_encode(stripeEvent('evt_dunning', 'invoice.payment_failed', [
        'id' => 'in_dunning',
        'customer' => 'cus_dunning',
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    // The app notifies and waits: no local guess closes the screens while
    // Stripe's dunning still treats the subscription as live.
    $this->actingAs($user)
        ->get(route('review.index'))
        ->assertOk();
});

/*
 * The billing notices the webhook owns. The invoice's own lines name the plan,
 * the amount and the period, so a notice says what was paid and what comes next
 * without a second trip to Stripe.
 */

it('announces the plan a first payment opened', function (): void {
    $user = User::factory()->create(['stripe_id' => 'cus_open']);

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_open',
        'stripe_status' => 'active',
        'stripe_price' => 'price_starter',
    ]);

    $body = webhookTestInvoicePaid('evt_open', 'in_open', 'cus_open', 'subscription_create');
    $signature = stripeSignature($body);

    postStripeWebhook($body, $signature)->assertOk();
    postStripeWebhook($body, $signature)->assertOk();

    $row = $user->notifications()->sole()->data;

    expect($row['type'])->toBe(BillingEvent::SubscriptionStarted->value)
        ->and($row['variant'])->toBe('success')
        ->and($row['action'])->toBe(['label' => 'View billing history', 'url' => route('settings.billing')])
        ->and($row['lines'])->toBe([
            'Your Starter plan is active at $5.00 per month.',
            'Premium stays open while the payment renews each month.',
        ]);
});

it('announces a renewal with the date it renews on', function (): void {
    Carbon::setTestNow('2026-12-16 10:00:00');

    $user = User::factory()->create(['stripe_id' => 'cus_cycle']);

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_cycle',
        'stripe_status' => 'active',
        'stripe_price' => 'price_starter',
    ]);

    $body = webhookTestInvoicePaid('evt_cycle', 'in_cycle', 'cus_cycle', 'subscription_cycle');

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $row = $user->notifications()->sole()->data;

    expect($row['type'])->toBe(BillingEvent::PaymentReceived->value)
        ->and($row['lines'])->toBe([
            'We received $5.00 for Starter.',
            'Your next renewal is on 16 Jan 2027.',
        ]);
});

it('announces the credits a paid top-up bought', function (): void {
    $user = User::factory()->create(['stripe_id' => 'cus_topup_notice']);

    $body = json_encode(stripeEvent('evt_topup_notice', 'checkout.session.completed', [
        'id' => 'cs_topup_notice',
        'customer' => 'cus_topup_notice',
        'metadata' => ['purpose' => 'topup'],
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $row = $user->notifications()->sole()->data;

    expect($row['type'])->toBe(BillingEvent::TopupPurchased->value)
        ->and($row['variant'])->toBe('success')
        ->and($row['lines'])->toBe([
            'We received $1.00 for 75 extra credits.',
            'They expire at the end of your current billing period.',
        ]);
});

it('says nothing about an invoice that paid no plan', function (): void {
    $user = User::factory()->create(['stripe_id' => 'cus_unpriced']);

    $body = webhookTestInvoicePaid('evt_unpriced', 'in_unpriced', 'cus_unpriced', 'subscription_cycle', [
        'amount_paid' => 0,
    ]);

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    expect($user->notifications()->exists())->toBeFalse();
});

it('warns about a renewal once per paid period', function (): void {
    Carbon::setTestNow('2026-12-16 10:00:00');

    $user = User::factory()->create(['stripe_id' => 'cus_warn']);

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_warn',
        'stripe_status' => 'active',
        'stripe_price' => 'price_starter',
    ]);

    $invoice = [
        'id' => 'in_upcoming_warn',
        'customer' => 'cus_warn',
        'amount_due' => 500,
        'lines' => ['data' => [[
            'proration' => false,
            'price' => ['id' => 'price_starter'],
            'period' => ['start' => now()->getTimestamp(), 'end' => now()->addMonth()->getTimestamp()],
        ]]],
    ];

    $first = json_encode(stripeEvent('evt_warn_1', 'invoice.upcoming', $invoice));
    postStripeWebhook($first, stripeSignature($first))->assertOk();

    // Stripe may send the upcoming invoice again for the same period.
    $second = json_encode(stripeEvent('evt_warn_2', 'invoice.upcoming', $invoice));
    postStripeWebhook($second, stripeSignature($second))->assertOk();

    $row = $user->notifications()->sole()->data;

    expect($row['type'])->toBe(BillingEvent::RenewalUpcoming->value)
        ->and($row['variant'])->toBe('warning')
        ->and($row['alert'])->toBeFalse()
        ->and($row['lines'])->toBe([
            'Your Starter plan renews on 16 Jan 2027 for $5.00.',
            'Nothing to do: the payment takes itself. Change or cancel before then from Plans.',
        ]);
});

it('skips the renewal warning for a trial, a cancelling subscription and a free invoice', function (): void {
    Carbon::setTestNow('2026-12-16 10:00:00');

    $trialing = User::factory()->create(['stripe_id' => 'cus_warn_trial']);
    $trialing->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_warn_trial',
        'stripe_status' => 'trialing',
        'stripe_price' => 'price_starter',
        'trial_ends_at' => now()->addDays(3),
    ]);

    $cancelling = User::factory()->create(['stripe_id' => 'cus_warn_end']);
    $cancelling->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_warn_end',
        'stripe_status' => 'active',
        'stripe_price' => 'price_starter',
        'ends_at' => now()->addDays(3),
    ]);

    foreach ([[$trialing, 'cus_warn_trial', 'sub_warn_trial'], [$cancelling, 'cus_warn_end', 'sub_warn_end']] as [$user, $customer, $id]) {
        $body = json_encode(stripeEvent('evt_'.$id, 'invoice.upcoming', [
            'customer' => $customer,
            'amount_due' => 500,
            'lines' => ['data' => [[
                'proration' => false,
                'price' => ['id' => 'price_starter'],
                'period' => ['start' => now()->getTimestamp(), 'end' => now()->addMonth()->getTimestamp()],
            ]]],
        ]));

        postStripeWebhook($body, stripeSignature($body))->assertOk();

        expect($user->notifications()->exists())->toBeFalse();
    }

    $paying = User::factory()->create(['stripe_id' => 'cus_warn_zero']);
    $paying->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_warn_zero',
        'stripe_status' => 'active',
        'stripe_price' => 'price_starter',
    ]);

    $body = json_encode(stripeEvent('evt_warn_zero', 'invoice.upcoming', [
        'customer' => 'cus_warn_zero',
        'amount_due' => 0,
        'lines' => ['data' => [[
            'proration' => false,
            'price' => ['id' => 'price_starter'],
            'period' => ['start' => now()->getTimestamp(), 'end' => now()->addMonth()->getTimestamp()],
        ]]],
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    expect($paying->notifications()->exists())->toBeFalse();
});

it('announces the end of premium after marking the subscription canceled', function (): void {
    $user = User::factory()->create(['stripe_id' => 'cus_gone']);

    $subscription = $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_gone',
        'stripe_status' => 'active',
        'stripe_price' => 'price_starter',
    ]);

    $body = json_encode(stripeEvent('evt_gone', 'customer.subscription.deleted', [
        'id' => 'sub_gone',
        'customer' => 'cus_gone',
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $row = $user->notifications()->sole()->data;

    expect($subscription->refresh()->stripe_status)->toBe('canceled')
        ->and($row['type'])->toBe(BillingEvent::SubscriptionEnded->value)
        ->and($row['variant'])->toBe('warning')
        ->and($row['lines'])->toBe([
            'Your Premium subscription has ended.',
            'Review and Progress lock until you subscribe again. Your sessions, notebooks, Collections and exports stay available.',
        ]);
});
