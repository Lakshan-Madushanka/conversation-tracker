<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\UserAgreement;
use Illuminate\Support\Carbon;

afterEach(function (): void {
    Carbon::setTestNow();
});

it('starts the card-free trial and records the agreement', function (): void {
    $this->freezeTime();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('billing.trial'), ['accepted' => true])
        ->assertRedirect(route('plans.index'))
        ->assertSessionHas('success', 'Your free trial has started.');

    $user->refresh();

    expect($user->onGenericTrial())->toBeTrue()
        ->and($user->trial_used_at?->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and($user->trial_ends_at?->toDateTimeString())->toBe(now()->addDays(7)->toDateTimeString())
        ->and(UserAgreement::query()->count())->toBe(1);
});

it('refuses the trial without the agreement checkbox', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('billing.trial'), ['accepted' => false])
        ->assertSessionHasErrors('accepted');

    $user->refresh();

    expect($user->trial_ends_at)->toBeNull()
        ->and(UserAgreement::query()->count())->toBe(0);
});

it('allows the trial only once per account', function (): void {
    $this->freezeTime();

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('billing.trial'), ['accepted' => true])
        ->assertRedirect(route('plans.index'));

    $endsAt = $user->refresh()->trial_ends_at;

    $this->actingAs($user)
        ->post(route('billing.trial'), ['accepted' => true])
        ->assertSessionHasErrors('trial');

    $user->refresh();

    expect($user->trial_ends_at->equalTo($endsAt))->toBeTrue()
        ->and(UserAgreement::query()->count())->toBe(1);
});

it('sends an unverified account to confirm its email first', function (): void {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->post(route('billing.trial'), ['accepted' => true])
        ->assertRedirect(route('verification.notice'));

    expect($user->refresh()->trial_ends_at)->toBeNull();
});

it('refuses the trial to a suspended account', function (): void {
    $user = User::factory()->suspended()->create();

    $this->actingAs($user)
        ->post(route('billing.trial'), ['accepted' => true])
        ->assertSessionHasErrors('trial');

    expect($user->refresh()->trial_ends_at)->toBeNull();
});

it('refuses the trial to a disposable email address', function (): void {
    config(['billing.disposable_email_domains' => ['mailinator.com']]);

    $user = User::factory()->create(['email' => 'someone@mailinator.com']);

    $this->actingAs($user)
        ->post(route('billing.trial'), ['accepted' => true])
        ->assertSessionHasErrors('trial');

    expect($user->refresh()->trial_ends_at)->toBeNull();
});

it('refuses the trial to an account that already subscribes', function (): void {
    $user = User::factory()->create();

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_active',
        'stripe_status' => 'active',
        'stripe_price' => 'price_starter',
    ]);

    $this->actingAs($user)
        ->post(route('billing.trial'), ['accepted' => true])
        ->assertSessionHasErrors('trial');

    expect($user->refresh()->trial_ends_at)->toBeNull();
});

it('throttles repeated trial attempts', function (): void {
    $this->freezeTime();

    $user = User::factory()->create(['email' => 'trial-budget@example.com']);

    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $this->actingAs($user)
            ->post(route('billing.trial'), ['accepted' => true]);
    }

    $this->actingAs($user)
        ->post(route('billing.trial'), ['accepted' => true])
        ->assertStatus(429);
});
