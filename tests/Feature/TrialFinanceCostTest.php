<?php

declare(strict_types=1);

use App\Enums\AiFeature;
use App\Models\DailyFinancial;
use App\Models\Usage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

it('exposes the sub-cent provider cost of a small trial usage', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00:00'));
    $admin = User::factory()->admin()->create();
    $learner = User::factory()->create();

    Usage::factory()->create([
        'user_id' => $learner->id,
        'subscription_id' => null,
        'credits_used' => '0.020000',
        'ai_charge' => '0.00012500',
    ]);

    $this->actingAs($admin)->get(route('admin.finance.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('totals.trial_credits_used', '0.020000')
            ->where('totals.trial_ai_cost_dollars', '0.00012500')
            ->where('totals.outcome_dollars', '0.00012500')
            ->where('series.21.trial_ai_cost_dollars', '0.00012500')
            ->where('series.21.outcome_dollars', '0.00012500'));
});

it('shows retained historical usage at recorded precision', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-23 12:00:00'));
    $admin = User::factory()->admin()->create();
    $learner = User::factory()->create();
    Usage::factory()->create([
        'user_id' => $learner->id,
        'subscription_id' => null,
        'ai_charge' => '0.00012500',
        'created_at' => '2026-12-22 12:00:00',
    ]);
    DailyFinancial::factory()->create([
        'date' => '2026-12-22',
        'ai_cost_cents' => 0,
        'trial_ai_cost_cents' => 0,
        'income_cents' => 0,
        'stripe_fee_cents' => 0,
        'refund_cents' => 0,
    ]);

    $this->actingAs($admin)->get(route('admin.finance.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('totals.trial_ai_cost_dollars', '0.00012500')
            ->where('series.21.outcome_dollars', '0.00012500'));
});

it('includes the trial provider cost in the same day’s outcome', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00:00'));
    $admin = User::factory()->admin()->create();
    $learner = User::factory()->create();

    Usage::factory()->create([
        'user_id' => $learner->id,
        'subscription_id' => null,
        'credits_used' => '10.000000',
        'ai_charge' => '2.00000000',
    ]);

    $this->actingAs($admin)->get(route('admin.finance.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('totals.trial_ai_cost_cents', 200)
            ->where('totals.outcome_cents', 200)
            ->where('series.21.key', '2026-12-22')
            ->where('series.21.trial_ai_cost_cents', 200)
            ->where('series.21.outcome_cents', 200)
            ->where('series.21.net_cents', -200));
});

it('shows accumulated trial provider costs before the nightly statement', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));
    $admin = User::factory()->admin()->create();
    $learner = User::factory()->create();

    Usage::factory()->count(3)->create([
        'user_id' => $learner->id,
        'subscription_id' => null,
        'ai_model_id' => null,
        'feature' => AiFeature::TopicSuggestion,
        'ai_charge' => '0.00400000',
        'platform_charge' => '0.00200000',
    ]);

    $this->actingAs($admin)->get(route('admin.finance.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('totals.ai_cost_cents', 1)
            ->where('totals.trial_ai_cost_cents', 1)
            ->where('totals.outcome_cents', 1)
            ->where('totals.net_cents', -1));

    expect(DailyFinancial::query()->count())->toBe(0);

    $this->artisan('finance:aggregate', ['--date' => '2026-06-15'])->assertSuccessful();

    $this->get(route('admin.finance.index'))->assertInertia(fn (Assert $page): Assert => $page
        ->where('totals.ai_cost_cents', 1)
        ->where('totals.trial_ai_cost_cents', 1)
        ->where('totals.outcome_cents', 1));
});

it('reconciles mixed usage across finance reports and the daily export', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));
    $admin = User::factory()->admin()->create();
    $learner = User::factory()->create();
    $subscription = $learner->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_cost_test',
        'stripe_status' => 'active',
        'stripe_price' => 'price_unknown',
    ]);

    Usage::factory()->count(3)->create([
        'user_id' => $learner->id,
        'subscription_id' => null,
        'ai_model_id' => null,
        'feature' => AiFeature::TopicSuggestion,
        'ai_charge' => '0.00400000',
    ]);
    Usage::factory()->create([
        'user_id' => $learner->id,
        'subscription_id' => $subscription->id,
        'ai_model_id' => null,
        'feature' => AiFeature::TopicSuggestion,
        'ai_charge' => '0.00400000',
    ]);

    $this->actingAs($admin);
    foreach (['admin.finance.margin', 'admin.finance.risk', 'admin.finance.creditHealth'] as $route) {
        $this->get(route($route))->assertInertia(fn (Assert $page): Assert => $page
            ->where('trial_ai_cost_cents', 1));
    }

    $this->get(route('admin.finance.index'))->assertInertia(fn (Assert $page): Assert => $page
        ->where('totals.ai_cost_cents', 2)
        ->where('totals.trial_ai_cost_cents', 1)
        ->where('series.14.trial_ai_cost_cents', 1));

    $csv = $this->get(route('admin.finance.exports.daily', [
        'from' => '2026-06-15', 'to' => '2026-06-15',
    ]))->assertOk()->streamedContent();
    $lines = array_map(str_getcsv(...), array_filter(explode("\n", trim($csv))));
    $rows = array_map(fn (array $row): array => array_combine($lines[0], $row), array_slice($lines, 1));

    expect(array_sum(array_column($rows, 'ai_cost_cents')))->toBe(2)
        ->and(array_sum(array_column($rows, 'trial_ai_cost_cents')))->toBe(1);
});

it('previews and repairs closed costs without changing other financial figures', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-16 12:00:00'));
    $learner = User::factory()->create();
    Usage::factory()->count(3)->create([
        'user_id' => $learner->id,
        'subscription_id' => null,
        'ai_model_id' => null,
        'feature' => AiFeature::TopicSuggestion,
        'ai_charge' => '0.00400000',
        'created_at' => '2026-06-15 10:00:00',
    ]);
    $row = DailyFinancial::factory()->create([
        'date' => '2026-06-15',
        'plan' => null,
        'feature' => AiFeature::TopicSuggestion->value,
        'ai_model_id' => null,
        'income_cents' => 100,
        'stripe_fee_cents' => 5,
        'ai_cost_cents' => 0,
        'trial_ai_cost_cents' => 0,
    ]);

    $range = ['--from' => '2026-06-15', '--to' => '2026-06-15'];
    $this->artisan('finance:backfill-costs', $range)->assertSuccessful();
    expect($row->fresh()->ai_cost_cents)->toBe(0);

    $this->artisan('finance:backfill-costs', $range + ['--apply' => true])->assertSuccessful();
    $this->artisan('finance:backfill-costs', $range + ['--apply' => true])->assertSuccessful();

    expect($row->fresh()->ai_cost_cents)->toBe(1)
        ->and($row->fresh()->trial_ai_cost_cents)->toBe(1)
        ->and($row->fresh()->income_cents)->toBe(100)
        ->and($row->fresh()->stripe_fee_cents)->toBe(5);
});

it('skips a closed day with missing usage during backfill', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-16 12:00:00'));
    $row = DailyFinancial::factory()->create([
        'date' => '2026-06-15', 'feature' => AiFeature::TopicSuggestion->value, 'ai_cost_cents' => 50,
    ]);

    $this->artisan('finance:backfill-costs', [
        '--from' => '2026-06-15', '--to' => '2026-06-15', '--apply' => true,
    ])->assertFailed();

    expect($row->fresh()->ai_cost_cents)->toBe(50);
});
