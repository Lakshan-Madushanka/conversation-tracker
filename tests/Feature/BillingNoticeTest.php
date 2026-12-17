<?php

declare(strict_types=1);

use App\Enums\BillingEvent;
use App\Models\User;
use App\Notifications\BillingNotice;
use Illuminate\Support\Carbon;

/*
 * The notice is delivered on the real mail and database channels. What matters
 * here is that both are generated from the same content: the row the inbox reads
 * says exactly what the email said, and carries the severity and alert markers
 * the UI branches on.
 */

it('writes the inbox row the email describes', function (): void {
    /** @var User $user */
    $user = User::factory()->create(['name' => 'Ada Lovelace']);
    $notice = new BillingNotice(
        event: BillingEvent::PaymentFailed,
        invoiceId: 'in_123',
    );

    $mail = $notice->toMail($user);
    $payload = $notice->toArray($user);

    expect($payload)->toBe([
        'type' => 'payment_failed',
        'title' => 'We could not take your Premium payment',
        'lines' => $mail->introLines,
        'action' => ['label' => 'Manage your plan', 'url' => route('plans.index')],
        'variant' => 'error',
        'alert' => true,
        'alert_key' => 'payment_failed:in_123',
    ])
        ->and($mail->subject)->toBe($payload['title'])
        ->and($mail->greeting)->toBe('Hello, Ada Lovelace.')
        ->and($mail->actionText)->toBe('Manage your plan')
        ->and($mail->actionUrl)->toBe(route('plans.index'));
});

it('stores a notice on the real database channel', function (): void {
    Carbon::setTestNow('2026-12-16 10:00:00');

    /** @var User $user */
    $user = User::factory()->create();

    $user->notify(new BillingNotice(
        event: BillingEvent::TrialStarted,
        endsAt: now()->addDays(7),
        credits: 250,
    ));

    $row = $user->notifications()->sole();

    expect($row->type)->toBe(BillingNotice::class)
        ->and($row->read_at)->toBeNull()
        ->and($row->data['type'])->toBe('trial_started')
        ->and($row->data['variant'])->toBe('success')
        ->and($row->data['alert'])->toBeFalse()
        ->and($row->data['alert_key'])->toBeNull()
        ->and($row->data['lines'])->toBe([
            'Your free Premium trial is active until 23 Dec 2026.',
            '250 credits are available to spend now.',
            'Nothing is charged while the trial runs.',
        ]);
});

it('keeps one alert key for retries of the same failed invoice and none for plan edits', function (): void {
    /** @var User $user */
    $user = User::factory()->create();

    $retried = (new BillingNotice(event: BillingEvent::PaymentFailed, invoiceId: 'in_999'))->toArray($user);
    $otherInvoice = (new BillingNotice(event: BillingEvent::PaymentFailed, invoiceId: 'in_1000'))->toArray($user);
    $planEdit = (new BillingNotice(
        event: BillingEvent::PlanDetailsChanged,
        planName: 'Team',
        changeLines: ['Price: $12.00 → $15.00 per month'],
    ))->toArray($user);

    expect($retried['alert_key'])->toBe('payment_failed:in_999')
        ->and($otherInvoice['alert_key'])->toBe('payment_failed:in_1000')
        ->and($retried['alert'])->toBeTrue()
        ->and($planEdit['alert'])->toBeTrue()
        ->and($planEdit['alert_key'])->toBeNull()
        ->and($planEdit['variant'])->toBe('warning')
        ->and($planEdit['lines'])->toBe([
            'The Team plan you subscribe to is changing:',
            'Price: $12.00 → $15.00 per month',
            'These terms apply from your next renewal — the period you have paid for is unchanged.',
            'You can change or cancel your plan from Plans before then.',
        ]);
});

it('points admin notices at the admin plans screen and learner notices at the catalogue', function (): void {
    /** @var User $user */
    $user = User::factory()->create();

    $admin = (new BillingNotice(
        event: BillingEvent::PlanPriceSyncFailed,
        planName: 'Team',
        planId: 7,
        remainingSubscribers: 3,
        failure: 'Card declined',
    ))->toArray($user);
    $learner = (new BillingNotice(
        event: BillingEvent::PaymentReceived,
        planName: 'Pro',
        amountCents: 2500,
    ))->toArray($user);

    expect($admin['action'])->toBe(['label' => 'Open plans', 'url' => route('admin.plans.index')])
        ->and($admin['alert_key'])->toBe('plan_sync_failed:7')
        ->and($admin['lines'])->not->toBe([])
        ->and($learner['action'])->toBe(['label' => 'View billing history', 'url' => route('settings.billing')])
        ->and($learner['lines'][0])->toBe('We received $25.00 for Pro.');
});
