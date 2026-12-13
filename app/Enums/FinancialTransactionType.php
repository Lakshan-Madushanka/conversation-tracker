<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What one financial transaction represents.
 *
 * Subscription payments and top-ups are income; refunds, disputes and Stripe
 * fees are outcome. A manual adjustment may move either way, so its direction
 * is always supplied by the admin and never guessed from the type.
 */
enum FinancialTransactionType: string
{
    case SubscriptionPayment = 'subscription_payment';

    case Topup = 'topup';

    case Refund = 'refund';

    case Dispute = 'dispute';

    case StripeFee = 'stripe_fee';

    case ManualAdjustment = 'manual_adjustment';

    /** The direction a type always moves, or null when the caller decides. */
    public function direction(): ?FinancialDirection
    {
        return match ($this) {
            self::SubscriptionPayment, self::Topup => FinancialDirection::Income,
            self::Refund, self::Dispute, self::StripeFee => FinancialDirection::Outcome,
            self::ManualAdjustment => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::SubscriptionPayment => 'Subscription payment',
            self::Topup => 'Top-up',
            self::Refund => 'Refund',
            self::Dispute => 'Dispute',
            self::StripeFee => 'Stripe fee',
            self::ManualAdjustment => 'Manual adjustment',
        };
    }

    /** Whether this row must carry a reason in its meta. */
    public function requiresReason(): bool
    {
        return $this === self::ManualAdjustment;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $type): string => $type->value, self::cases());
    }
}
