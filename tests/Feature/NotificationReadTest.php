<?php

declare(strict_types=1);

use App\Enums\BillingEvent;
use App\Models\User;
use App\Notifications\BillingNotice;
use Illuminate\Support\Carbon;

afterEach(fn () => Carbon::setTestNow());

/**
 * Deliver notices a minute apart, oldest first, so the newest one is named.
 *
 * @param  list<BillingEvent>  $events
 */
function readDeliver(User $user, array $events, string $invoiceId = 'in_1'): void
{
    foreach ($events as $event) {
        Carbon::setTestNow(Carbon::now()->addMinute());

        $user->notify(new BillingNotice(
            event: $event,
            planName: 'Starter',
            invoiceId: $invoiceId,
            planId: 7,
            changeLines: ['Price: $5.00 → $6.00 per month'],
        ));
    }
}

it('clears every copy of the condition a dismissed alert describes', function (): void {
    $user = User::factory()->create();
    readDeliver($user, [
        BillingEvent::PaymentFailed,
        BillingEvent::PaymentFailed,
        BillingEvent::PlanDetailsChanged,
    ]);

    $retried = $user->notifications()->where('data->type', 'payment_failed')->pluck('id')->all();

    $this->actingAs($user)
        ->postJson(route('notifications.read', $retried[1]))
        ->assertNoContent();

    expect($user->notifications()->whereNull('read_at')->count())->toBe(1)
        ->and($user->notifications()->where('data->type', 'payment_failed')->whereNull('read_at')->exists())->toBeFalse();
});

it('marks a notice without an alert key on its own', function (): void {
    $user = User::factory()->create();
    readDeliver($user, [BillingEvent::PlanDetailsChanged, BillingEvent::PlanDetailsChanged]);

    $ids = $user->notifications()->pluck('id')->all();

    $this->actingAs($user)
        ->postJson(route('notifications.read', $ids[0]))
        ->assertNoContent();

    expect($user->notifications()->whereNull('read_at')->count())->toBe(1)
        ->and($user->notifications()->where('id', $ids[1])->whereNull('read_at')->exists())->toBeTrue();
});

it('is harmless to acknowledge the same notice again', function (): void {
    $user = User::factory()->create();
    readDeliver($user, [BillingEvent::TrialEndingSoon]);
    $id = $user->notifications()->value('id');

    $this->actingAs($user)->postJson(route('notifications.read', $id))->assertNoContent();
    $readAt = $user->notifications()->sole()->read_at?->toIso8601String();

    Carbon::setTestNow(Carbon::now()->addMinute());

    $this->actingAs($user)->postJson(route('notifications.read', $id))->assertNoContent();

    expect($user->notifications()->sole()->read_at?->toIso8601String())->toBe($readAt);
});

it('refuses to mark another account\'s notice', function (): void {
    $stranger = User::factory()->create();
    readDeliver($stranger, [BillingEvent::PaymentFailed]);
    $foreignId = $stranger->notifications()->value('id');

    $this->actingAs(User::factory()->create())
        ->postJson(route('notifications.read', $foreignId))
        ->assertNotFound();

    expect($stranger->notifications()->whereNull('read_at')->count())->toBe(1);
});

it('marks the whole inbox read at once and empties the unread count', function (): void {
    $user = User::factory()->create();
    readDeliver($user, [
        BillingEvent::TrialStarted,
        BillingEvent::PaymentFailed,
        BillingEvent::PlanDetailsChanged,
    ]);
    $stranger = User::factory()->create();
    readDeliver($stranger, [BillingEvent::PaymentFailed]);

    $this->actingAs($user)
        ->postJson(route('notifications.readAll'))
        ->assertNoContent();

    $this->actingAs($user)
        ->getJson(route('notifications.summary'))
        ->assertOk()
        ->assertJsonPath('unread_count', 0)
        ->assertJsonCount(0, 'alerts');

    expect($user->notifications()->whereNull('read_at')->exists())->toBeFalse()
        ->and($stranger->notifications()->whereNull('read_at')->count())->toBe(1);
});

it('refuses the inbox writes to a guest', function (): void {
    asGuest();

    $this->post(route('notifications.readAll'))->assertRedirect(route('login'));
    $this->postJson(route('notifications.readAll'))->assertUnauthorized();
});
