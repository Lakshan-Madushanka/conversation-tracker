<?php

declare(strict_types=1);
use App\Models\User;

it('locks Review for a learner whose premium access has ended', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('review.index'))
        ->assertRedirect(route('plans.index'))
        ->assertSessionHas('premium_locked', true);
});

it('locks Progress for a learner whose premium access has ended', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('progress.index'))
        ->assertRedirect(route('plans.index'))
        ->assertSessionHas('premium_locked', true);
});

it('sends a guest to sign in before the premium gate', function (): void {
    asGuest();

    $this->get(route('review.index'))
        ->assertRedirect(route('login'));
});

it('locks Review once a trial has ended', function (): void {
    $user = User::factory()->create([
        'trial_ends_at' => now()->subDay(),
        'trial_used_at' => now()->subWeek(),
    ]);

    $this->actingAs($user)
        ->get(route('review.index'))
        ->assertRedirect(route('plans.index'));
});

it('opens Review to a learner on the card-free trial', function (): void {
    $user = User::factory()->create([
        'trial_ends_at' => now()->addDay(),
        'trial_used_at' => now()->subWeek(),
    ]);

    $this->actingAs($user)
        ->get(route('review.index'))
        ->assertOk();
});

it('opens Progress to an active subscriber', function (): void {
    $user = User::factory()->create();

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_premium',
        'stripe_status' => 'active',
        'stripe_price' => 'price_any',
    ]);

    $this->actingAs($user)
        ->get(route('progress.index'))
        ->assertOk();
});

it('keeps the free screens open without premium access', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('sessions.index'))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('settings.export'))
        ->assertOk();
});

it('keeps the plans and agreement open without premium access', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('plans.index'))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('agreement.show'))
        ->assertOk();
});
