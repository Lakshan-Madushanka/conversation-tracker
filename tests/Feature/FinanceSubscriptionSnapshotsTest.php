<?php

declare(strict_types=1);

use App\Actions\Finance\SnapshotSubscriptionMetrics;
use App\Models\DailySubscriptionSnapshot;
use App\Models\User;
use Carbon\CarbonImmutable;

function snapshotSubscription(
    User $user,
    string $price,
    string $status,
    CarbonImmutable $createdAt,
    ?CarbonImmutable $endsAt = null,
): void {
    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.uniqid(),
        'stripe_status' => $status,
        'stripe_price' => $price,
        'ends_at' => $endsAt,
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);
}

it('stores a snapshot through its factory', function (): void {
    $snapshot = DailySubscriptionSnapshot::factory()->create([
        'date' => '2026-12-10',
        'mrr_cents' => 1700,
        'trials_started' => 3,
    ])->fresh();

    expect($snapshot->date->toDateString())->toBe('2026-12-10')
        ->and($snapshot->mrr_cents)->toBe(1700)
        ->and($snapshot->trials_started)->toBe(3);
});

it('records the day\'s subscription figures', function (): void {
    $date = CarbonImmutable::now()->subDays(5)->startOfDay();
    $before = $date->subMonth();

    $active = User::factory()->create(['created_at' => $before]);
    snapshotSubscription($active, 'price_plus', 'active', $date->subDays(5));

    $trialing = User::factory()->create([
        'created_at' => $before,
        'trial_ends_at' => $date->addDays(5),
    ]);
    snapshotSubscription($trialing, 'price_starter', 'trialing', $date->subDays(2));

    User::factory()->create([
        'created_at' => $before,
        'trial_ends_at' => $date->addDays(3),
    ]);

    User::factory()->create([
        'created_at' => $before,
        'trial_used_at' => $date->subDays(20),
        'trial_ends_at' => $date->subDay(),
    ]);

    $converted = User::factory()->create([
        'created_at' => $before,
        'trial_used_at' => $date->subDays(10),
    ]);
    snapshotSubscription($converted, 'price_pro', 'active', $date->subDays(1));

    $ended = User::factory()->create(['created_at' => $before]);
    snapshotSubscription($ended, 'price_pro', 'active', $date->subMonths(2), $date->subDay());

    $snapshot = app(SnapshotSubscriptionMetrics::class)->handle($date);

    expect($snapshot->mrr_cents)->toBe(1200 + 500 + 2500)
        ->and($snapshot->active_subscribers)->toBe(3)
        ->and($snapshot->on_trial)->toBe(2)
        ->and($snapshot->trials_started)->toBe(4)
        ->and($snapshot->trials_converted)->toBe(2);
});

it('replaces the snapshot when the same date is recorded again', function (): void {
    $date = CarbonImmutable::now()->subDays(5)->startOfDay();
    $action = app(SnapshotSubscriptionMetrics::class);

    $first = $action->handle($date);

    $late = User::factory()->create(['created_at' => $date->subDay()]);
    snapshotSubscription($late, 'price_starter', 'active', $date->subDay());

    $second = $action->handle($date);

    expect(DailySubscriptionSnapshot::query()->count())->toBe(1)
        ->and($second->is($first))->toBeTrue()
        ->and($second->mrr_cents)->toBe(500)
        ->and($second->active_subscribers)->toBe(1);
});

it('records a snapshot when the nightly aggregation runs', function (): void {
    $date = CarbonImmutable::now()->subDays(2)->startOfDay();

    $this->artisan('finance:aggregate', ['--date' => $date->toDateString()])
        ->assertSuccessful();

    expect(DailySubscriptionSnapshot::query()->sole()->date->toDateString())
        ->toBe($date->toDateString());

    $user = User::factory()->create(['created_at' => $date->subDay()]);
    snapshotSubscription($user, 'price_plus', 'active', $date->subDay());

    $this->artisan('finance:aggregate', ['--date' => $date->toDateString()])
        ->assertSuccessful();

    $snapshot = DailySubscriptionSnapshot::query()->sole();

    expect($snapshot->mrr_cents)->toBe(1200)
        ->and($snapshot->active_subscribers)->toBe(1);
});
