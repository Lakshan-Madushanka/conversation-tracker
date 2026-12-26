<?php

declare(strict_types=1);

use App\Models\SubscriptionPlan;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    // Pro keeps its unconfigured state here, as on a fresh install.
    activateBillingPlans(proPriceId: null);
});

it('offers every plan, its price and the trial to a free learner', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('plans.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('billing/Plans')
            ->where('offered', true)
            ->has('plans', 3)
            ->where('plans.0.value', 'starter')
            ->where('plans.0.name', 'Starter')
            ->where('plans.0.label', 'Getting started')
            ->where('plans.0.price', '$5.00')
            ->where('plans.0.credits', 500)
            ->where('plans.0.credit_value', '0.01')
            ->where('plans.0.configured', true)
            ->where('plans.0.features.0', '500 practice credits each month')
            ->where('plans.1.price', '$12.00')
            ->where('plans.2.price', '$25.00')
            ->where('plans.2.configured', false)
            ->has('common_features', 10)
            ->where('common_features.0', 'Everything in Free: sessions, notebooks, Collections, and your data export')
            ->where('common_features.9', 'AI-Assisted Roleplay – Free Template-Based Roleplay Creation')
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
    $user->forceFill(['pending_plan' => 'starter'])->save();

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

it('shows only active plans, in the catalogue order the admin saved', function (): void {
    billingPlan('pro')->forceFill(['is_active' => false])->save();
    billingPlan('plus')->forceFill(['sort_order' => -1])->save();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('plans.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('plans', 2)
            ->where('plans.0.value', 'plus')
            ->where('plans.1.value', 'starter'));
});

it('sends a learner home while no plan is active, but keeps the screen for an admin', function (): void {
    SubscriptionPlan::query()->update(['is_active' => false]);

    $this->actingAs(User::factory()->create())
        ->get(route('plans.index'))
        ->assertRedirect(route('home'))
        ->assertSessionHas('error', 'Premium is not available right now. Please check back soon.');

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('plans.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('billing/Plans')
            ->where('offered', false)
            ->has('plans', 0));
});

it('refuses a trial while no plan is active', function (): void {
    SubscriptionPlan::query()->update(['is_active' => false]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('billing.trial'), ['accepted' => true])
        ->assertSessionHasErrors('trial');

    expect($user->refresh()->trial_used_at)->toBeNull();
});

it('refuses checkout on a plan an admin deactivated', function (): void {
    billingPlan('starter')->forceFill(['is_active' => false])->save();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('billing.checkout'), ['plan' => 'starter', 'accepted' => true])
        ->assertSessionHasErrors('plan');
});

it('sends a locked learner home instead of the plans while nothing is on sale', function (): void {
    SubscriptionPlan::query()->update(['is_active' => false]);

    $this->actingAs(User::factory()->create())
        ->get(route('progress.index'))
        ->assertRedirect(route('home'))
        ->assertSessionHas('error');
});

it('still sends a locked learner to the plans while a plan is active', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('progress.index'))
        ->assertRedirect(route('plans.index'))
        ->assertSessionHas('premium_locked');
});
