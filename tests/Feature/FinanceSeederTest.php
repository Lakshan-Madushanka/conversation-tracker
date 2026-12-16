<?php

declare(strict_types=1);

use App\Models\DailyFinancial;
use App\Models\DailySubscriptionSnapshot;
use App\Models\FinancialTransaction;
use Carbon\CarbonImmutable;
use Database\Seeders\FinanceSeeder;

it('seeds finance demo data across months, years and today', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));
    app()['env'] = 'local';

    $this->seed(FinanceSeeder::class);

    expect(DailyFinancial::query()->whereDate('date', '2024-01-01')->exists())->toBeTrue()
        ->and(DailyFinancial::query()->whereDate('date', '2026-12-16')->exists())->toBeTrue()
        ->and(DailyFinancial::query()->whereColumn('ai_cost_cents', '>', 'income_cents')->exists())->toBeTrue()
        ->and(DailySubscriptionSnapshot::query()->whereDate('date', '2023-12-31')->exists())->toBeTrue()
        ->and(DailySubscriptionSnapshot::query()->whereDate('date', '2026-12-16')->exists())->toBeTrue()
        ->and(FinancialTransaction::query()->where('stripe_ref', 'seed-sub-2024-01')->exists())->toBeTrue()
        ->and(FinancialTransaction::query()->where('stripe_ref', 'seed-refund-2026-12')->exists())->toBeTrue()
        ->and(FinancialTransaction::query()->where('stripe_ref', 'seed-refund-2026-11')->exists())->toBeFalse();
});

it('seeds the finance demo rows only once', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));
    app()['env'] = 'local';

    $this->seed(FinanceSeeder::class);

    $daily = DailyFinancial::query()->count();
    $snapshots = DailySubscriptionSnapshot::query()->count();
    $transactions = FinancialTransaction::query()->count();

    $this->seed(FinanceSeeder::class);

    expect(DailyFinancial::query()->count())->toBe($daily)
        ->and(DailySubscriptionSnapshot::query()->count())->toBe($snapshots)
        ->and(FinancialTransaction::query()->count())->toBe($transactions);
});

it('leaves the database alone outside a local install', function (): void {
    app()['env'] = 'production';

    $this->artisan('db:seed', [
        '--class' => FinanceSeeder::class,
        '--force' => true,
    ])->assertExitCode(0);

    expect(DailyFinancial::query()->count())->toBe(0)
        ->and(DailySubscriptionSnapshot::query()->count())->toBe(0)
        ->and(FinancialTransaction::query()->count())->toBe(0);
});
