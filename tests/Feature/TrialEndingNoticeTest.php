<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\TrialEndingSoon;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
});

it('notifies a trial learner whose trial ends inside the reminder window', function (): void {
    $this->freezeTime();

    $user = User::factory()->create([
        'trial_ends_at' => now()->addDay(),
        'trial_used_at' => now()->subDays(6),
    ]);

    $this->artisan('billing:notify-trials-ending')->assertSuccessful();

    Notification::assertSentTo(
        $user,
        TrialEndingSoon::class,
        fn (TrialEndingSoon $notice): bool => $notice->endsAt->equalTo($user->trial_ends_at),
    );

    expect($user->refresh()->trial_ending_notified_at)->not->toBeNull();
});

it('leaves a trial that ends outside the reminder window alone', function (): void {
    $this->freezeTime();

    User::factory()->create([
        'trial_ends_at' => now()->addDays(4),
        'trial_used_at' => now(),
    ]);

    $this->artisan('billing:notify-trials-ending')->assertSuccessful();

    Notification::assertNothingSent();
});

it('does not notify a learner who already subscribed', function (): void {
    $this->freezeTime();

    $user = User::factory()->create([
        'trial_ends_at' => now()->addDay(),
        'trial_used_at' => now()->subDays(6),
    ]);

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_trial_notice',
        'stripe_status' => 'active',
        'stripe_price' => 'price_starter',
    ]);

    $this->artisan('billing:notify-trials-ending')->assertSuccessful();

    Notification::assertNothingSent();
});

it('sends the notice only once', function (): void {
    $this->freezeTime();

    $user = User::factory()->create([
        'trial_ends_at' => now()->addDay(),
        'trial_used_at' => now()->subDays(6),
    ]);

    $this->artisan('billing:notify-trials-ending')->assertSuccessful();
    $this->artisan('billing:notify-trials-ending')->assertSuccessful();

    Notification::assertSentToTimes($user, TrialEndingSoon::class, 1);
});
