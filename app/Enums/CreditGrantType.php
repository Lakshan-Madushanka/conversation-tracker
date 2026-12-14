<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why a batch of credits exists.
 *
 * Trial and plan credits are the period's allowance: they are drawn first and
 * never roll over. Top-up credits are bought money already spent, so they are
 * drawn last and always expire at the end of the current billing period. An
 * adjustment is an admin's correction or goodwill grant, so it joins the
 * period's allowance and must carry a reason in the audit trail.
 */
enum CreditGrantType: string
{
    case Trial = 'trial';

    case Plan = 'plan';

    case Topup = 'topup';

    case Adjustment = 'adjustment';

    /** Whether these credits were bought outright rather than granted by a plan. */
    public function isTopup(): bool
    {
        return $this === self::Topup;
    }

    /** Whether the plan's period limit is defined by this kind of grant. */
    public function countsTowardsPlanLimit(): bool
    {
        return $this !== self::Topup;
    }

    public function label(): string
    {
        return match ($this) {
            self::Trial => 'Trial',
            self::Plan => 'Plan',
            self::Topup => 'Top-up',
            self::Adjustment => 'Adjustment',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $type): string => $type->value, self::cases());
    }
}
