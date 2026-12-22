<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Converts between the decimal dollar strings stored for AI charges and the
 * integer cents the finance ledger uses, and spells a cent amount the way the
 * learner reads a price.
 *
 * The conversion is rounded half up once, at the boundary, so a daily total
 * never drifts from the sum of its parts by a stray float.
 */
final readonly class Money
{
    /** @param  numeric-string  $dollars */
    public static function toCents(string $dollars): int
    {
        return (int) bcadd(bcmul(NumericString::of($dollars), '100', 4), '0.5', 0);
    }

    /**
     * The dollars a cent amount represents, as a decimal string.
     *
     * @return numeric-string
     */
    public static function toDollars(int $cents, int $scale = 8): string
    {
        return bcdiv((string) $cents, '100', $scale);
    }

    /** A cent amount as the learner reads a price, e.g. "$12.00". */
    public static function price(int $cents): string
    {
        return '$'.intdiv($cents, 100).'.'.str_pad(
            (string) ($cents % 100),
            2,
            '0',
            STR_PAD_LEFT,
        );
    }
}
