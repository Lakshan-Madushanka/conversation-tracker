<?php

declare(strict_types=1);

use App\Enums\CreditGrantType;
use App\Enums\FinancialDirection;
use App\Enums\FinancialTransactionType;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AuditLog;
use App\Models\CreditGrant;
use App\Models\FinancialTransaction;
use App\Models\Usage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * The subscribers directory: who may open it, which accounts it lists, how the
 * income figures are derived from the local ledger, the detail dialog's closed
 * payload, and the CSV export.
 *
 * The directory reads billing and identity only. These tests pin that boundary
 * as much as the maths: a row's key set is exact, and no study field may ride
 * along on the page or the download.
 */
beforeEach(function (): void {
    // The premium learner the shared test bootstrap signs in; it is on a
    // generic trial and therefore a directory row in every test.
    $this->learnerId = (int) Auth::id();
});

/** A plain learner made into a subscriber by a subscription row. */
function directorySubscriber(array $attributes = [], array $subscription = []): User
{
    $user = User::factory()->create($attributes);

    $user->subscriptions()->create(array_merge([
        'type' => 'default',
        'stripe_id' => 'sub_'.fake()->unique()->numerify('##############'),
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro',
    ], $subscription));

    return $user;
}

/** One ledger row for a directory account, named by its type. */
function ledgerRow(User $user, FinancialTransactionType $type, int $cents): FinancialTransaction
{
    return FinancialTransaction::factory()->create([
        'user_id' => $user->id,
        'type' => $type,
        'direction' => $type === FinancialTransactionType::SubscriptionPayment
            || $type === FinancialTransactionType::Topup
            ? FinancialDirection::Income
            : FinancialDirection::Outcome,
        'amount_cents' => $cents,
        'occurred_at' => now(),
    ]);
}

/** Opens the directory as an admin; the X-Inertia headers keep the body JSON. */
function openDirectory(array $query = []): TestResponse
{
    return test()->actingAs(User::factory()->admin()->create())
        ->get(route('admin.subscribers.index', $query), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        ]);
}

it('refuses a learner, a suspended admin and a guest the directory', function (): void {
    $learner = User::factory()->create();
    $subscriber = directorySubscriber();

    $this->actingAs($learner)->get(route('admin.subscribers.index'))->assertForbidden();
    $this->actingAs($learner)->get(route('admin.subscribers.show', $subscriber))->assertForbidden();
    $this->actingAs($learner)->get(route('admin.subscribers.export'))->assertForbidden();

    $this->actingAs(User::factory()->admin()->suspended()->create())
        ->get(route('admin.subscribers.index'))
        ->assertForbidden();

    asGuest();
    $this->get(route('admin.subscribers.index'))->assertRedirect(route('login'));
});

it('sends an unverified admin to the verification screen', function (): void {
    $this->actingAs(User::factory()->admin()->unverified()->create())
        ->get(route('admin.subscribers.index'))
        ->assertRedirect(route('verification.notice'));
});

it('lists current subscribers by default and hides ended and never-subscribed accounts', function (): void {
    $active = directorySubscriber(['name' => 'Ada Active', 'email' => 'ada@example.test']);
    $grace = directorySubscriber(
        ['name' => 'Gil Grace', 'email' => 'gil@example.test'],
        ['stripe_status' => 'canceled', 'ends_at' => now()->addDays(9)],
    );
    $trial = User::factory()->premium()->create(['name' => 'Tia Trial', 'email' => 'tia@example.test']);
    $ended = directorySubscriber(
        ['name' => 'Owen Ended', 'email' => 'owen@example.test'],
        ['stripe_status' => 'canceled', 'ends_at' => now()->subDays(3)],
    );
    $free = User::factory()->create(['name' => 'Freek None', 'email' => 'freek@example.test']);

    $response = openDirectory()->assertOk();

    $rows = $response->json('props.subscribers.data');
    $ids = array_column($rows, 'id');

    expect($response->json('component'))->toBe('admin/Subscribers')
        ->and($ids)->toEqualCanonicalizing([
            $active->id,
            $grace->id,
            $trial->id,
            $this->learnerId,
        ])
        ->and($ids)->not->toContain($ended->id)
        ->and($ids)->not->toContain($free->id)
        ->and(array_column($rows, 'status'))->toContain('grace');
});

