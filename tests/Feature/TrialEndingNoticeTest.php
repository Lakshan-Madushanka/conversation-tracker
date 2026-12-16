<?php

declare(strict_types=1);

use App\Enums\BillingEvent;
use App\Models\User;
use App\Notifications\BillingNotice;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

it('notifies a trial learner whose trial ends inside the reminder window', function (): void {
    $this->freezeTime();
    Notification::fake();

    $user = User::factory()->create([
        'trial_ends_at' => now()->addDay(),
        'trial_used_at' => now()->subDays(6),
    ]);

    $this->artisan('billing:notify-trials-ending')->assertSuccessful();

    Notification::assertSentTo(
        $user,
        BillingNotice::class,
        fn (BillingNotice $notice): bool => $notice->event === BillingEvent::TrialEndingSoon
            && $notice->endsAt->equalTo($user->trial_ends_at),
    );

    expect($user->refresh()->trial_ending_notified_at)->not->toBeNull();
});

it('leaves a trial that ends outside the reminder window alone', function (): void {
    $this->freezeTime();
    Notification::fake();

    User::factory()->create([
        'trial_ends_at' => now()->addDays(4),
        'trial_used_at' => now(),
    ]);

    $this->artisan('billing:notify-trials-ending')->assertSuccessful();

    Notification::assertNothingSent();
});

it('does not notify a learner who already subscribed', function (): void {
    $this->freezeTime();
    Notification::fake();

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
    Notification::fake();

    $user = User::factory()->create([
        'trial_ends_at' => now()->addDay(),
        'trial_used_at' => now()->subDays(6),
    ]);

    $this->artisan('billing:notify-trials-ending')->assertSuccessful();
    $this->artisan('billing:notify-trials-ending')->assertSuccessful();

    Notification::assertSentToTimes($user, BillingNotice::class, 1);
});

/*
 * The stamp is the reason the notice is never queued: an account marked as
 * notified while nothing reached the learner would lose the reminder for good.
 */

it('reaches the learner without a queue worker', function (): void {
    $this->freezeTime();
    Queue::fake();

    $user = User::factory()->create([
        'trial_ends_at' => now()->addDay(),
        'trial_used_at' => now()->subDays(6),
    ]);

    $this->artisan('billing:notify-trials-ending')->assertSuccessful();

    expect($user->notifications()->where('data->type', BillingEvent::TrialEndingSoon->value)->exists())->toBeTrue();
});

it('leaves the account unstamped when the notice fails to send', function (): void {
    $this->freezeTime();
    $this->withoutExceptionHandling();

    $failingMailer = Mockery::mock(Mailer::class);
    $failingMailer->shouldReceive('send')->andThrow(new RuntimeException('smtp down'));
    Mail::shouldReceive('mailer')->andReturn($failingMailer);

    $user = User::factory()->create([
        'trial_ends_at' => now()->addDay(),
        'trial_used_at' => now()->subDays(6),
    ]);

    expect(fn (): mixed => $this->artisan('billing:notify-trials-ending')->run())
        ->toThrow(RuntimeException::class);

    expect($user->refresh()->trial_ending_notified_at)->toBeNull()
        ->and($user->notifications()->exists())->toBeFalse();
});
