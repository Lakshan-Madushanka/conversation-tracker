<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    config([
        'billing.plans.starter.stripe_price_id' => 'price_starter',
        'billing.plans.plus.stripe_price_id' => 'price_plus',
        'billing.plans.pro.stripe_price_id' => null,
    ]);
});

it('offers every plan, its price and the trial to a free learner', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('plans.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('billing/Plans')
            ->has('plans', 3)
            ->where('plans.0.value', 'starter')
            ->where('plans.0.label', 'Starter')
            ->where('plans.0.price', '$5.00')
            ->where('plans.0.credits', 500)
            ->where('plans.0.credit_value', '0.01')
            ->where('plans.0.configured', true)
            ->where('plans.1.price', '$12.00')
            ->where('plans.2.price', '$25.00')
            ->where('plans.2.configured', false)
            ->where('trial.available', true)
            ->where('trial.used', false)
            ->where('trial.on_trial', false)
            ->where('trial.days', 7)
            ->where('trial.credits', 250)
            ->where('agreement.accepted', false)
            ->where('premium', false)
            ->where('subscription.subscribed', false));
});

it('shows a learner on the trial as premium with no second trial', function (): void {
    $user = User::factory()->premium()->create();

    $this->actingAs($user)
        ->get(route('plans.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('premium', true)
            ->where('trial.available', false)
            ->where('trial.used', true)
            ->where('trial.on_trial', true)
            ->where('subscription.on_trial', true));
});

it('marks the subscribed plan and a scheduled downgrade', function (): void {
    $user = User::factory()->create();

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_current',
        'stripe_status' => 'active',
        'stripe_price' => 'price_plus',
    ]);
    $user->forceFill(['pending_plan' => Plan::Starter])->save();

    $this->actingAs($user)
        ->get(route('plans.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('premium', true)
            ->where('subscription.subscribed', true)
            ->where('subscription.current_plan', 'plus')
            ->where('subscription.scheduled_plan', 'starter')
            ->where('plans.0.current', false)
            ->where('plans.0.scheduled', true)
            ->where('plans.1.current', true)
            ->where('plans.1.scheduled', false));
});
