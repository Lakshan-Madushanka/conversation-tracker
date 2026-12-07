<?php

declare(strict_types=1);

use App\Support\AccountDeletionRules;
use Carbon\CarbonImmutable;

it('keeps a seven-day window and the DELETE confirmation word', function (): void {
    expect(AccountDeletionRules::GRACE_DAYS)->toBe(7)
        ->and(AccountDeletionRules::CONFIRMATION_WORD)->toBe('DELETE');
});

it('schedules the purge seven days after the request', function (): void {
    $requested = CarbonImmutable::parse('2026-12-07 10:00:00');

    expect(AccountDeletionRules::purgeAt($requested)->format('Y-m-d H:i:s'))
        ->toBe('2026-12-14 10:00:00');
});

it('stays restorable until the window closes', function (): void {
    $requested = CarbonImmutable::parse('2026-12-07 10:00:00');

    expect(AccountDeletionRules::isRestorable(
        $requested,
        CarbonImmutable::parse('2026-12-14 09:59:59'),
    ))->toBeTrue()
        ->and(AccountDeletionRules::isRestorable(
            $requested,
            CarbonImmutable::parse('2026-12-14 10:00:00'),
        ))->toBeFalse()
        ->and(AccountDeletionRules::isRestorable(
            $requested,
            CarbonImmutable::parse('2026-12-20 10:00:00'),
        ))->toBeFalse();
});
