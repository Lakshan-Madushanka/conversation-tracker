<?php

declare(strict_types=1);

use App\Enums\BillingEvent;
use App\Models\CreditGrant;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\StripeBilling;
use Illuminate\Support\Carbon;
use Mockery\MockInterface;

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * A learner with one active Stripe subscription on the given plan.
 *
 * @param  array<string, mixed>  $overrides
 */
function noticeTestSubscriber(SubscriptionPlan $plan, array $overrides = []): User
{
    $user = User::factory()->create(['stripe_id' => 'cus_'.uniqid()]);

    $user->subscriptions()->create(array_merge([
        'type' => 'default',
        'stripe_id' => 'sub_'.uniqid(),
        'stripe_status' => 'active',
        'stripe_price' => $plan->stripePriceId(),
    ], $overrides));

    return $user->refresh();
}

/**
 * The single inbox row a learner has, as the payload the UI reads.
 *
 * @return array<string, mixed>
 */
function noticeTestRow(User $user): array
{
    return $user->notifications()->sole()->data;
}

it('tells the learner the trial started with its end date and credits', function (): void {
    Carbon::setTestNow('2026-12-16 10:00:00');

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('billing.trial'), ['accepted' => true])
        ->assertRedirect(route('plans.index'));

    $row = noticeTestRow($user->refresh());

    expect($row['type'])->toBe(BillingEvent::TrialStarted->value)
        ->and($row['variant'])->toBe('success')
        ->and($row['alert'])->toBeFalse()
        ->and($row['lines'])->toBe([
            'Your free Premium trial is active until 23 Dec 2026.',
            '250 credits are available to spend now.',
            'Nothing is charged while the trial runs.',
        ]);
});

it('stays silent when the trial is refused', function (): void {
    Carbon::setTestNow('2026-12-16 10:00:00');

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('billing.trial'), ['accepted' => true])
        ->assertRedirect(route('plans.index'));

    $this->actingAs($user)
        ->post(route('billing.trial'), ['accepted' => true])
        ->assertSessionHasErrors('trial');

    expect($user->refresh()->notifications()->count())->toBe(1);
});

it('tells the learner about an immediate upgrade', function (): void {
    $user = noticeTestSubscriber(billingPlan('starter'));
    $plus = billingPlan('plus');

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock) use ($plus): void {
        $mock->shouldReceive('change')->once()->withArgs(
            fn (User $given, SubscriptionPlan $plan): bool => $plan->is($plus),
        );
    });

    $this->post(route('billing.plan.update'), ['plan' => 'plus'])->assertRedirect(route('plans.index'));

    $row = noticeTestRow($user);

    expect($row['type'])->toBe(BillingEvent::PlanUpgraded->value)
        ->and($row['variant'])->toBe('success')
        ->and($row['lines'][0])->toBe('Your plan moved from Starter to Plus.');
});

it('tells the learner a scheduled downgrade waits for the renewal', function (): void {
    $user = noticeTestSubscriber(billingPlan('pro'));

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('change');
    });

    $this->post(route('billing.plan.update'), ['plan' => 'starter'])->assertRedirect(route('plans.index'));

    $row = noticeTestRow($user);

    expect($row['type'])->toBe(BillingEvent::PlanDowngradeScheduled->value)
        ->and($row['variant'])->toBe('warning')
        ->and($row['lines'][0])->toBe('Your plan changes from Pro to Starter at your next renewal.')
        ->and($row['lines'][1])->toBe('You keep what you paid for until then, and the change is not prorated.');
});

it('names the renewal date the paid period ends on', function (): void {
    Carbon::setTestNow('2026-12-16 10:00:00');

    $user = noticeTestSubscriber(billingPlan('pro'));

    CreditGrant::factory()->for($user)->create(['expires_at' => now()->addDays(9)]);

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('change');
    });

    $this->post(route('billing.plan.update'), ['plan' => 'starter'])->assertRedirect(route('plans.index'));

    expect(noticeTestRow($user)['lines'][0])
        ->toBe('Your plan changes from Pro to Starter on 25 Dec 2026.');
});

it('notifies nobody when a plan change is refused', function (): void {
    $user = noticeTestSubscriber(billingPlan('plus'));

    $this->actingAs($user);

    $this->post(route('billing.plan.update'), ['plan' => 'plus'])->assertSessionHasErrors('plan');

    expect($user->refresh()->notifications()->exists())->toBeFalse();
});

it('tells the learner a cancellation runs to the end of the paid period', function (): void {
    Carbon::setTestNow('2026-12-16 10:00:00');

    $user = noticeTestSubscriber(billingPlan('pro'));

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock) use ($user): void {
        $mock->shouldReceive('cancel')->once()->andReturnUsing(function () use ($user): void {
            $user->subscription('default')
                ->forceFill(['ends_at' => now()->addDays(11)])
                ->save();
        });
    });

    $this->post(route('billing.cancel'))->assertRedirect(route('plans.index'));

    $row = noticeTestRow($user);

    expect($row['type'])->toBe(BillingEvent::SubscriptionCancelled->value)
        ->and($row['variant'])->toBe('warning')
        ->and($row['lines'][0])->toBe('Your subscription is cancelled and Premium stays open until 27 Dec 2026.');
});

it('tells the learner a resumed subscription continues as before', function (): void {
    $user = noticeTestSubscriber(billingPlan('plus'), ['ends_at' => now()->addWeek()]);

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock) use ($user): void {
        $mock->shouldReceive('resume')->once()->with($user);
    });

    $this->post(route('billing.resume'))->assertRedirect(route('plans.index'));

    $row = noticeTestRow($user);

    expect($row['type'])->toBe(BillingEvent::SubscriptionResumed->value)
        ->and($row['variant'])->toBe('success')
        ->and($row['lines'])->toBe([
            'Your Plus subscription is active again and renews as before.',
            'Your cancellation is withdrawn, so nothing changes at the next renewal.',
        ]);
});

it('notifies nobody when there is no subscription to cancel', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $this->post(route('billing.cancel'))->assertSessionHasErrors('subscription');

    expect($user->notifications()->exists())->toBeFalse();
});
