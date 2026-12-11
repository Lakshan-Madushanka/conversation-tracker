<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Models\ProcessedWebhookEvent;
use App\Models\User;
use App\Notifications\PaymentFailed;
use App\Support\StripeBilling;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;

beforeEach(function (): void {
    config([
        'cashier.webhook.secret' => 'whsec_test',
        'billing.plans.starter.stripe_price_id' => 'price_starter',
        'billing.plans.plus.stripe_price_id' => 'price_plus',
        'billing.plans.pro.stripe_price_id' => 'price_pro',
    ]);
});

/**
 * A Stripe event body.
 *
 * @param  array<string, mixed>  $object
 * @return array<string, mixed>
 */
function stripeEvent(string $id, string $type, array $object): array
{
    return [
        'id' => $id,
        'object' => 'event',
        'type' => $type,
        'data' => ['object' => $object],
    ];
}

/** The Stripe-Signature header for a raw body, as Stripe would send it. */
function stripeSignature(string $payload, string $secret = 'whsec_test'): string
{
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

    return 't='.$timestamp.',v1='.$signature;
}

/** Posts a raw Stripe payload to the webhook with an optional signature. */
function postStripeWebhook(string $body, ?string $signature = null): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json'];

    if ($signature !== null) {
        $server['HTTP_STRIPE_SIGNATURE'] = $signature;
    }

    return test()->call(
        'POST',
        route('cashier.webhook'),
        server: $server,
        content: $body,
    );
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

    Notification::assertSentToTimes($user, PaymentFailed::class, 1);
});

it('applies a scheduled downgrade when the renewal invoice is upcoming', function (): void {
    $user = User::factory()->create([
        'stripe_id' => 'cus_downgrade',
        'pending_plan' => Plan::Starter,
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
                Plan $plan,
                bool $prorate,
            ): bool => $given->is($user)
                && $plan === Plan::Starter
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
