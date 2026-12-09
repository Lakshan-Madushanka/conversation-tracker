<?php

declare(strict_types=1);

use App\Enums\AccountStatusFilter;
use App\Enums\UserRole;
use App\Support\AdminAccountFilters;

it('normalises the admin list search', function (): void {
    $filters = AdminAccountFilters::fromArray(['q' => '  Ada   Lovelace  ']);

    expect($filters->search())->toBe('Ada Lovelace')
        ->and($filters->hasSearch())->toBeTrue();
});

it('keeps a one-character search and caps a long one', function (): void {
    expect(AdminAccountFilters::fromArray(['q' => 'a'])->search())->toBe('a')
        ->and(AdminAccountFilters::fromArray(['q' => str_repeat('a', 200)])->search())
        ->toHaveLength(100);
});

it('reads a known role and ignores one it does not offer', function (): void {
    expect(AdminAccountFilters::fromArray(['role' => 'admin'])->role())->toBe(UserRole::Admin)
        ->and(AdminAccountFilters::fromArray(['role' => 'moderator'])->role())->toBeNull()
        ->and(AdminAccountFilters::fromArray([])->role())->toBeNull();
});

it('falls back to all statuses for an unknown value', function (): void {
    expect(AdminAccountFilters::fromArray(['status' => 'banned'])->status())
        ->toBe(AccountStatusFilter::All);
});

it('round-trips the understood filters to the page props', function (): void {
    $filters = AdminAccountFilters::fromArray([
        'q' => 'ada',
        'role' => 'admin',
        'status' => 'suspended',
    ]);

    expect($filters->toArray())->toBe([
        'q' => 'ada',
        'role' => 'admin',
        'status' => 'suspended',
    ])->and($filters->isNarrowed())->toBeTrue();
});
