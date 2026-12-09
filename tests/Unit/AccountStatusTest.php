<?php

declare(strict_types=1);

use App\Enums\AccountStatus;
use App\Enums\AccountStatusFilter;

/*
 * The status an account reports is decided by AccountStatus::for(), which needs
 * a booted model; the feature test covers its precedence (pending deletion over
 * suspension over active). These cases pin the words the list shows and the
 * filter a stale address falls back to.
 */

it('names every account status in words', function (): void {
    expect(AccountStatus::Active->label())->toBe('Active')
        ->and(AccountStatus::Suspended->label())->toBe('Suspended')
        ->and(AccountStatus::PendingDeletion->label())->toBe('Pending deletion');
});

it('offers every status as a filter, with all as the quiet default', function (): void {
    expect(AccountStatusFilter::cases())->toHaveCount(4)
        ->and(AccountStatusFilter::All->label())->toBe('All statuses')
        ->and(AccountStatusFilter::Active->label())->toBe('Active')
        ->and(AccountStatusFilter::Suspended->label())->toBe('Suspended')
        ->and(AccountStatusFilter::PendingDeletion->label())->toBe('Pending deletion');
});

it('falls back to all statuses for a filter it does not offer', function (): void {
    expect(AccountStatusFilter::fromQuery('active'))->toBe(AccountStatusFilter::Active)
        ->and(AccountStatusFilter::fromQuery('suspended'))->toBe(AccountStatusFilter::Suspended)
        ->and(AccountStatusFilter::fromQuery('pending_deletion'))->toBe(AccountStatusFilter::PendingDeletion)
        ->and(AccountStatusFilter::fromQuery('banned'))->toBe(AccountStatusFilter::All)
        ->and(AccountStatusFilter::fromQuery(null))->toBe(AccountStatusFilter::All);
});
