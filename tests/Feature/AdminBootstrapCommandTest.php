<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// The first administrator has to be made outside the app.
//
// `accounts:make-admin` is the only door to the role: it names an account that
// already exists, changes nothing about an unknown email, and can be run twice.
// A learner stays a learner everywhere else, including through the account's own
// writes, so no screen or import can raise itself.

it('promotes an account that already exists and says what it changed', function (): void {
    $account = User::factory()->create(['email' => 'future-admin@example.test']);

    // Accounts are stored lower-cased, so the address a mail client capitalised
    // still names the same person.
    $this->artisan('accounts:make-admin', ['email' => 'Future-Admin@Example.TEST'])
        ->assertSuccessful()
        ->expectsOutputToContain('is now an administrator');

    expect($account->refresh()->role)->toBe(UserRole::Admin);
});

it('opens the whole-database backup for the account it just promoted', function (): void {
    $account = User::factory()->create();

    $this->actingAs($account)
        ->get(route('settings.backup'))
        ->assertForbidden();

    $this->artisan('accounts:make-admin', ['email' => $account->email])->assertSuccessful();

    $this->actingAs($account->refresh())
        ->get(route('settings.backup'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->component('settings/Backup'));
});

it('refuses to invent an account that never registered', function (): void {
    $before = User::query()->count();

    $this->artisan('accounts:make-admin', ['email' => 'nobody-here@example.test'])
        ->assertFailed()
        ->expectsOutputToContain('Nothing was changed');

    expect(User::query()->count())->toBe($before)
        ->and(User::query()->where('role', UserRole::Admin->value)->count())->toBe(0);
});

it('says an administrator already has the role instead of writing it again', function (): void {
    $account = User::factory()->admin()->create();
    $storedAt = $account->updated_at;

    $this->artisan('accounts:make-admin', ['email' => $account->email])
        ->assertSuccessful()
        ->expectsOutputToContain('already an administrator');

    expect($account->refresh()->updated_at->toIso8601String())
        ->toBe($storedAt->toIso8601String());
});

it('leaves a role untouched when an account writes its own fields', function (): void {
    $account = User::factory()->create();

    $account->fill(['role' => UserRole::Admin->value, 'name' => 'Renamed'])->save();

    expect($account->refresh()->name)->toBe('Renamed')
        ->and($account->role)->toBe(UserRole::Learner);
});
