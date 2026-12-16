<?php

declare(strict_types=1);

use App\Enums\BillingEvent;
use App\Enums\NotificationVariant;

/*
 * The catalogue of billing notices is fixed, and the UI branches on these three
 * traits alone: variant drives the Alert styling and the filter, and the alert
 * flag decides whether a notice also pins a banner. The stored value is what the
 * notifications row keeps, so renaming a case must never move it.
 */

it('keeps a stable stored value for every billing event', function (): void {
    expect(array_column(BillingEvent::cases(), 'value'))->toBe([
        'trial_started',
        'trial_ending_soon',
        'subscription_started',
        'payment_received',
        'renewal_upcoming',
        'payment_failed',
        'topup_purchased',
        'plan_upgraded',
        'plan_downgrade_scheduled',
        'subscription_cancelled',
        'subscription_resumed',
        'subscription_ended',
        'plan_details_changed',
        'plan_price_sync_failed',
    ]);
});

it('reads a positive money event as a success', function (): void {
    expect(BillingEvent::TrialStarted->variant())->toBe(NotificationVariant::Success)
        ->and(BillingEvent::SubscriptionStarted->variant())->toBe(NotificationVariant::Success)
        ->and(BillingEvent::PaymentReceived->variant())->toBe(NotificationVariant::Success)
        ->and(BillingEvent::TopupPurchased->variant())->toBe(NotificationVariant::Success)
        ->and(BillingEvent::PlanUpgraded->variant())->toBe(NotificationVariant::Success)
        ->and(BillingEvent::SubscriptionResumed->variant())->toBe(NotificationVariant::Success);
});

it('reads an advance notice or an ending as a warning', function (): void {
    expect(BillingEvent::TrialEndingSoon->variant())->toBe(NotificationVariant::Warning)
        ->and(BillingEvent::RenewalUpcoming->variant())->toBe(NotificationVariant::Warning)
        ->and(BillingEvent::PlanDowngradeScheduled->variant())->toBe(NotificationVariant::Warning)
        ->and(BillingEvent::SubscriptionCancelled->variant())->toBe(NotificationVariant::Warning)
        ->and(BillingEvent::SubscriptionEnded->variant())->toBe(NotificationVariant::Warning)
        ->and(BillingEvent::PlanDetailsChanged->variant())->toBe(NotificationVariant::Warning);
});

it('reads money trouble as an error', function (): void {
    expect(BillingEvent::PaymentFailed->variant())->toBe(NotificationVariant::Error)
        ->and(BillingEvent::PlanPriceSyncFailed->variant())->toBe(NotificationVariant::Error);
});

it('pins an alert only for the events that must stay visible', function (): void {
    $alerting = array_values(array_map(
        fn (BillingEvent $event): string => $event->value,
        array_filter(BillingEvent::cases(), fn (BillingEvent $event): bool => $event->isAlert()),
    ));

    expect($alerting)->toBe([
        'payment_failed',
        'plan_details_changed',
        'plan_price_sync_failed',
    ]);
});

it('addresses only the price-sync failure at admins', function (): void {
    expect(BillingEvent::PlanPriceSyncFailed->isAdminNotice())->toBeTrue()
        ->and(BillingEvent::PaymentFailed->isAdminNotice())->toBeFalse()
        ->and(BillingEvent::PlanDetailsChanged->isAdminNotice())->toBeFalse();
});

it('titles every notice in words for both channels', function (): void {
    foreach (BillingEvent::cases() as $event) {
        expect($event->title())->toBeString()->not->toBe('');
    }
});

it('names each variant for its filter chip', function (): void {
    expect(NotificationVariant::Success->label())->toBe('Success')
        ->and(NotificationVariant::Warning->label())->toBe('Warning')
        ->and(NotificationVariant::Error->label())->toBe('Error')
        ->and(NotificationVariant::Error->pluralLabel())->toBe('Errors')
        ->and(NotificationVariant::cases())->toHaveCount(3);
});
