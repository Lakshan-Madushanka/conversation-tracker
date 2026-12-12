<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * The credit cost of one AI call, exactly as the Premium spec defines it.
 *
 * Rates are dollars per one million tokens and a credit value is dollars per
 * credit, both decimal strings, so nothing here passes through a float.
 * credits_used is rounded up to the stored six-decimal precision: the ledger
 * may overstate a charge by a rounding dust, never understate it.
 */
final readonly class CreditCostCalculator
{
    /** Decimal places a credit amount is stored at. */
    private const int CREDIT_SCALE = 6;

    /** Internal working precision for money maths. */
    private const int WORK_SCALE = 12;

    /**
     * @return array{ai_charge: string, platform_charge: string, total_charge: string, credits_used: string}
     *
     * @throws InvalidArgumentException when a rate input is unusable
     */
    public static function calculate(
        int $inputTokens,
        int $outputTokens,
        string $inputRatePerMillion,
        string $outputRatePerMillion,
        string $creditValue,
        ?string $platformChargeRate = null,
    ): array {
        if ($inputTokens < 0 || $outputTokens < 0) {
            throw new InvalidArgumentException('Token counts cannot be negative.');
        }

        $inputRatePerMillion = NumericString::of($inputRatePerMillion);
        $outputRatePerMillion = NumericString::of($outputRatePerMillion);
        $creditValue = NumericString::of($creditValue);

        if (bccomp($creditValue, '0', self::WORK_SCALE) <= 0) {
            throw new InvalidArgumentException('A credit must have a positive dollar value.');
        }

        $platformChargeRate = NumericString::of(
            $platformChargeRate ?? (string) config('billing.platform_charge_rate'),
        );

        $aiCharge = bcadd(
            self::tokensCharge($inputTokens, $inputRatePerMillion),
            self::tokensCharge($outputTokens, $outputRatePerMillion),
            self::WORK_SCALE,
        );

        $platformCharge = bcmul($aiCharge, $platformChargeRate, self::WORK_SCALE);
        $totalCharge = bcadd($aiCharge, $platformCharge, self::WORK_SCALE);

        return [
            'ai_charge' => self::roundTo($aiCharge, 8),
            'platform_charge' => self::roundTo($platformCharge, 8),
            'total_charge' => self::roundTo($totalCharge, 8),
            'credits_used' => self::ceilTo(
                bcdiv($totalCharge, $creditValue, self::WORK_SCALE),
                self::CREDIT_SCALE,
            ),
        ];
    }

    /**
     * Tokens at a dollars-per-million rate, as a dollar amount.
     *
     * @return numeric-string
     */
    private static function tokensCharge(int $tokens, string $ratePerMillion): string
    {
        return bcdiv(
            bcmul((string) $tokens, NumericString::of($ratePerMillion), self::WORK_SCALE),
            '1000000',
            self::WORK_SCALE,
        );
    }

    /**
     * Truncates a value to the given decimal places for storage.
     *
     * @return numeric-string
     */
    private static function roundTo(string $value, int $places): string
    {
        return bcadd(NumericString::of($value), '0', $places);
    }

    /**
     * Rounds a value up to the given decimal places.
     *
     * @return numeric-string
     */
    private static function ceilTo(string $value, int $places): string
    {
        $value = NumericString::of($value);
        $truncated = bcadd($value, '0', $places);

        if (bccomp($truncated, $value, self::WORK_SCALE) < 0) {
            return bcadd(
                $truncated,
                NumericString::of('0.'.str_repeat('0', $places - 1).'1'),
                $places,
            );
        }

        return $truncated;
    }
}
