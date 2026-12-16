<?php

declare(strict_types=1);

use App\Enums\AiFeature;
use App\Enums\CreditGrantType;
use App\Enums\FinancialDirection;
use App\Enums\FinancialTransactionType;
use App\Models\AiModel;
use App\Models\AuditLog;
use App\Models\CreditGrant;
use App\Models\DailyFinancial;
use App\Models\FinancialTransaction;
use App\Models\Usage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The admin finance screens: who may open them, what the nightly statement
 * shows, the manual credit adjustment, and the CSV downloads.
 *
 * Every screen is a policy check as well as a menu entry, so a learner typing
 * the address is refused rather than shown a hiding place.
 */
it('refuses a learner every finance report and download', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.finance.index'))->assertForbidden();
    $this->get(route('admin.finance.margin'))->assertForbidden();
    $this->get(route('admin.finance.creditHealth'))->assertForbidden();
    $this->get(route('admin.finance.risk'))->assertForbidden();
    $this->get(route('admin.finance.exports.transactions'))->assertForbidden();
    $this->get(route('admin.finance.exports.daily'))->assertForbidden();
});

it('refuses a suspended admin the finance dashboard', function (): void {
    $this->actingAs(User::factory()->admin()->suspended()->create());

    $this->get(route('admin.finance.index'))->assertForbidden();
});

it('shows the nightly statement and records the report view', function (): void {
    $admin = User::factory()->admin()->create();

    DailyFinancial::factory()->create([
        'date' => now()->toDateString(),
        'income_cents' => 1200,
        'ai_cost_cents' => 300,
        'platform_charge_cents' => 600,
        'stripe_fee_cents' => 35,
        'refund_cents' => 0,
        'trial_ai_cost_cents' => 100,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.finance.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/Finance')
            ->where('period', 'day')
            ->where('trend_label', 'Day')
            ->where('selection', ['month' => now()->format('Y-m')])
            ->where('range.from', now()->startOfMonth()->toDateString())
            ->where('range.to', now()->endOfMonth()->toDateString())
            ->where('range.label', now()->startOfMonth()->format('j').'–'.now()->endOfMonth()->format('j M Y'))
            ->where('totals.income_cents', 1200)
            ->where('totals.ai_cost_cents', 300)
            ->where('totals.stripe_fee_cents', 35)
            ->where('totals.outcome_cents', 335)
            ->where('totals.net_cents', 865)
            ->where('totals.trial_ai_cost_cents', 100)
            ->has('series', now()->day)
            ->has('subscriptions')
            ->where('subscriptions.as_of', now()->toDateString())
            ->where('subscriptions.history_starts_at', null)
        );

    $audit = AuditLog::query()
        ->where('event', 'finance.report.viewed')
        ->sole();

    expect($audit->causer_id)->toBe($admin->id)
        ->and($audit->properties['report'])->toBe('dashboard')
        ->and($audit->properties['period'])->toBe('day')
        ->and($audit->properties['from'])->toBe(now()->startOfMonth()->toDateString())
        ->and($audit->properties['to'])->toBe(now()->endOfMonth()->toDateString());
});

it('breaks the margin down by plan, feature, model and provider', function (): void {
    $admin = User::factory()->admin()->create();
    $model = AiModel::factory()->create([
        'provider' => 'openai',
        'model' => 'gpt-5-mini',
        'display_name' => 'GPT-5 mini',
    ]);

    DailyFinancial::factory()->create([
        'date' => now()->toDateString(),
        'plan' => 'plus',
        'feature' => AiFeature::RolePlayQuestion->value,
        'ai_model_id' => $model->id,
        'income_cents' => 1200,
        'ai_cost_cents' => 300,
        'platform_charge_cents' => 180,
        'credits_used' => '12.500000',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.finance.margin', ['days' => 7]))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/FinanceMargin')
            ->where('by_plan.0.plan', 'plus')
            ->where('by_plan.0.income_cents', 1200)
            ->where('by_plan.0.ai_cost_cents', 300)
            ->where('by_plan.0.net_cents', 900)
            ->where('by_feature.0.feature', 'role_play_question')
            ->where('by_feature.0.label', 'Role-play question')
            ->where('by_feature.0.credits_used', '12.500000')
            ->where('by_model.0.model', 'gpt-5-mini')
            ->where('by_model.0.provider', 'openai')
            ->where('by_provider.0.provider', 'openai')
        );

    expect(AuditLog::query()->where('event', 'finance.report.viewed')->sole()->properties['report'])
        ->toBe('margin');
});

it('shows credit health with the live balance and top-up revenue', function (): void {
    $admin = User::factory()->admin()->create();
    $learner = User::factory()->create();

    DailyFinancial::factory()->create([
        'date' => now()->toDateString(),
        'credits_granted' => '100.000000',
        'credits_used' => '40.000000',
        'credits_expired' => '10.000000',
    ]);

    CreditGrant::factory()->for($learner)->create(['credits_remaining' => '25.000000']);

    FinancialTransaction::factory()->create([
        'user_id' => $learner->id,
        'type' => FinancialTransactionType::Topup,
        'direction' => FinancialDirection::Income,
        'amount_cents' => 500,
        'occurred_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.finance.creditHealth', ['days' => 30]))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/CreditHealth')
            ->where('summary.granted', '100.000000')
            ->where('summary.used', '40.000000')
            ->where('summary.expired', '10.000000')
            ->where('summary.outstanding', '25.000000')
            ->where('summary.topup_revenue_cents', 500)
            ->where('summary.topups_sold', 1)
            ->where('summary.breakage_rate', 0.1)
        );

    expect(AuditLog::query()->where('event', 'finance.report.viewed')->sole()->properties['report'])
        ->toBe('credit_health');
});

