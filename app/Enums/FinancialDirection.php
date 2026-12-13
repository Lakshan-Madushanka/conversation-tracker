<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Which way money moved in one financial transaction.
 *
 * Income is money the app received; outcome is money it paid or gave back.
 * The sign is never stored: a refund is an outcome with a positive amount, so
 * a report sums a direction rather than guessing from a minus sign.
 */
enum FinancialDirection: string
{
    case Income = 'income';

    case Outcome = 'outcome';

    public function label(): string
    {
        return match ($this) {
            self::Income => 'Income',
            self::Outcome => 'Outcome',
        };
    }
}
