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
            self::AiPricingSync => 'admin',
            self::FinanceReconciliation,
            self::FinanceReconciliationMismatch => 'finance',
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
            self::FinanceReconciliation => 'Stripe reconciliation completed',
            self::FinanceReconciliationMismatch => 'Stripe reconciliation mismatch',
            self::WebhookProcessed => 'Stripe webhook processed',
        };
    }
}
