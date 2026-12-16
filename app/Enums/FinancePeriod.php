<?php

declare(strict_types=1);

namespace App\Enums;

use Carbon\CarbonImmutable;

/**
 * How the finance dashboard slices its trend, and which range picker it shows.
 */
enum FinancePeriod: string
{
    case Day = 'day';

    case Week = 'week';

    case Month = 'month';

    public static function fromQuery(?string $value): self
    {
        return self::tryFrom($value ?? '') ?? self::Day;
    }

    public function label(): string
    {
        return match ($this) {
            self::Day => 'By day',
            self::Week => 'By week',
            self::Month => 'By month',
        };
    }

    public function trendLabel(): string
    {
        return match ($this) {
            self::Day => 'Day',
            self::Week => 'Week starting',
            self::Month => 'Month',
        };
    }

    /**
     * @return list<string>
     */
    public function selectionKeys(): array
    {
        return match ($this) {
            self::Day => ['month'],
            self::Week => ['from_month', 'to_month'],
            self::Month => ['from_year', 'to_year'],
        };
    }

    /**
     * @return array<string, string>
     */
    public function defaultSelection(CarbonImmutable $today): array
    {
        return match ($this) {
            self::Day => ['month' => $today->format('Y-m')],
            self::Week => [
                'from_month' => $today->format('Y-m'),
                'to_month' => $today->format('Y-m'),
            ],
            self::Month => [
                'from_year' => $today->format('Y'),
                'to_year' => $today->format('Y'),
            ],
        };
    }

    /** Most units a selection may cover, or null when the range is one month. */
    public function maxSelectedUnits(): ?int
    {
        return match ($this) {
            self::Day => null,
            self::Week => 24,
            self::Month => 10,
        };
    }
}