it('derives each status from the subscription state and the generic trial', function (): void {
    $pastDue = directorySubscriber(
        ['name' => 'Paula Pastdue', 'email' => 'paula@example.test'],
        ['stripe_status' => 'past_due'],
    );
    $trialing = directorySubscriber(
        ['name' => 'Ted Trialing', 'email' => 'ted@example.test'],
        ['stripe_status' => 'trialing'],
    );
    $ended = directorySubscriber(
        ['name' => 'Ella Ended', 'email' => 'ella@example.test'],
        ['stripe_status' => 'canceled', 'ends_at' => now()->subDay()],
    );

    $rows = openDirectory(['status' => 'all'])->assertOk()->json('props.subscribers.data');
    $byId = collect($rows)->keyBy('id');

    expect($byId[$pastDue->id]['status'])->toBe('past_due')
        ->and($byId[$pastDue->id]['status_label'])->toBe('Past due')
        ->and($byId[$pastDue->id]['payment_issue'])->toBeTrue()
        ->and($byId[$trialing->id]['status'])->toBe('active')
        ->and($byId[$ended->id]['status'])->toBe('ended')
        ->and($byId[$ended->id]['status_label'])->toBe('Ended');
});

it('resolves the plan from the Stripe price and shows the scheduled plan', function (): void {
    $subscriber = directorySubscriber(['name' => 'Pri Plan', 'email' => 'pri@example.test']);
    $subscriber->forceFill(['pending_plan' => 'starter'])->save();

    $rows = openDirectory()->assertOk()->json('props.subscribers.data');
    $row = collect($rows)->firstWhere('id', $subscriber->id);

    expect($row['plan_slug'])->toBe('pro')
        ->and($row['plan_name'])->toBe(billingPlan('pro')->name)
        ->and($row['scheduled_plan'])->toBe('starter')
        ->and($row['scheduled_plan_name'])->toBe(billingPlan('starter')->name);
});

it('computes gross, refunds, fees, net income and outcome from the ledger and usage', function (): void {
    $subscriber = directorySubscriber(['name' => 'Ivy Income', 'email' => 'ivy@example.test']);

    FinancialTransaction::factory()->create([
        'user_id' => $subscriber->id,
        'type' => FinancialTransactionType::SubscriptionPayment,
        'direction' => FinancialDirection::Income,
        'amount_cents' => 1200,
        'occurred_at' => now(),
    ]);
    ledgerRow($subscriber, FinancialTransactionType::Topup, 500);
    ledgerRow($subscriber, FinancialTransactionType::Refund, 300);
    ledgerRow($subscriber, FinancialTransactionType::Dispute, 100);
    ledgerRow($subscriber, FinancialTransactionType::StripeFee, 44);

    Usage::factory()->for($subscriber)->create([
        'ai_charge' => '1.23000000',
        'created_at' => now(),
    ]);
    Usage::factory()->for($subscriber)->create([
        'ai_charge' => '0.02000000',
        'created_at' => now(),
    ]);

    // Another account's usage must not leak into this row.
    Usage::factory()->create([
        'ai_charge' => '99.00000000',
        'created_at' => now(),
    ]);

    // Ledger rows not attached to an account belong to no subscriber.
    FinancialTransaction::factory()->create([
        'user_id' => null,
        'type' => FinancialTransactionType::Topup,
        'direction' => FinancialDirection::Income,
        'amount_cents' => 9999,
        'occurred_at' => now(),
    ]);

    $response = openDirectory(['q' => 'ivy@example.test']);

    $row = $response->json('props.subscribers.data.0');

    expect($row['email'])->toBe('ivy@example.test')
        ->and($row['gross_cents'])->toBe(1700)
        ->and($row['refund_cents'])->toBe(400)
        ->and($row['fee_cents'])->toBe(44)
        ->and($row['net_cents'])->toBe(1300)
        ->and($row['outcome_cents'])->toBe(125)
        ->and($row['last_paid_cents'])->toBe(500)
        ->and($response->json('props.summary.period_income_cents'))->toBe(1700)
        ->and($response->json('props.summary.period_net_cents'))->toBe(1300);
});

