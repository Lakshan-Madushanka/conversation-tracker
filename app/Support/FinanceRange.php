<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\FinancePeriod;
use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * The calendar range the finance dashboard is looking at.
 *
 * The URL names the selection in whole months or years; this turns it into the
 * canonical first and last day of that selection, so totals, trend buckets and
 * exports all read the same bounds. Missing or malformed values fall back to
 * natural calendar defaults rather than failing a page visit.
 */
final readonly class FinanceRange
{
    /**
     * @param  array<string, string>  $selection
     */
    private function __construct(
        public FinancePeriod $period,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public array $selection,
    ) {}

    /**
     * @param  array<string, mixed>  $query
     */
    public static function resolve(FinancePeriod $period, array $query, ?CarbonImmutable $today = null): self
    {
        $today = ($today ?? CarbonImmutable::now())->startOfDay();

        return match ($period) {
            FinancePeriod::Day => self::day($query['month'] ?? null, $today),
            FinancePeriod::Week => self::week($query['from_month'] ?? null, $query['to_month'] ?? null, $today),
            FinancePeriod::Month => self::month($query['from_year'] ?? null, $query['to_year'] ?? null, $today),
        };
    }

    /**
     * The trend buckets, oldest first, clipped to the range edges.
     *
     * @return list<array{key: string, start: CarbonImmutable, end: CarbonImmutable, label: string}>
     */
    public function buckets(): array
    {
        $buckets = [];
        $rangeEnd = $this->to->endOfDay();
        $cursor = $this->from->startOfDay();

        while ($cursor->lessThanOrEqualTo($rangeEnd)) {
            $bucketEnd = match ($this->period) {
                FinancePeriod::Day => $cursor->endOfDay(),
                FinancePeriod::Week => $cursor->endOfWeek()->endOfDay(),
                FinancePeriod::Month => $cursor->endOfMonth()->endOfDay(),
            };

            if ($bucketEnd->greaterThan($rangeEnd)) {
                $bucketEnd = $rangeEnd;
            }

            $buckets[] = [
                'key' => $cursor->toDateString(),
                'start' => $cursor,
                'end' => $bucketEnd,
                'label' => match ($this->period) {
                    FinancePeriod::Day => $cursor->format('j M'),
                    FinancePeriod::Week => $cursor->format('j M Y'),
                    FinancePeriod::Month => $cursor->format('M Y'),
                },
            ];

            $cursor = match ($this->period) {
                FinancePeriod::Day => $cursor->addDay()->startOfDay(),
                FinancePeriod::Week => $cursor->endOfWeek()->addDay()->startOfDay(),
                FinancePeriod::Month => $cursor->endOfMonth()->addDay()->startOfMonth(),
            };
        }

        return $buckets;
    }

    public function label(): string
    {
        return match ($this->period) {
            FinancePeriod::Day => $this->from->format('j').'–'.$this->to->format('j M Y'),
            FinancePeriod::Week => $this->from->format('j M Y').' – '.$this->to->format('j M Y'),
            FinancePeriod::Month => $this->selection['from_year'] === $this->selection['to_year']
                ? $this->selection['from_year']
                : $this->selection['from_year'].' – '.$this->selection['to_year'],
        };
    }

    private static function day(mixed $month, CarbonImmutable $today): self
    {
        $current = $today->startOfMonth();
        $start = self::parseMonth($month, $today->getTimezone()) ?? $current;

        if ($start->greaterThan($current)) {
            $start = $current;
        }

        return new self(
            FinancePeriod::Day,
            $start,
            $start->endOfMonth(),
            ['month' => $start->format('Y-m')],
        );
    }

    private static function week(mixed $fromValue, mixed $toValue, CarbonImmutable $today): self
    {
        $current = $today->startOfMonth();
        $from = self::parseMonth($fromValue, $today->getTimezone()) ?? $current;
        $to = self::parseMonth($toValue, $today->getTimezone()) ?? $current;

        if ($from->greaterThan($current)) {
            $from = $current;
        }

        if ($to->greaterThan($current)) {
            $to = $current;
        }

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        $max = (int) FinancePeriod::Week->maxSelectedUnits();

        if ((int) $from->diffInMonths($to) + 1 > $max) {
            $from = $to->subMonths($max - 1);
        }

        return new self(
            FinancePeriod::Week,
            $from->startOfMonth(),
            $to->endOfMonth(),
            [
                'from_month' => $from->format('Y-m'),
                'to_month' => $to->format('Y-m'),
            ],
        );
    }

    private static function month(mixed $fromValue, mixed $toValue, CarbonImmutable $today): self
    {
        $currentYear = (int) $today->format('Y');
        $fromYear = min(self::parseYear($fromValue) ?? $currentYear, $currentYear);
        $toYear = min(self::parseYear($toValue) ?? $currentYear, $currentYear);

        if ($fromYear > $toYear) {
            [$fromYear, $toYear] = [$toYear, $fromYear];
        }

        $max = (int) FinancePeriod::Month->maxSelectedUnits();

        if ($toYear - $fromYear + 1 > $max) {
            $fromYear = $toYear - $max + 1;
        }

        return new self(
            FinancePeriod::Month,
            $today->setDate($fromYear, 1, 1)->startOfDay(),
            $today->setDate($toYear, 12, 31)->endOfDay(),
            [
                'from_year' => (string) $fromYear,
                'to_year' => (string) $toYear,
            ],
        );
    }

    private static function parseMonth(mixed $value, DateTimeZone $timezone): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $matches) !== 1) {
            return null;
        }

        $year = (int) $matches[1];

        if ($year < 1000) {
            return null;
        }

        return CarbonImmutable::create($year, (int) $matches[2], 1, 0, 0, 0, $timezone);
    }

    private static function parseYear(mixed $value): ?int
    {
        if (! is_string($value) || preg_match('/^\d{4}$/', $value) !== 1) {
            return null;
        }

        $year = (int) $value;

        return $year >= 1000 ? $year : null;
    }
}
