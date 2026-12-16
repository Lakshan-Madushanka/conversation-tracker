<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The billing and subscription moments worth telling someone about.
 *
 * Each case is the value stored with the notification and carries the fixed
 * traits of that notice: its title, how severe it reads, whether it also pins a
 * top-of-page alert, and whether its recipient is an admin rather than a learner.
 * The values that change per delivery (amounts, dates, plan names) belong to
 * App\Notifications\BillingNotice.
 */
enum BillingEvent: string
{
    case TrialStarted = 'trial_started';

    case TrialEndingSoon = 'trial_ending_soon';

    case SubscriptionStarted = 'subscription_started';

    case PaymentReceived = 'payment_received';

    case RenewalUpcoming = 'renewal_upcoming';

    case PaymentFailed = 'payment_failed';

    case TopupPurchased = 'topup_purchased';

    case PlanUpgraded = 'plan_upgraded';

    case PlanDowngradeScheduled = 'plan_downgrade_scheduled';

    case SubscriptionCancelled = 'subscription_cancelled';

    case SubscriptionResumed = 'subscription_resumed';

    case SubscriptionEnded = 'subscription_ended';

    case PlanDetailsChanged = 'plan_details_changed';

    case PlanPriceSyncFailed = 'plan_price_sync_failed';

    /**
     * The heading of the notice, used as both the email subject and the in-app
     * title so the two channels can never state the event differently.
     */
    public function title(): string
    {
        return match ($this) {
            self::TrialStarted => 'Your free trial is active',
            self::TrialEndingSoon => 'Your free Premium trial ends soon',
            self::SubscriptionStarted => 'Your Premium subscription is active',
            self::PaymentReceived => 'We received your payment',
            self::RenewalUpcoming => 'Your subscription renews soon',
            self::PaymentFailed => 'We could not take your Premium payment',
            self::TopupPurchased => 'Extra credits added',
            self::PlanUpgraded => 'Your plan was upgraded',
            self::PlanDowngradeScheduled => 'Your plan changes at the next renewal',
            self::SubscriptionCancelled => 'Your subscription is cancelled',
            self::SubscriptionResumed => 'Your subscription is active again',
            self::SubscriptionEnded => 'Your Premium subscription has ended',
            self::PlanDetailsChanged => 'Your plan details are changing',
            self::PlanPriceSyncFailed => 'Plan price sync failed',
        };
    }

    public function variant(): NotificationVariant
    {
        return match ($this) {
            self::TrialStarted,
            self::SubscriptionStarted,
            self::PaymentReceived,
            self::TopupPurchased,
            self::PlanUpgraded,
            self::SubscriptionResumed => NotificationVariant::Success,

            self::TrialEndingSoon,
            self::RenewalUpcoming,
            self::PlanDowngradeScheduled,
            self::SubscriptionCancelled,
            self::SubscriptionEnded,
            self::PlanDetailsChanged => NotificationVariant::Warning,

            self::PaymentFailed,
            self::PlanPriceSyncFailed => NotificationVariant::Error,
        };
    }

    /** Whether the notice also pins a dismissible alert above every screen. */
    public function isAlert(): bool
    {
        return in_array($this, [
            self::PaymentFailed,
            self::PlanDetailsChanged,
            self::PlanPriceSyncFailed,
        ], true);
    }

    /** Whether the recipient is an admin acting on the catalogue. */
    public function isAdminNotice(): bool
    {
        return $this === self::PlanPriceSyncFailed;
    }
}