it('filters by status, plan, triage flags and search', function (): void {
    $paying = directorySubscriber(['name' => 'Wes Paying', 'email' => 'wes@example.test']);
    ledgerRow($paying, FinancialTransactionType::SubscriptionPayment, 1200);

    $losing = directorySubscriber(
        ['name' => 'Lou Loser', 'email' => 'lou@example.test'],
        ['stripe_status' => 'canceled', 'ends_at' => now()->addDays(4)],
    );
    ledgerRow($losing, FinancialTransactionType::Topup, 100);
    ledgerRow($losing, FinancialTransactionType::Refund, 400);

    $trial = User::factory()->premium()->create(['name' => 'Ann Onlytrial', 'email' => 'ann@example.test']);

    $byQuery = fn (array $query): array => array_column(
        openDirectory($query)->assertOk()->json('props.subscribers.data'),
        'id',
    );

    expect($byQuery(['status' => 'trial']))->toEqualCanonicalizing([
        $trial->id,
        $this->learnerId,
    ])
        ->and($byQuery(['status' => 'past_due']))->toBe([])
        ->and($byQuery(['has_income' => '1']))->toContain($paying->id)
        ->and($byQuery(['has_income' => '1']))->not->toContain($trial->id)
        ->and($byQuery(['net_negative' => '1']))->toContain($losing->id)
        ->and($byQuery(['has_refund' => '1']))->toEqualCanonicalizing([$losing->id])
        ->and($byQuery(['plan' => 'pro']))->toEqualCanonicalizing([$paying->id, $losing->id])
        ->and($byQuery(['plan' => 'none']))->toContain($trial->id)
        ->and($byQuery(['plan' => 'none']))->not->toContain($paying->id)
        ->and($byQuery(['q' => 'WES Paying']))->toEqualCanonicalizing([$paying->id])
        ->and($byQuery(['q' => 'nobody here']))->toBe([]);
});

it('narrows by subscribed window and membership duration', function (): void {
    $old = directorySubscriber(
        ['name' => 'Old Timer', 'email' => 'old@example.test'],
        ['created_at' => CarbonImmutable::now()->subDays(400)],
    );
    $recent = directorySubscriber(
        ['name' => 'New Blood', 'email' => 'new@example.test'],
        ['created_at' => CarbonImmutable::now()->subDays(5)],
    );
    $mid = directorySubscriber(
        ['name' => 'Mira Middle', 'email' => 'mira@example.test'],
        ['created_at' => CarbonImmutable::now()->subDays(10)],
    );

    $byQuery = fn (array $query): array => array_column(
        openDirectory($query)->assertOk()->json('props.subscribers.data'),
        'id',
    );

    expect($byQuery([]))->toContain($old->id, $recent->id)
        ->and($byQuery(['period' => 'last30']))->not->toContain($old->id)
        ->and($byQuery(['period' => 'last30']))->toContain($recent->id)
        ->and($byQuery(['duration' => 'gt12m']))->toEqualCanonicalizing([$old->id])
        ->and($byQuery(['duration' => 'lt1m']))->toEqualCanonicalizing([
            $recent->id,
            $mid->id,
            $this->learnerId,
        ])
        ->and($byQuery(['from' => CarbonImmutable::now()->subDay()->toDateString()]))->not->toContain($old->id);

    // The same date range also scopes the income figures: a payment 40 days
    // ago rides along when no window is set and drops out of a 30-day one.
    FinancialTransaction::factory()->create([
        'user_id' => $mid->id,
        'type' => FinancialTransactionType::SubscriptionPayment,
        'direction' => FinancialDirection::Income,
        'amount_cents' => 1200,
        'occurred_at' => CarbonImmutable::now()->subDays(40),
    ]);

    $row = collect(openDirectory(['q' => 'mira@example.test'])->json('props.subscribers.data'))
        ->firstWhere('id', $mid->id);

    expect($row['gross_cents'])->toBe(1200);

    $row = collect(openDirectory(['q' => 'mira@example.test', 'period' => 'last30'])->json('props.subscribers.data'))
        ->firstWhere('id', $mid->id);

    expect($row['gross_cents'])->toBe(0);
});

it('sorts by net income and keeps filters across pages', function (): void {
    ledgerRow(directorySubscriber(['email' => 'low@example.test']), FinancialTransactionType::SubscriptionPayment, 100);
    ledgerRow(directorySubscriber(['email' => 'high@example.test']), FinancialTransactionType::SubscriptionPayment, 900);

    for ($n = 0; $n < 28; $n++) {
        directorySubscriber(['email' => "filler{$n}@example.test"]);
    }

    $response = openDirectory(['sort' => 'income_high', 'page' => 2]);

    expect($response->assertOk()->json('props.subscribers.current_page'))->toBe(2)
        ->and($response->json('props.subscribers.last_page'))->toBe(2)
        ->and($response->json('props.subscribers.prev_page_url'))->toContain('sort=income_high')
        ->and($response->json('props.filters.sort'))->toBe('income_high');

    $top = openDirectory(['sort' => 'income_high'])->json('props.subscribers.data.0');

    expect($top['email'])->toBe('high@example.test');
});

