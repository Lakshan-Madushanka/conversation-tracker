<?php

declare(strict_types=1);

use App\Enums\FinancePeriod;
use Carbon\CarbonImmutable;

it('reads a known period and falls back to day', function (): void {
    expect(FinancePeriod::fromQuery('week'))->toBe(FinancePeriod::Week)
        ->and(FinancePeriod::fromQuery('month'))->toBe(FinancePeriod::Month)
        ->and(FinancePeriod::fromQuery('day'))->toBe(FinancePeriod::Day)
        ->and(FinancePeriod::fromQuery('year'))->toBe(FinancePeriod::Day)
        ->and(FinancePeriod::fromQuery(null))->toBe(FinancePeriod::Day);
});

it('labels each period and its trend column', function (): void {
    expect(FinancePeriod::Day->label())->toBe('By day')
        ->and(FinancePeriod::Week->label())->toBe('By week')
        ->and(FinancePeriod::Month->label())->toBe('By month')
        ->and(FinancePeriod::Day->trendLabel())->toBe('Day')
        ->and(FinancePeriod::Week->trendLabel())->toBe('Week starting')
        ->and(FinancePeriod::Month->trendLabel())->toBe('Month');
});

it('names its selection keys and natural defaults', function (): void {
    $today = CarbonImmutable::create(2026, 12, 16, 9, 0, 0, 'UTC');

    expect(FinancePeriod::Day->selectionKeys())->toBe(['month'])
        ->and(FinancePeriod::Week->selectionKeys())->toBe(['from_month', 'to_month'])
        ->and(FinancePeriod::Month->selectionKeys())->toBe(['from_year', 'to_year'])
        ->and(FinancePeriod::Day->defaultSelection($today))->toBe(['month' => '2026-12'])
        ->and(FinancePeriod::Week->defaultSelection($today))
        ->toBe(['from_month' => '2026-12', 'to_month' => '2026-12'])
        ->and(FinancePeriod::Month->defaultSelection($today))
        ->toBe(['from_year' => '2026', 'to_year' => '2026']);
});

it('caps the selected span by unit', function (): void {
    expect(FinancePeriod::Day->maxSelectedUnits())->toBeNull()
        ->and(FinancePeriod::Week->maxSelectedUnits())->toBe(24)
        ->and(FinancePeriod::Month->maxSelectedUnits())->toBe(10);
});
