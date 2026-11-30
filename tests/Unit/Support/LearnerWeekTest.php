<?php

declare(strict_types=1);

use App\Support\LearnerWeek;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

it('places a moment in the Monday-based week of the learner timezone', function (): void {
    $week = LearnerWeek::of(
        CarbonImmutable::parse('2026-10-21 12:00:00', 'UTC'),
        'UTC',
    );

    expect($week->key)->toBe('2026-10-19')
        ->and($week->label)->toBe('19–25 October 2026')
        ->and($week->shortLabel)->toBe('19 Oct');
});

it('keeps Sunday in the week that began on Monday', function (): void {
    $week = LearnerWeek::of(
        CarbonImmutable::parse('2026-10-25 23:00:00', 'UTC'),
        'UTC',
    );

    expect($week->key)->toBe('2026-10-19');
});

it('starts a new week at local Monday midnight', function (): void {
    $week = LearnerWeek::of(
        CarbonImmutable::parse('2026-10-26 00:00:00', 'UTC'),
        'UTC',
    );

    expect($week->key)->toBe('2026-10-26');
});

it('lists recent weeks oldest first and ends with the current week', function (): void {
    $weeks = LearnerWeek::recent(
        CarbonImmutable::parse('2026-10-26 12:00:00', 'UTC'),
        'UTC',
        6,
    );

    expect(array_map(
        fn (LearnerWeek $week): string => $week->key,
        $weeks,
    ))->toBe([
        '2026-09-21',
        '2026-09-28',
        '2026-10-05',
        '2026-10-12',
        '2026-10-19',
        '2026-10-26',
    ]);
});

it('steps back to the previous local week across the spring change', function (): void {
    $week = LearnerWeek::of(
        CarbonImmutable::parse('2026-03-10 12:00:00', 'UTC'),
        'America/New_York',
    );

    expect($week->key)->toBe('2026-03-09')
        ->and($week->start->format('Y-m-d H:i:s'))->toBe('2026-03-09 04:00:00')
        ->and($week->previous()->key)->toBe('2026-03-02')
        ->and($week->previous()->start->format('Y-m-d H:i:s'))->toBe('2026-03-02 05:00:00');
});

it('steps back to the previous local week across the autumn change', function (): void {
    $week = LearnerWeek::of(
        CarbonImmutable::parse('2026-11-02 12:00:00', 'UTC'),
        'America/New_York',
    );

    expect($week->key)->toBe('2026-11-02')
        ->and($week->start->format('Y-m-d H:i:s'))->toBe('2026-11-02 05:00:00')
        ->and($week->previous()->key)->toBe('2026-10-26')
        ->and($week->previous()->start->format('Y-m-d H:i:s'))->toBe('2026-10-26 04:00:00');
});

it('knows whether a moment belongs to the week', function (): void {
    $week = LearnerWeek::of(
        CarbonImmutable::parse('2026-10-26 12:00:00', 'UTC'),
        'UTC',
    );

    expect($week->contains(CarbonImmutable::parse('2026-10-26 00:00:00', 'UTC')))->toBeTrue()
        ->and($week->contains(CarbonImmutable::parse('2026-11-02 00:00:00', 'UTC')))->toBeFalse();
});