it('lists a learner whose AI use costs more than they paid', function (): void {
    $admin = User::factory()->admin()->create();
    $learner = User::factory()->create([
        'name' => 'Heavy User',
        'email' => 'heavy@example.com',
    ]);

    FinancialTransaction::factory()->create([
        'user_id' => $learner->id,
        'direction' => FinancialDirection::Income,
        'amount_cents' => 100,
        'occurred_at' => now(),
    ]);

    Usage::factory()->create([
        'user_id' => $learner->id,
        'ai_charge' => '5.00000000',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.finance.risk', ['days' => 30]))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/FinanceRisk')
            ->has('negative_margin', 1)
            ->where('negative_margin.0.email', 'heavy@example.com')
            ->where('negative_margin.0.revenue_cents', 100)
            ->where('negative_margin.0.ai_cost_cents', 500)
            ->where('negative_margin.0.margin_cents', -400)
            ->has('usage_spikes')
        );

    expect(AuditLog::query()->where('event', 'finance.report.viewed')->sole()->properties['report'])
        ->toBe('risk');
});

it('adjusts a learner balance only when a reason is given', function (): void {
    $admin = User::factory()->admin()->create();
    $learner = User::factory()->create(['email' => 'learner@example.com']);

    $this->actingAs($admin)
        ->post(route('admin.finance.creditHealth.adjust'), [
            'email' => 'learner@example.com',
            'credits' => '25',
            'reason' => 'Goodwill for a failed call',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $grant = CreditGrant::query()->where('user_id', $learner->id)->sole();

    expect($grant->type)->toBe(CreditGrantType::Adjustment)
        ->and($grant->credits)->toBe('25.00000000')
        ->and($grant->credits_remaining)->toBe('25.00000000');

    $audit = AuditLog::query()->where('event', 'billing.credit.adjusted')->sole();

    expect($audit->causer_id)->toBe($admin->id)
        ->and($audit->subject_id)->toBe($grant->id)
        ->and($audit->properties['reason'])->toBe('Goodwill for a failed call');
});

it('refuses an adjustment with no reason or a zero amount', function (): void {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['email' => 'learner@example.com']);

    $this->actingAs($admin)
        ->post(route('admin.finance.creditHealth.adjust'), [
            'email' => 'learner@example.com',
            'credits' => '25',
        ])
        ->assertSessionHasErrors('reason');

    $this->actingAs($admin)
        ->post(route('admin.finance.creditHealth.adjust'), [
            'email' => 'learner@example.com',
            'credits' => '0',
            'reason' => 'Nothing changes',
        ])
        ->assertSessionHasErrors('credits');

    expect(CreditGrant::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('event', 'billing.credit.adjusted')->count())->toBe(0);
});

it('downloads a formula-safe transaction CSV and audits the export', function (): void {
    $admin = User::factory()->admin()->create();

    FinancialTransaction::factory()->create([
        'stripe_ref' => '=SUM(A1:A2)',
        'occurred_at' => now(),
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.finance.exports.transactions', [
            'from' => CarbonImmutable::now()->subDay()->toDateString(),
            'to' => CarbonImmutable::now()->toDateString(),
        ]));

    $response->assertOk()->assertDownload();

    expect($response->streamedContent())->toContain("'=SUM(A1:A2)");

    $audit = AuditLog::query()->where('event', 'finance.export.downloaded')->sole();

    expect($audit->causer_id)->toBe($admin->id)
        ->and($audit->properties['export'])->toBe('transactions');
});

it('downloads the daily summaries as CSV', function (): void {
    $admin = User::factory()->admin()->create();

    DailyFinancial::factory()->create([
        'date' => now()->toDateString(),
        'income_cents' => 1200,
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.finance.exports.daily'));

    $response->assertOk()->assertDownload();

    expect($response->streamedContent())
        ->toContain('income_cents')
        ->toContain('1200');

    expect(AuditLog::query()->where('event', 'finance.export.downloaded')->sole()->properties['export'])
        ->toBe('daily');
});
