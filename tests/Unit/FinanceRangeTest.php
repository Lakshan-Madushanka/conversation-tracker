<?php

declare(strict_types=1);

use App\Enums\FinancePeriod;
use App\Support\FinanceRange;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

function financeToday(): CarbonImmutable
{
    return CarbonImmutable::create(2026, 12, 16, 10, 0, 0, 'UTC');
}

it('defaults a day view to the current month', function (): void {
    $range = FinanceRange::resolve(FinancePeriod::Day, [], financeToday());

    expect($range->from->toDateString())->toBe('2026-12-01')
        ->and($range->to->toDateString())->toBe('2026-12-31')
        ->and($range->selection)->toBe(['month' => '2026-12'])
        ->and($range->label())->toBe('1–31 Dec 2026')
        ->and($range->buckets())->toHaveCount(31)
        ->and($range->buckets()[0])->toMatchArray([
            'key' => '2026-12-01',
            'label' => '1 Dec',
        ])
        ->and($range->buckets()[30]['key'])->toBe('2026-12-31');
});

it('selects a past month and clamps a future or malformed one', function (): void {
    $range = FinanceRange::resolve(FinancePeriod::Day, ['month' => '2026-11'], financeToday());

    expect($range->from->toDateString())->toBe('2026-11-01')
        ->and($range->to->toDateString())->toBe('2026-11-30')
        ->and($range->selection)->toBe(['month' => '2026-11'])
        ->and($range->buckets())->toHaveCount(30);

    expect(FinanceRange::resolve(FinancePeriod::Day, ['month' => '2027-03'], financeToday())->selection)
        ->toBe(['month' => '2026-12'])
        ->and(FinanceRange::resolve(FinancePeriod::Day, ['month' => 'not-a-month'], financeToday())->selection)
        ->toBe(['month' => '2026-12']);
});

it('covers a selected month range with clipped weekly buckets', function (): void {
    $range = FinanceRange::resolve(FinancePeriod::Week, [
        'from_month' => '2026-09',
        'to_month' => '2026-12',
    ], financeToday());

    $buckets = $range->buckets();

    expect($range->from->toDateString())->toBe('2026-09-01')
        ->and($range->to->toDateString())->toBe('2026-12-31')
        ->and($range->selection)->toBe(['from_month' => '2026-09', 'to_month' => '2026-12'])
        ->and($range->label())->toBe('1 Sep 2026 – 31 Dec 2026')
        ->and($buckets[0]['key'])->toBe('2026-09-01')
        ->and($buckets[array_key_last($buckets)]['end']->toDateString())->toBe('2026-12-31');

    foreach ($buckets as $index => $bucket) {
        if ($index > 0) {
            expect($bucket['start']->dayOfWeek)->toBe(CarbonInterface::MONDAY)
                ->and($bucket['start']->toDateString())
                ->toBe($buckets[$index - 1]['end']->addDay()->toDateString());
        }
    }
});

it('defaults a week view to the current month', function (): void {
    $range = FinanceRange::resolve(FinancePeriod::Week, [], financeToday());

    expect($range->from->toDateString())->toBe('2026-12-01')
        ->and($range->to->toDateString())->toBe('2026-12-31')
        ->and($range->selection)->toBe(['from_month' => '2026-12', 'to_month' => '2026-12']);
});

it('swaps reversed month ranges, clamps the future and limits the span', function (): void {
    $reversed = FinanceRange::resolve(FinancePeriod::Week, [
        'from_month' => '2026-12',
        'to_month' => '2026-01',
    ], financeToday());

    $future = FinanceRange::resolve(FinancePeriod::Week, [
        'from_month' => '2026-11',
        'to_month' => '2027-05',
    ], financeToday());

    $oversized = FinanceRange::resolve(FinancePeriod::Week, [
        'from_month' => '2024-01',
        'to_month' => '2026-12',
    ], financeToday());

    expect($reversed->selection)->toBe(['from_month' => '2026-01', 'to_month' => '2026-12'])
        ->and($future->selection)->toBe(['from_month' => '2026-11', 'to_month' => '2026-12'])
        ->and($oversized->selection)->toBe(['from_month' => '2025-01', 'to_month' => '2026-12']);
});

it('defaults a month view to the current year', function (): void {
    $range = FinanceRange::resolve(FinancePeriod::Month, [], financeToday());

    expect($range->from->toDateString())->toBe('2026-01-01')
        ->and($range->to->toDateString())->toBe('2026-12-31')
        ->and($range->selection)->toBe(['from_year' => '2026', 'to_year' => '2026'])
        ->and($range->label())->toBe('2026')
        ->and($range->buckets())->toHaveCount(12)
        ->and($range->buckets()[0]['label'])->toBe('Jan 2026')
        ->and($range->buckets()[11]['key'])->toBe('2026-12-01');
});

it('covers a selected year range and normalises its bounds', function (): void {
    $selected = FinanceRange::resolve(FinancePeriod::Month, [
        'from_year' => '2024',
        'to_year' => '2026',
    ], financeToday());

    $reversed = FinanceRange::resolve(FinancePeriod::Month, [
        'from_year' => '2026',
        'to_year' => '2024',
    ], financeToday());

    $future = FinanceRange::resolve(FinancePeriod::Month, [
        'from_year' => '2024',
        'to_year' => '2030',
    ], financeToday());

    $oversized = FinanceRange::resolve(FinancePeriod::Month, [
        'from_year' => '2000',
        'to_year' => '2026',
    ], financeToday());

    expect($selected->label())->toBe('2024 – 2026')
        ->and($selected->from->toDateString())->toBe('2024-01-01')
        ->and($selected->to->toDateString())->toBe('2026-12-31')
        ->and($selected->buckets())->toHaveCount(36)
        ->and($reversed->selection)->toBe(['from_year' => '2024', 'to_year' => '2026'])
        ->and($future->selection)->toBe(['from_year' => '2024', 'to_year' => '2026'])
        ->and($oversized->selection)->toBe(['from_year' => '2017', 'to_year' => '2026']);
});

it('falls back to defaults for malformed month and year values', function (): void {
    expect(FinanceRange::resolve(FinancePeriod::Week, [
        'from_month' => '2026-13',
        'to_month' => ['nested'],
    ], financeToday())->selection)->toBe(['from_month' => '2026-12', 'to_month' => '2026-12'])
        ->and(FinanceRange::resolve(FinancePeriod::Month, [
            'from_year' => '26',
            'to_year' => 'abcd',
        ], financeToday())->selection)->toBe(['from_year' => '2026', 'to_year' => '2026']);
});
