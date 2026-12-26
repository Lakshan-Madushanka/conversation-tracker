<?php

declare(strict_types=1);

use App\Models\SubscriptionPlan;
use Inertia\Testing\AssertableInertia as Assert;

it('shares the public plan catalogue, trial, top-up and hero media metadata with guests', function (): void {
    asGuest();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('Welcome')
            ->where('auth.user', null)
            ->missing('progress')
            ->missing('recentSessions')
            ->missing('unfinishedSession')
            ->missing('dailyActivity')
            ->missing('todayReview')
            ->where('catalogue.offered', true)
            ->has('catalogue.plans', 3)
            ->where('catalogue.plans.0.value', 'starter')
            ->where('catalogue.plans.0.name', 'Starter')
            ->where('catalogue.plans.0.price', '$5.00')
            ->where('catalogue.plans.0.credits', 500)
            ->where('catalogue.plans.0.credit_value', '0.01')
            ->where('catalogue.plans.1.value', 'plus')
            ->where('catalogue.plans.1.price', '$12.00')
            ->where('catalogue.plans.2.value', 'pro')
            ->where('catalogue.plans.2.price', '$25.00')
            ->has('catalogue.common_features', 10)
            ->where('catalogue.common_features.9', 'AI-Assisted Roleplay – Free Template-Based Roleplay Creation')
            ->where('catalogue.trial.days', 7)
            ->where('catalogue.trial.credits', 250)
            ->where('catalogue.topup.price', '$1.00')
            ->where('catalogue.topup.credits', 75)
            ->where('catalogue.hero_media.vtt', '/media/hero-story.vtt')
            ->where('catalogue.hero_media.poster', '/media/hero-poster.svg'));
});

it('reports offered as false with no invented plans when all plans are inactive', function (): void {
    asGuest();
    SubscriptionPlan::query()->update(['is_active' => false]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('Welcome')
            ->where('catalogue.offered', false)
            ->has('catalogue.plans', 0)
            ->where('catalogue.trial.days', 7)
            ->where('catalogue.trial.credits', 250));
});

it('orders active plans according to the admin catalogue order', function (): void {
    asGuest();
    billingPlan('pro')->forceFill(['is_active' => false])->save();
    billingPlan('plus')->forceFill(['sort_order' => -1])->save();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('Welcome')
            ->has('catalogue.plans', 2)
            ->where('catalogue.plans.0.value', 'plus')
            ->where('catalogue.plans.1.value', 'starter'));
});