it('audits every view with only the applied filters', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.subscribers.index', ['status' => 'all', 'q' => '%']))
        ->assertOk();

    $audit = AuditLog::query()->where('event', 'finance.subscribers.viewed')->sole();

    expect($audit->causer_id)->toBe($admin->id)
        ->and($audit->properties->keys()->all())->toEqual([
            'ip', 'user_agent',
            'q', 'status', 'plan', 'period', 'from', 'to',
            'duration', 'has_income', 'net_negative', 'has_refund', 'sort',
        ])
        ->and($audit->properties['status'])->toBe('all');
});

it('shows a billing-only detail payload with an exact key set', function (): void {
    $subscriber = directorySubscriber(['name' => 'Dee Detail', 'email' => 'dee@example.test']);
    ledgerRow($subscriber, FinancialTransactionType::SubscriptionPayment, 1200);
    CreditGrant::factory()->create([
        'user_id' => $subscriber->id,
        'type' => CreditGrantType::Plan,
        'credits_remaining' => '480',
        'expires_at' => now()->addDays(20),
    ]);

    $response = $this->actingAs(User::factory()->admin()->create())
        ->getJson(route('admin.subscribers.show', $subscriber))
        ->assertOk();

    $data = $response->json('data');

    expect(array_keys($data))->toEqual([
        'id', 'name', 'email', 'created_at', 'status', 'status_label',
        'plan', 'scheduled_plan', 'trial', 'lifetime', 'credit_balance',
        'subscriptions', 'transactions', 'grants',
    ])
        ->and($data['lifetime'])->toBe([
            'gross_cents' => 1200,
            'refund_cents' => 0,
            'fee_cents' => 0,
            'net_cents' => 1200,
        ])
        ->and($data['transactions'])->toHaveCount(1)
        ->and(array_keys($data['transactions'][0]))->toEqual([
            'id', 'type', 'type_label', 'direction', 'amount_cents',
            'plan', 'stripe_ref', 'occurred_at',
        ])
        ->and($data['grants'][0]['credits_remaining'])->toBe('480.00000000')
        ->and((float) $data['credit_balance'])->toBe(480.0);

    expect($data)->not->toHaveKey('sessions')
        ->and($data)->not->toHaveKey('notebooks')
        ->and($data)->not->toHaveKey('progress');
});

it('exports the filtered rows as spreadsheet-safe CSV and audits it', function (): void {
    $dangerous = directorySubscriber(['name' => '=SUM(A1)', 'email' => '+danger@example.test']);
    ledgerRow($dangerous, FinancialTransactionType::SubscriptionPayment, 1200);
    $kept = directorySubscriber(['email' => 'kept@example.test']);

    $response = $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.subscribers.export', ['q' => 'danger']));

    $response->assertOk()->assertDownload();

    $csv = $response->streamedContent();

    expect($csv)
        ->toContain("'=SUM(A1)")
        ->toContain("'+danger@example.test")
        ->toContain('1200')
        ->not->toContain('kept@example.test');

    $audit = AuditLog::query()->where('event', 'finance.subscribers.exported')->sole();

    expect($audit->properties['q'])->toBe('danger');

    unset($kept);
});

it('keeps the directory page within its query budget', function (): void {
    for ($n = 0; $n < 6; $n++) {
        $subscriber = directorySubscriber(['email' => "budget{$n}@example.test"]);
        ledgerRow($subscriber, FinancialTransactionType::SubscriptionPayment, 1200);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.subscribers.index', ['status' => 'all']))
        ->assertOk();

    DB::disableQueryLog();

    // One count and one page statement carry every aggregate; the summary
    // adds its fixed reads. Growth must stay per-plan, never per-row.
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(45);
});

it('sorts subscribers by outcome cost', function (): void {
    $low = directorySubscriber(['email' => 'low-cost@example.test']);
    $high = directorySubscriber(['email' => 'high-cost@example.test']);

    \App\Models\Usage::factory()->for($low)->create(['ai_charge' => '0.10000000', 'created_at' => now()]);
    \App\Models\Usage::factory()->for($high)->create(['ai_charge' => '9.50000000', 'created_at' => now()]);

    $highFirst = collect(openDirectory(['status' => 'all', 'sort' => 'outcome_high'])->json('props.subscribers.data'));
    $emails = $highFirst->pluck('email')->all();

    expect($highFirst->firstWhere('email', 'high-cost@example.test')['outcome_cents'])->toBe(950)
        ->and(array_search('high-cost@example.test', $emails, true))->toBeLessThan(array_search('low-cost@example.test', $emails, true));

    $lowFirst = collect(openDirectory(['status' => 'all', 'sort' => 'outcome_low'])->json('props.subscribers.data'))->pluck('email')->all();

    expect(array_search('low-cost@example.test', $lowFirst, true))->toBeLessThan(array_search('high-cost@example.test', $lowFirst, true));
});
