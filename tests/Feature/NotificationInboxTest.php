<?php

declare(strict_types=1);

use App\Enums\BillingEvent;
use App\Models\User;
use App\Notifications\BillingNotice;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

afterEach(fn () => Carbon::setTestNow());

/**
 * Deliver notices a minute apart, oldest first, so the read has to recover the order.
 *
 * The values that only some events word are passed for every notice; the ones
 * an event ignores never reach its payload.
 *
 * @param  list<BillingEvent>  $events
 */
function inboxDeliver(User $user, array $events, string $invoiceId = 'in_1'): void
{
    foreach ($events as $event) {
        Carbon::setTestNow(Carbon::now()->addMinute());

        $user->notify(new BillingNotice(
            event: $event,
            endsAt: Carbon::now()->addDays(3),
            planName: 'Starter',
            invoiceId: $invoiceId,
            planId: 7,
            changeLines: ['Price: $5.00 → $6.00 per month'],
        ));
    }
}

it('lists the inbox newest first with unread ones marked', function (): void {
    Carbon::setTestNow('2026-12-16 10:00:00');
    $user = User::factory()->create();
    inboxDeliver($user, [
        BillingEvent::TrialStarted,
        BillingEvent::PaymentReceived,
        BillingEvent::TrialEndingSoon,
    ]);

    $this->actingAs($user)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('Notifications')
            ->where('filters.variant', null)
            ->where('items.meta.total', 3)
            ->where('items.data.0.event', 'trial_ending_soon')
            ->where('items.data.0.variant', 'warning')
            ->where('items.data.0.variant_label', 'Warning')
            ->where('items.data.0.read', false)
            ->where('items.data.0.lines.0', 'Your free trial ends on 19 Dec 2026.')
            ->where('items.data.1.event', 'payment_received')
            ->where('items.data.2.event', 'trial_started')
            ->has('counts', 3)
            ->where('counts.0', ['variant' => 'success', 'label' => 'Success', 'plural_label' => 'Successes', 'count' => 2])
            ->where('counts.2.count', 0));
});

it('pages through older notices', function (): void {
    Carbon::setTestNow('2026-12-16 10:00:00');
    $user = User::factory()->create();
    inboxDeliver($user, array_fill(0, 25, BillingEvent::PaymentReceived));

    $newestFirst = $user->notifications()->pluck('id')->all();

    $this->actingAs($user)
        ->get(route('notifications.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('items.data', 20)
            ->where('items.data.0.id', $newestFirst[0])
            ->where('items.data.19.id', $newestFirst[19])
            ->where('items.meta.current_page', 1)
            ->where('items.meta.last_page', 2)
            ->where('items.meta.total', 25));

    $this->actingAs($user)
        ->get(route('notifications.index', ['page' => 2]))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('items.data', 5)
            ->where('items.data.0.id', $newestFirst[20])
            ->where('items.data.4.id', $newestFirst[24])
            ->where('items.meta.current_page', 2)
            ->where('items.meta.total', 25));
});

it('applies the variant filter without shrinking the counts', function (): void {
    $user = User::factory()->create();
    inboxDeliver($user, [
        BillingEvent::TrialStarted,
        BillingEvent::TrialEndingSoon,
        BillingEvent::PaymentFailed,
        BillingEvent::PaymentFailed,
    ]);

    $this->actingAs($user)
        ->get(route('notifications.index', ['variant' => 'error']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('filters.variant', 'error')
            ->where('items.meta.total', 2)
            ->has('items.data', 2)
            ->where('items.data.0.variant', 'error')
            ->where('items.data.0.title', 'We could not take your Premium payment')
            ->where('items.data.1.variant', 'error')
            ->where('counts.0.count', 1)
            ->where('counts.1.count', 1)
            ->where('counts.2.count', 2));
});

it('refuses a variant the app does not have', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('notifications.index', ['variant' => 'urgent']))
        ->assertSessionHasErrors('variant');
});

it('answers an account with nothing to read with empty lists', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('items.data', [])
            ->where('items.meta.total', 0)
            ->where('counts.0.count', 0));
});

it('summarises unread notices and pins one alert per open condition', function (): void {
    $user = User::factory()->create();
    inboxDeliver($user, [
        BillingEvent::TrialStarted,
        BillingEvent::PaymentFailed,
        BillingEvent::PaymentFailed,
        BillingEvent::PlanDetailsChanged,
    ]);

    $other = User::factory()->create();
    inboxDeliver($other, [BillingEvent::PaymentFailed]);

    $this->actingAs($user)
        ->getJson(route('notifications.summary'))
        ->assertOk()
        ->assertJsonPath('unread_count', 4)
        ->assertJsonPath('counts.2.count', 2)
        ->assertJsonPath('alerts.0.event', 'plan_details_changed')
        ->assertJsonPath('alerts.1.event', 'payment_failed')
        ->assertJsonCount(2, 'alerts')
        ->assertJsonPath('alerts.1.alert', true);

    $user->notifications()->where('data->type', 'payment_failed')->update(['read_at' => now()]);

    $this->actingAs($user)
        ->getJson(route('notifications.summary'))
        ->assertOk()
        ->assertJsonPath('unread_count', 2)
        ->assertJsonCount(1, 'alerts')
        ->assertJsonPath('alerts.0.event', 'plan_details_changed');
});

it('previews the six newest notices for the bell', function (): void {
    $user = User::factory()->create();
    inboxDeliver($user, array_fill(0, 8, BillingEvent::PaymentReceived));

    $this->actingAs($user)
        ->getJson(route('notifications.recent'))
        ->assertOk()
        ->assertJsonCount(6, 'items')
        ->assertJsonPath('items.0.id', $user->notifications()->value('id'))
        ->assertJsonPath('items.0.read', false)
        ->assertJsonPath('items.0.action.label', 'View billing history');
});

it('keeps another account out of every inbox read', function (): void {
    $stranger = User::factory()->create();
    inboxDeliver($stranger, [BillingEvent::PaymentFailed]);

    $this->actingAs(User::factory()->create())
        ->getJson(route('notifications.summary'))
        ->assertOk()
        ->assertJsonPath('unread_count', 0)
        ->assertJsonCount(0, 'alerts');

    $this->getJson(route('notifications.recent'))
        ->assertOk()
        ->assertJsonCount(0, 'items');
});

it('refuses the inbox to a guest and an unverified learner', function (): void {
    asGuest();

    $this->get(route('notifications.index'))->assertRedirect(route('login'));
    $this->getJson(route('notifications.summary'))->assertUnauthorized();

    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('notifications.index'))
        ->assertRedirect(route('verification.notice'));
});
