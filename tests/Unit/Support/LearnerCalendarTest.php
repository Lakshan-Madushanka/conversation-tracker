<?php

declare(strict_types=1);

use App\Support\LearnerCalendar;
use Tests\TestCase;

uses(TestCase::class);

it('builds local day windows across a daylight-saving change', function (): void {
    $days = LearnerCalendar::days(
        '2026-03-07 05:00:00',
        '2026-03-09 05:00:00',
        'America/New_York',
    );

    expect($days)->toHaveCount(3)
        ->and($days[0]['key'])->toBe('2026-03-07')
        ->and($days[0]['start']->format('Y-m-d H:i:s'))->toBe('2026-03-07 05:00:00')
        ->and($days[0]['end']->format('Y-m-d H:i:s'))->toBe('2026-03-08 05:00:00')
        ->and($days[1]['key'])->toBe('2026-03-08')
        ->and($days[1]['start']->format('Y-m-d H:i:s'))->toBe('2026-03-08 05:00:00')
        ->and($days[1]['end']->format('Y-m-d H:i:s'))->toBe('2026-03-09 04:00:00')
        ->and($days[2]['key'])->toBe('2026-03-09')
        ->and($days[2]['start']->format('Y-m-d H:i:s'))->toBe('2026-03-09 04:00:00');
});

it('builds local week windows on Monday boundaries', function (): void {
    $weeks = LearnerCalendar::weeks(
        '2026-03-05 12:00:00',
        '2026-03-18 12:00:00',
        'America/New_York',
    );

    expect(array_keys($weeks))->toBe(['2026-03-02', '2026-03-09', '2026-03-16'])
        ->and($weeks['2026-03-09']['week']->start->format('Y-m-d H:i:s'))->toBe('2026-03-09 04:00:00')
        ->and($weeks['2026-03-09']['week']->end->format('Y-m-d H:i:s'))->toBe('2026-03-16 04:00:00');
});

it('turns windows into one parameterised database case', function (): void {
    $days = LearnerCalendar::days(
        '2026-11-29 15:30:00',
        '2026-11-30 15:30:00',
        'Asia/Tokyo',
    );

    $case = LearnerCalendar::case('q.completed_at', $days);

    expect($case['sql'])->toBe(
        'CASE WHEN q.completed_at >= ? AND q.completed_at < ? THEN ?'
        .' WHEN q.completed_at >= ? AND q.completed_at < ? THEN ? ELSE NULL END',
    )->and($case['bindings'])->toBe([
        '2026-11-29 15:00:00',
        '2026-11-30 15:00:00',
        '2026-11-30',
        '2026-11-30 15:00:00',
        '2026-12-01 15:00:00',
        '2026-12-01',
    ]);
});
