<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\DailyFinancial;
use App\Models\DailySubscriptionSnapshot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

it('defaults each granularity to its current calendar period', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.finance.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/Finance')
            ->where('period', 'day')
            ->where('trend_label', 'Day')
            ->where('selection.month', '2026-12')
            ->where('range.from', '2026-12-01')
            ->where('range.to', '2026-12-31')
            ->where('range.label', '1–31 Dec 2026')
            ->has('series', 16)
            ->where('series.0.key', '2026-12-01')
            ->where('series.15.key', '2026-12-16'));

    $this->actingAs($admin)
        ->get(route('admin.finance.index', ['period' => 'week']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('period', 'week')
            ->where('trend_label', 'Week starting')
            ->where('selection.from_month', '2026-12')
            ->where('selection.to_month', '2026-12')
            ->where('range.from', '2026-12-01')
            ->where('range.to', '2026-12-31')
            ->has('series', 3)
            ->where('series.0.key', '2026-12-01')
            ->where('series.1.key', '2026-12-07')
            ->where('series.2.key', '2026-12-14'));

    $this->actingAs($admin)
        ->get(route('admin.finance.index', ['period' => 'month']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('period', 'month')
            ->where('trend_label', 'Month')
            ->where('selection.from_year', '2026')
            ->where('selection.to_year', '2026')
            ->where('range.from', '2026-01-01')
            ->where('range.to', '2026-12-31')
            ->where('range.label', '2026')
            ->has('series', 12)
            ->where('series.0.key', '2026-01-01')
            ->where('series.11.key', '2026-12-01'));
});

it('reports totals and buckets for the chosen month, month range and year range', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));
    $admin = User::factory()->admin()->create();

    foreach ([
        ['2025-06-01', 50],
        ['2026-03-15', 100],
        ['2026-04-10', 200],
        ['2026-11-05', 300],
        ['2026-11-25', 400],
        ['2026-12-02', 500],
    ] as [$date, $income]) {
        DailyFinancial::factory()->create(['date' => $date, 'income_cents' => $income]);
    }

    $this->actingAs($admin)
        ->get(route('admin.finance.index', ['period' => 'day', 'month' => '2026-11']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('selection.month', '2026-11')
            ->where('range.from', '2026-11-01')
            ->where('range.to', '2026-11-30')
            ->where('range.label', '1–30 Nov 2026')
            ->where('totals.income_cents', 700)
            ->where('series.4.key', '2026-11-05')
            ->where('series.4.income_cents', 300)
            ->where('series.24.income_cents', 400));

    $this->actingAs($admin)
        ->get(route('admin.finance.index', [
            'period' => 'week',
            'from_month' => '2026-03',
            'to_month' => '2026-04',
        ]))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('selection.from_month', '2026-03')
            ->where('selection.to_month', '2026-04')
            ->where('range.from', '2026-03-01')
            ->where('range.to', '2026-04-30')
            ->where('range.label', '1 Mar 2026 – 30 Apr 2026')
            ->where('totals.income_cents', 300));

    $this->actingAs($admin)
        ->get(route('admin.finance.index', [
            'period' => 'month',
            'from_year' => '2025',
            'to_year' => '2026',
        ]))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('selection.from_year', '2025')
            ->where('selection.to_year', '2026')
            ->where('range.from', '2025-01-01')
            ->where('range.to', '2026-12-31')
            ->where('range.label', '2025 – 2026')
            ->has('series', 24)
            ->where('totals.income_cents', 1550));
});

it('normalises future, reversed, oversized and malformed ranges', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.finance.index', ['period' => 'day', 'month' => '2027-05']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('selection.month', '2026-12')
            ->where('range.to', '2026-12-31'));

    $this->actingAs($admin)
        ->get(route('admin.finance.index', [
            'period' => 'week',
            'from_month' => '2026-12',
            'to_month' => '2026-09',
        ]))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('selection.from_month', '2026-09')
            ->where('selection.to_month', '2026-12')
            ->where('range.from', '2026-09-01')
            ->where('range.to', '2026-12-31'));

    $this->actingAs($admin)
        ->get(route('admin.finance.index', [
            'period' => 'week',
            'from_month' => '2024-01',
            'to_month' => '2026-12',
        ]))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('selection.from_month', '2025-01')
            ->where('selection.to_month', '2026-12'));

    $this->actingAs($admin)
        ->get(route('admin.finance.index', [
            'period' => 'month',
            'from_year' => '2000',
            'to_year' => '2030',
        ]))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('selection.from_year', '2017')
            ->where('selection.to_year', '2026')
            ->where('range.to', '2026-12-31'));

    $this->actingAs($admin)
        ->get(route('admin.finance.index', ['period' => 'year', 'month' => 'nonsense']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('period', 'day')
            ->where('selection.month', '2026-12'));
});

