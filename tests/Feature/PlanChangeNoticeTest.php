<?php

declare(strict_types=1);

use App\Enums\BillingEvent;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\User;
use App\Queries\PlanChangeRecipients;
use App\Support\StripeCatalogue;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Fake the catalogue calls an edit makes so no request reaches Stripe.
 *
 * @param  string|null  $rejection  the error Stripe throws instead of accepting the change
 */
function noticeCatalogue(?string $rejection = null, string $newPriceId = 'price_starter_v2'): void
{
    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('findPrice')->andReturn([
        'active' => true,
        'currency' => 'usd',
        'unit_amount' => 500,
        'recurring' => ['interval' => 'month', 'interval_count' => 1],
        'product' => 'prod_starter',
    ]);
    $catalogue->shouldReceive('updateProduct')
        ->andReturnUsing(fn (): ?string => $rejection === null ? null : throw new RuntimeException($rejection));
    $catalogue->shouldReceive('createProduct')->andReturn('prod_starter');
    $catalogue->shouldReceive('createPrice')->andReturn($newPriceId);
    $catalogue->shouldReceive('archivePrice')->andReturnNull();
    $catalogue->shouldReceive('moveSubscriptionToPrice')->andReturnNull();
    app()->instance(StripeCatalogue::class, $catalogue);
}

/**
 * A learner whose live subscription sits on the given Stripe price.
 *
 * @param  array<string, mixed>  $subscriptionAttributes
 */
function noticeSubscriber(SubscriptionPlan $plan, string $priceId, array $subscriptionAttributes = []): User
{
    $user = User::factory()->create(['stripe_id' => 'cus_'.uniqid()]);

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.uniqid(),
        'stripe_status' => 'active',
        'stripe_price' => $priceId,
        ...$subscriptionAttributes,
    ]);

    return $user;
}

/** The stored payload of the single notice an account received. */
function noticeRow(User $user): array
{
    return $user->notifications()->sole()->data;
}

/**
 * The plan card an admin submits, built from what is stored so only the
 * overrides count as an edit.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function noticePlanPayload(SubscriptionPlan $plan, array $overrides = []): array
{
    return [
        'name' => $plan->name,
        'label' => $plan->label,
        'price' => number_format($plan->price_cents / 100, 2, '.', ''),
        'credits' => $plan->credits,
        'credit_value' => $plan->credit_value,
        'description' => $plan->description,
        'features' => $plan->features()->pluck('body')->all(),
        ...$overrides,
    ];
}

it('collects accounts renewing on the current or a superseded price and those scheduled in', function (): void {
    $plan = billingPlan('starter');
    $onCurrent = noticeSubscriber($plan, 'price_starter');
    $onSuperseded = noticeSubscriber($plan, 'price_legacy');
    $scheduledIn = noticeSubscriber(billingPlan('pro'), 'price_pro');
    $scheduledIn->forceFill(['pending_plan' => 'starter'])->save();

    noticeSubscriber(billingPlan('pro'), 'price_pro');

    SubscriptionPlanPrice::query()->create([
        'subscription_plan_id' => $plan->id,
        'stripe_price_id' => 'price_legacy',
        'amount_cents' => 400,
        'currency' => 'usd',
        'interval' => 'month',
        'archived_at' => null,
    ]);

    $recipients = app(PlanChangeRecipients::class)->for($plan)->pluck('id')->all();

    expect($recipients)->toEqualCanonicalizing([
        $onCurrent->getKey(),
        $onSuperseded->getKey(),
        $scheduledIn->getKey(),
    ]);
});

it('leaves accounts with no renewal of this plan coming out of the list', function (): void {
    $plan = billingPlan('starter');

    noticeSubscriber($plan, 'price_starter', ['ends_at' => Carbon::now()->addDays(20)]);
    noticeSubscriber($plan, 'price_starter', ['stripe_status' => 'incomplete']);
    noticeSubscriber($plan, 'price_starter', ['stripe_status' => 'canceled']);

    $trialOnly = User::factory()->create(['trial_ends_at' => now()->addDays(20)]);
    $trialOnly->forceFill(['pending_plan' => 'starter'])->save();

    expect(app(PlanChangeRecipients::class)->for($plan)->pluck('id'))->toBeEmpty();
});

it('tells renewing subscribers the terms a price edit changed', function (): void {
    noticeCatalogue();
    $plan = billingPlan('starter');
    $subscriber = noticeSubscriber($plan, 'price_starter');
    $outside = noticeSubscriber($plan, 'price_starter', ['stripe_status' => 'incomplete']);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), noticePlanPayload($plan, ['price' => '6.00']))
        ->assertSessionHasNoErrors();

    expect(noticeRow($subscriber))->toMatchArray([
        'type' => BillingEvent::PlanDetailsChanged->value,
        'title' => 'Your plan details are changing',
        'variant' => 'warning',
        'alert' => true,
        'lines' => [
            'The Starter plan you subscribe to is changing:',
            'Price: $5.00 → $6.00 per month',
            'These terms apply from your next renewal — the period you have paid for is unchanged.',
            'You can change or cancel your plan from Plans before then.',
        ],
    ])->and($outside->notifications()->exists())->toBeFalse();
});

it('names the benefits an edit added and removed', function (): void {
    noticeCatalogue();
    $plan = billingPlan('starter');
    $subscriber = noticeSubscriber($plan, 'price_starter');
    $features = $plan->features()->pluck('body')->all();

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), noticePlanPayload($plan, [
            'features' => [...array_slice($features, 1), 'Interactive practice dialogues'],
        ]))
        ->assertSessionHasNoErrors();

    expect(noticeRow($subscriber)['lines'])->toBe([
        'The Starter plan you subscribe to is changing:',
        'Now included: Interactive practice dialogues',
        'No longer included: '.$features[0],
        'These terms apply from your next renewal — the period you have paid for is unchanged.',
        'You can change or cancel your plan from Plans before then.',
    ]);
});

it('tells nobody when the saved card reads the same', function (): void {
    $plan = billingPlan('starter');
    $subscriber = noticeSubscriber($plan, 'price_starter');
    $features = $plan->features()->pluck('body')->all();

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), noticePlanPayload($plan, [
            'features' => array_reverse($features),
        ]))
        ->assertSessionHasNoErrors();

    expect($subscriber->refresh()->notifications()->exists())->toBeFalse();

    // The switch arranges the catalogue and never touches a card's terms, so
    // taking an unsubscribed plan off sale discloses nothing either.
    $this->put(route('admin.plans.active.update', billingPlan('plus')), ['is_active' => false])
        ->assertSessionHasNoErrors();

    expect($subscriber->refresh()->notifications()->exists())->toBeFalse();
});

it('tells nobody when Stripe refuses the edit', function (): void {
    noticeCatalogue('Stripe unavailable');
    $plan = billingPlan('starter');
    $subscriber = noticeSubscriber($plan, 'price_starter');

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), noticePlanPayload($plan, [
            'name' => 'Starter Plus',
            'features' => ['A new benefit line'],
        ]))
        ->assertSessionHasErrors('stripe');

    expect($plan->refresh()->name)->toBe('Starter')
        ->and($subscriber->notifications()->exists())->toBeFalse();
});
