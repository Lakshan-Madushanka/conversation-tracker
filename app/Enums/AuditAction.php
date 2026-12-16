<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The stable name of one audited event.
 *
 * The stored value is what the audit viewer filters on and what a report may
 * rely on, so it never changes once shipped. The label is the sentence a
 * person reads, and the channel groups rows for the viewer and retention.
 */
enum AuditAction: string
{
    case AiFeatureSettingUpdated = 'ai.feature_setting.updated';

    case AiModelRateInserted = 'ai.model.rate.inserted';

    case AiModelActivated = 'ai.model.activated';

    case AiModelRetired = 'ai.model.retired';

    case AiPricingSync = 'ai.pricing.sync';

    case BillingTrialStarted = 'billing.trial.started';

    case BillingSubscribed = 'billing.subscription.subscribed';

    case BillingCancelled = 'billing.subscription.cancelled';

    case BillingResumed = 'billing.subscription.resumed';

    case BillingPlanChanged = 'billing.subscription.plan_changed';

    case BillingDowngradeScheduled = 'billing.subscription.downgrade_scheduled';

    case AgreementAccepted = 'billing.agreement.accepted';

    case CreditGranted = 'billing.credit.granted';

    case CreditExpired = 'billing.credit.expired';

    case CreditAdjusted = 'billing.credit.adjusted';

    case AccountRoleChanged = 'admin.account.role_changed';

    case AccountSuspended = 'admin.account.suspended';

    case AccountReinstated = 'admin.account.reinstated';

    case AdminLogin = 'admin.login';

    case AvatarDefaultUpdated = 'admin.avatar.default_updated';

    case AdminPlanCreated = 'admin.plan.created';

    case AdminPlanUpdated = 'admin.plan.updated';

    case AdminPlanActivated = 'admin.plan.activated';

    case AdminPlanDeactivated = 'admin.plan.deactivated';

    case AdminPlanDeleted = 'admin.plan.deleted';

    case AdminPlanSubscribersMoved = 'admin.plan.subscribers_moved';

    case AdminPlanCommonBenefitsUpdated = 'admin.plan.common_benefits_updated';

    case FinanceReportViewed = 'finance.report.viewed';

    case FinanceExportDownloaded = 'finance.export.downloaded';

    case FinanceSubscribersViewed = 'finance.subscribers.viewed';

    case FinanceSubscribersExported = 'finance.subscribers.exported';

    case DataExported = 'data.exported';

    case FinanceReconciliation = 'finance.reconciliation.completed';

    case FinanceReconciliationMismatch = 'finance.reconciliation.mismatch';

    case WebhookProcessed = 'webhook.processed';

    /** The log the row belongs to. */
    public function channel(): string
    {
        return match ($this) {
            self::AiFeatureSettingUpdated,
            self::AiModelRateInserted,
            self::AiModelActivated,
            self::AiModelRetired,
            self::AiPricingSync,
            self::AccountRoleChanged,
            self::AccountSuspended,
            self::AccountReinstated,
            self::AdminLogin,
            self::AvatarDefaultUpdated,
            self::AdminPlanCreated,
            self::AdminPlanUpdated,
            self::AdminPlanActivated,
            self::AdminPlanDeactivated,
            self::AdminPlanDeleted,
            self::AdminPlanSubscribersMoved,
            self::AdminPlanCommonBenefitsUpdated => 'admin',
            self::BillingTrialStarted,
            self::BillingSubscribed,
            self::BillingCancelled,
            self::BillingResumed,
            self::BillingPlanChanged,
            self::BillingDowngradeScheduled,
            self::AgreementAccepted,
            self::CreditGranted,
            self::CreditExpired,
            self::CreditAdjusted => 'billing',
            self::FinanceReportViewed,
            self::FinanceExportDownloaded,
            self::FinanceSubscribersViewed,
            self::FinanceSubscribersExported,
            self::FinanceReconciliation,
            self::FinanceReconciliationMismatch => 'finance',
            self::DataExported,
            self::WebhookProcessed => 'system',
        };
    }

    /** The words shown to an admin. */
    public function label(): string
    {
        return match ($this) {
            self::AiFeatureSettingUpdated => 'AI feature setting updated',
            self::AiModelRateInserted => 'AI model rate inserted',
            self::AiModelActivated => 'AI model activated',
            self::AiModelRetired => 'AI model retired',
            self::AiPricingSync => 'AI pricing synced',
            self::BillingTrialStarted => 'Trial started',
            self::BillingSubscribed => 'Subscription started',
            self::BillingCancelled => 'Subscription cancelled',
            self::BillingResumed => 'Subscription resumed',
            self::BillingPlanChanged => 'Plan changed',
            self::BillingDowngradeScheduled => 'Downgrade scheduled',
            self::AgreementAccepted => 'Agreement accepted',
            self::CreditGranted => 'Credits granted',
            self::CreditExpired => 'Credits expired',
            self::CreditAdjusted => 'Credits adjusted',
            self::AccountRoleChanged => 'Account role changed',
            self::AccountSuspended => 'Account suspended',
            self::AccountReinstated => 'Account reinstated',
            self::AdminLogin => 'Admin signed in',
            self::AvatarDefaultUpdated => 'Default avatar changed',
            self::AdminPlanCreated => 'Subscription plan created',
            self::AdminPlanUpdated => 'Subscription plan updated',
            self::AdminPlanActivated => 'Subscription plan activated',
            self::AdminPlanDeactivated => 'Subscription plan deactivated',
            self::AdminPlanDeleted => 'Subscription plan deleted',
            self::AdminPlanSubscribersMoved => 'Plan subscribers moved',
            self::AdminPlanCommonBenefitsUpdated => 'Shared benefits updated',
            self::FinanceReportViewed => 'Finance report viewed',
            self::FinanceExportDownloaded => 'Finance export downloaded',
            self::FinanceSubscribersViewed => 'Subscribers directory viewed',
            self::FinanceSubscribersExported => 'Subscribers export downloaded',
            self::DataExported => 'Data exported',
            self::FinanceReconciliation => 'Stripe reconciliation completed',
            self::FinanceReconciliationMismatch => 'Stripe reconciliation mismatch',
            self::WebhookProcessed => 'Stripe webhook processed',
        };
    }

    /**
     * Whether the action records someone reading a report rather than changing
     * something. View rows stay in the audit trail but are left out of feeds
     * that show what changed.
     */
    public function isView(): bool
    {
        return in_array($this, [
            self::FinanceReportViewed,
            self::FinanceSubscribersViewed,
        ], true);
    }

    /**
     * Every action that belongs to one channel, for the audit viewer filter.
     *
     * @return list<self>
     */
    public static function inChannel(string $channel): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $action): bool => $action->channel() === $channel,
        ));
    }
}
