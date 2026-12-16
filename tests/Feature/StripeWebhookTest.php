<?php

declare(strict_types=1);

use App\Models\CreditGrant;
use App\Models\ProcessedWebhookEvent;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\PaymentFailed;
use App\Support\StripeBilling;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;

beforeEach(function (): void {
    config(['cashier.webhook.secret' => 'whsec_test']);
});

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

    Notification::assertSentToTimes($user, PaymentFailed::class, 1);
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