it('reports subscription metrics as of a past range end with trial flow inside it', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));
    $admin = User::factory()->admin()->create();

    DailySubscriptionSnapshot::factory()->create([
        'date' => '2026-10-31',
        'mrr_cents' => 1000,
        'active_subscribers' => 2,
        'on_trial' => 1,
        'trials_started' => 5,
        'trials_converted' => 2,
    ]);
    DailySubscriptionSnapshot::factory()->create([
        'date' => '2026-11-30',
        'mrr_cents' => 1500,
        'active_subscribers' => 3,
        'on_trial' => 2,
        'trials_started' => 8,
        'trials_converted' => 4,
    ]);
    DailySubscriptionSnapshot::factory()->create([
        'date' => '2026-12-05',
        'mrr_cents' => 9999,
        'active_subscribers' => 99,
        'on_trial' => 99,
        'trials_started' => 99,
        'trials_converted' => 99,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.finance.index', ['period' => 'day', 'month' => '2026-11']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('subscriptions.as_of', '2026-11-30')
            ->where('subscriptions.mrr_cents', 1500)
            ->where('subscriptions.active_subscribers', 3)
            ->where('subscriptions.on_trial', 2)
            ->where('subscriptions.trials_started', 3)
            ->where('subscriptions.trials_converted', 2)
            ->where('subscriptions.conversion_rate', round(2 / 3, 4))
            ->where('subscriptions.history_starts_at', '2026-10-31'));
});

it('uses live subscription figures when the range includes today', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));
    $admin = User::factory()->admin()->create();

    DailySubscriptionSnapshot::factory()->create([
        'date' => '2026-11-30',
        'trials_started' => 0,
        'trials_converted' => 0,
    ]);

    $subscriber = User::factory()->create([
        'stripe_id' => 'cus_live',
        'created_at' => now()->subMonths(2),
        'trial_used_at' => now()->subDays(10),
    ]);
    $subscriber->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_live',
        'stripe_status' => 'active',
        'stripe_price' => 'price_plus',
        'created_at' => now()->subDay(),
        'updated_at' => now()->subDay(),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.finance.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('range.to', '2026-12-31')
            ->where('subscriptions.as_of', '2026-12-16')
            ->where('subscriptions.mrr_cents', 1200)
            ->where('subscriptions.active_subscribers', 1)
            ->where('subscriptions.on_trial', 1)
            ->where('subscriptions.trials_started', 2)
            ->where('subscriptions.trials_converted', 1)
            ->where('subscriptions.conversion_rate', 0.5)
            ->where('subscriptions.history_starts_at', '2026-11-30'));
});

it('reads zero subscription figures for a range before the first snapshot', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));
    $admin = User::factory()->admin()->create();

    DailySubscriptionSnapshot::factory()->create([
        'date' => '2026-12-10',
        'mrr_cents' => 800,
        'active_subscribers' => 1,
        'on_trial' => 1,
        'trials_started' => 3,
        'trials_converted' => 1,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.finance.index', ['period' => 'day', 'month' => '2026-11']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('subscriptions.as_of', '2026-11-30')
            ->where('subscriptions.mrr_cents', 0)
            ->where('subscriptions.active_subscribers', 0)
            ->where('subscriptions.on_trial', 0)
            ->where('subscriptions.trials_started', 0)
            ->where('subscriptions.trials_converted', 0)
            ->where('subscriptions.conversion_rate', 0)
            ->where('subscriptions.history_starts_at', '2026-12-10'));
});

it('exports exactly the selected multi-year range', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));
    $admin = User::factory()->admin()->create();

    DailyFinancial::factory()->create(['date' => '2024-02-15', 'income_cents' => 111]);
    DailyFinancial::factory()->create(['date' => '2026-12-10', 'income_cents' => 222]);

    $response = $this->actingAs($admin)
        ->get(route('admin.finance.exports.daily', [
            'from' => '2024-01-01',
            'to' => '2026-12-31',
        ]));

    $response->assertOk()->assertDownload('daily-financials-2024-01-01-to-2026-12-31.csv');

    expect($response->streamedContent())
        ->toContain('2024-02-15')
        ->toContain('2026-12-10');

    $audit = AuditLog::query()->where('event', 'finance.export.downloaded')->sole();

    expect($audit->properties['from'])->toBe('2024-01-01')
        ->and($audit->properties['to'])->toBe('2026-12-31');
});

it('clamps an export range to the most recent ten years', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));
    $admin = User::factory()->admin()->create();

    DailyFinancial::factory()->create(['date' => '2016-12-30', 'income_cents' => 111]);
    DailyFinancial::factory()->create(['date' => '2016-12-31', 'income_cents' => 222]);

    $response = $this->actingAs($admin)
        ->get(route('admin.finance.exports.daily', [
            'from' => '2010-01-01',
            'to' => '2026-12-31',
        ]));

    $response->assertOk()->assertDownload('daily-financials-2016-12-31-to-2026-12-31.csv');

    expect($response->streamedContent())
        ->not->toContain('2016-12-30')
        ->toContain('2016-12-31');

    $audit = AuditLog::query()->where('event', 'finance.export.downloaded')->sole();

    expect($audit->properties['from'])->toBe('2016-12-31')
        ->and($audit->properties['to'])->toBe('2026-12-31');
});
