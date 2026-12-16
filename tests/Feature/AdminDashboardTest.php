<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Enums\FinancialDirection;
use App\Enums\FinancialTransactionType;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AuditLog;
use App\Models\CreditGrant;
use App\Models\DailyFinancial;
use App\Models\FinancialTransaction;
use App\Models\Usage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The admin overview dashboard: the `/admin` landing page, its finance pulse,
 * the attention queue that agrees with the screens it links to, the two
 * activity lists, metadata privacy, auditing and a constant query budget.
 */
function dashboardSubscriber(array $attributes = [], array $subscription = []): User
{
    $user = User::factory()->create($attributes);

    $user->subscriptions()->create(array_merge([
        'type' => 'default',
        'stripe_id' => 'sub_'.bin2hex(random_bytes(8)),
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro',
    ], $subscription));

    return $user;
}

/** Opens a page with the X-Inertia headers so the body is the JSON props. */
function dashboardPage(User $admin, string $route = 'admin.dashboard', array $query = []): TestResponse
{
    return test()->actingAs($admin)->get(route($route, $query), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
    ]);
}

/** Whether a key appears anywhere in a nested payload. */
function dashboardHasKey(array $data, string $key): bool
{
    foreach ($data as $name => $value) {
        if ($name === $key) {
            return true;
        }

        if (is_array($value) && dashboardHasKey($value, $key)) {
            return true;
        }
    }

    return false;
}

it('sends a guest to sign in and returns them to the admin overview', function (): void {
    asGuest();

    $admin = User::factory()->admin()->create([
        'email' => 'admin@example.com',
    ]);

    $this->get(route('admin.dashboard'))
        ->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email' => 'admin@example.com',
        'password' => 'password',
    ])->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($admin);
});

it('lands an admin on the overview after signing in', function (): void {
    asGuest();

    $admin = User::factory()->admin()->create([
        'email' => 'owner@example.com',
        'password' => 'secret-password',
    ]);

    $this->post(route('login.store'), [
        'email' => 'owner@example.com',
        'password' => 'secret-password',
    ])->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($admin);
});

it('sends a signed-in admin from the home address to the overview', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('home'))
        ->assertRedirect(route('admin.dashboard'));
});

it('sends a signed-in admin opening a guest screen to the overview', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('login'))
        ->assertRedirect(route('admin.dashboard'));
});

it('refuses a learner the overview and keeps every admin gate', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.dashboard'))
        ->assertForbidden();

    $this->actingAs(User::factory()->admin()->unverified()->create())
        ->get(route('admin.dashboard'))
        ->assertRedirect(route('verification.notice'));

    $this->actingAs(User::factory()->admin()->suspended()->create())
        ->get(route('admin.dashboard'))
        ->assertForbidden();
});

it('serves the overview from /admin and the account list from /admin/accounts', function (): void {
    $admin = User::factory()->admin()->create();

    expect(route('admin.dashboard', absolute: false))->toBe('/admin')
        ->and(route('admin.accounts.index', absolute: false))->toBe('/admin/accounts');

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/Dashboard')
            ->has('window')
            ->has('finance')
            ->has('attention')
            ->has('activity')
            ->has('newest_accounts')
        );

    $this->actingAs($admin)
        ->get(route('admin.accounts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/Accounts')
            ->has('accounts')
        );

    // An old list bookmark with a page query opens the overview unchanged.
    $this->actingAs($admin)
        ->get('/admin?page=2')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/Dashboard')
        );
});

it('records one dashboard view audit row and no other writes', function (): void {
    $admin = User::factory()->admin()->create();
    $subscriber = dashboardSubscriber();

    CreditGrant::factory()->create(['user_id' => $subscriber->id]);
    FinancialTransaction::factory()->create([
        'user_id' => $subscriber->id,
        'type' => FinancialTransactionType::SubscriptionPayment,
        'direction' => FinancialDirection::Income,
        'amount_cents' => 2500,
        'occurred_at' => now(),
    ]);

    $counts = [
        'users' => User::query()->count(),
        'grants' => CreditGrant::query()->count(),
        'transactions' => FinancialTransaction::query()->count(),
        'audits' => AuditLog::query()->count(),
    ];

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk();

    $audit = AuditLog::query()
        ->where('event', AuditAction::FinanceReportViewed->value)
        ->sole();

    expect($audit->causer_id)->toBe($admin->id)
        ->and($audit->properties['report'])->toBe('admin_dashboard')
        ->and($audit->properties['window'])->toBe('last30')
        ->and(User::query()->count())->toBe($counts['users'])
        ->and(CreditGrant::query()->count())->toBe($counts['grants'])
        ->and(FinancialTransaction::query()->count())->toBe($counts['transactions'])
        ->and(AuditLog::query()->count())->toBe($counts['audits'] + 1);

    // A refused learner trip writes nothing.
    $this->actingAs(User::factory()->create())
        ->get(route('admin.dashboard'))
        ->assertForbidden();

    expect(AuditLog::query()->where('event', AuditAction::FinanceReportViewed->value)->count())->toBe(1);
});

it('shows the finance pulse for the shared 30 day window', function (): void {
    $admin = User::factory()->admin()->create();

    // The bootstrap learner is on a trial; one more trial makes two.
    User::factory()->premium()->create();

    // One active Pro subscriber at $25.00 recurring.
    dashboardSubscriber();

    DailyFinancial::factory()->create([
        'date' => now()->toDateString(),
        'income_cents' => 1200,
        'ai_cost_cents' => 300,
        'stripe_fee_cents' => 35,
        'refund_cents' => 0,
    ]);

    DailyFinancial::factory()->create([
        'date' => now()->subDays(10)->toDateString(),
        'income_cents' => 800,
        'ai_cost_cents' => 100,
        'stripe_fee_cents' => 20,
        'refund_cents' => 0,
    ]);

    // Outside the window: it must not enter income or net.
    DailyFinancial::factory()->create([
        'date' => now()->subDays(40)->toDateString(),
        'income_cents' => 9999,
        'ai_cost_cents' => 0,
    ]);

    $response = dashboardPage($admin)->assertOk();

    expect($response->json('props.window'))->toBe([
        'period' => 'last30',
        'label' => 'Last 30 days',
        'from' => now()->subDays(30)->startOfDay()->toDateString(),
        'to' => now()->toDateString(),
    ])
        ->and($response->json('props.currency'))->toBe('usd')
        ->and($response->json('props.finance'))->toBe([
            'mrr_cents' => 2500,
            'active_subscribers' => 1,
            'on_trial' => 2,
            'income_cents' => 2000,
            'net_cents' => 1545,
        ]);
});

it('agrees with every screen its attention links open', function (): void {
    $admin = User::factory()->admin()->create();

    $pastDue = dashboardSubscriber(
        ['email' => 'pastdue@example.test'],
        ['stripe_status' => 'past_due'],
    );
    $grace = dashboardSubscriber(
        ['email' => 'grace@example.test'],
        ['stripe_status' => 'canceled', 'ends_at' => now()->addDays(9)],
    );
    $losing = dashboardSubscriber(['email' => 'losing@example.test']);

    FinancialTransaction::factory()->create([
        'user_id' => $losing->id,
        'type' => FinancialTransactionType::Refund,
        'direction' => FinancialDirection::Outcome,
        'amount_cents' => 400,
        'occurred_at' => now(),
    ]);

    // Subscribed well before the 30-day window: the linked directory's
    // subscribed-date filter leaves them out, so the count must too.
    $veteran = dashboardSubscriber(
        ['email' => 'veteran@example.test'],
        ['created_at' => now()->subDays(60)],
    );

    FinancialTransaction::factory()->create([
        'user_id' => $veteran->id,
        'type' => FinancialTransactionType::Refund,
        'direction' => FinancialDirection::Outcome,
        'amount_cents' => 400,
        'occurred_at' => now(),
    ]);

    $margin = User::factory()->create(['email' => 'margin@example.test']);

    FinancialTransaction::factory()->create([
        'user_id' => $margin->id,
        'type' => FinancialTransactionType::Topup,
        'direction' => FinancialDirection::Income,
        'amount_cents' => 100,
        'occurred_at' => now(),
    ]);

    Usage::factory()->create([
        'user_id' => $margin->id,
        'ai_charge' => '5.00000000',
        'created_at' => now(),
    ]);

    CreditGrant::factory()->create([
        'user_id' => $margin->id,
        'credits' => '25.000000',
        'credits_remaining' => '25.000000',
    ]);
    CreditGrant::factory()->create([
        'user_id' => $margin->id,
        'credits' => '10.000000',
        'credits_remaining' => '10.000000',
    ]);
    CreditGrant::factory()->for($margin)->expired()->create([
        'credits' => '100.000000',
        'credits_remaining' => '100.000000',
    ]);

    $dashboard = dashboardPage($admin)->assertOk();

    expect($dashboard->json('props.attention'))->toBe([
        'past_due' => 1,
        'grace' => 1,
        'net_negative' => 1,
        'negative_margin' => 1,
        'outstanding_credits' => '35.000000',
    ]);

    $directoryIds = fn (array $query): array => array_column(
        dashboardPage($admin, 'admin.subscribers.index', $query)->assertOk()->json('props.subscribers.data'),
        'id',
    );

    expect($directoryIds(['status' => 'past_due']))->toBe([$pastDue->id])
        ->and($directoryIds(['status' => 'grace']))->toBe([$grace->id])
        ->and($directoryIds(['status' => 'all', 'period' => 'last30', 'net_negative' => '1']))
        ->toBe([$losing->id]);

    $risk = dashboardPage($admin, 'admin.finance.risk', ['days' => 30])->assertOk();

    expect($risk->json('props.negative_margin'))->toHaveCount(1)
        ->and($risk->json('props.negative_margin.0.user_id'))->toBe($margin->id);

    $health = dashboardPage($admin, 'admin.finance.creditHealth', ['days' => 30])->assertOk();

    expect($health->json('props.summary.outstanding'))
        ->toBe($dashboard->json('props.attention.outstanding_credits'));
});

it('shows an all-clear queue and zero figures on a quiet installation', function (): void {
    $admin = User::factory()->admin()->create();

    $response = dashboardPage($admin)->assertOk();

    expect($response->json('props.finance'))->toBe([
        'mrr_cents' => 0,
        'active_subscribers' => 0,
        'on_trial' => 1,
        'income_cents' => 0,
        'net_cents' => 0,
    ])
        ->and($response->json('props.attention'))->toBe([
            'past_due' => 0,
            'grace' => 0,
            'net_negative' => 0,
            'negative_margin' => 0,
            'outstanding_credits' => '0.000000',
        ])
        ->and($response->json('props.activity'))->toBe([]);
});

it('shows recent changes newest first, names the actor, and hides report views', function (): void {
    $admin = User::factory()->admin()->create(['name' => 'Ada Admin']);

    $suspended = AuditLog::factory()->create([
        'causer_type' => User::class,
        'causer_id' => $admin->id,
        'event' => AuditAction::AccountSuspended->value,
        'description' => 'Account suspended',
    ]);

    $expired = AuditLog::factory()->system()->create([
        'event' => AuditAction::CreditExpired->value,
        'description' => 'Credits expired',
    ]);

    AuditLog::factory()->create([
        'event' => AuditAction::FinanceReportViewed->value,
        'description' => 'Finance report viewed',
    ]);
    AuditLog::factory()->create([
        'event' => AuditAction::FinanceSubscribersViewed->value,
        'description' => 'Subscribers viewed',
    ]);

    $response = dashboardPage($admin)->assertOk();

    $activity = $response->json('props.activity');

    expect($activity)->toHaveCount(2)
        ->and($activity[0]['id'])->toBe($expired->id)
        ->and($activity[0]['label'])->toBe('Credits expired')
        ->and($activity[0]['actor'])->toBe('System')
        ->and($activity[1]['id'])->toBe($suspended->id)
        ->and($activity[1]['label'])->toBe('Account suspended')
        ->and($activity[1]['actor'])->toBe('Ada Admin')
        ->and(array_keys($activity[0]))->toBe(['id', 'label', 'actor', 'created_at'])
        ->and($activity[0]['created_at'])->toBeString();

    // The trail itself still holds every view, including the dashboard's own.
    expect(AuditLog::query()->count())->toBe(5);

    $auditLog = dashboardPage($admin, 'admin.auditLog.index')->assertOk();

    expect($auditLog->json('props.logs.meta.total'))->toBe(5);
});

it('caps the activity feed at the eight newest changes', function (): void {
    $admin = User::factory()->admin()->create();

    $created = [];

    for ($i = 1; $i <= 10; $i++) {
        $created[] = AuditLog::factory()->create([
            'event' => AuditAction::AdminPlanUpdated->value,
            'description' => "Change {$i}",
        ])->id;
    }

    $activity = dashboardPage($admin)->assertOk()->json('props.activity');

    expect($activity)->toHaveCount(8)
        ->and(array_column($activity, 'id'))->toBe(array_reverse(array_slice($created, 2)));
});

it('lists the five newest accounts with identity and non-active status only', function (): void {
    $admin = User::factory()->admin()->create();

    $older = User::factory()->count(4)->create();

    $newest = User::factory()->suspended()->create([
        'name' => 'Newest Account',
        'email' => 'newest@example.test',
    ]);

    $response = dashboardPage($admin)->assertOk();
    $rows = $response->json('props.newest_accounts');

    expect($rows)->toHaveCount(5)
        ->and($rows[0]['id'])->toBe($newest->id)
        ->and($rows[0]['name'])->toBe('Newest Account')
        ->and($rows[0]['status'])->toBe('suspended')
        ->and($rows[0]['status_label'])->toBe('Suspended')
        ->and(array_keys($rows[0]))->toBe([
            'id',
            'name',
            'email',
            'role',
            'role_label',
            'verified',
            'status',
            'status_label',
            'created_at',
            'last_sign_in_at',
        ]);

    $idList = array_column($rows, 'id');

    expect($idList)->toContain(...$older->pluck('id')->all())
        ->and($idList)->not->toContain($admin->id);
});

it('sends metadata only and never a learning fact', function (): void {
    $admin = User::factory()->admin()->create();

    $response = dashboardPage($admin)->assertOk();
    $props = $response->json('props');

    expect(array_keys($props['finance']))->toBe([
        'mrr_cents',
        'active_subscribers',
        'on_trial',
        'income_cents',
        'net_cents',
    ])
        ->and(array_keys($props['attention']))->toBe([
            'past_due',
            'grace',
            'net_negative',
            'negative_margin',
            'outstanding_credits',
        ]);

    foreach ([
        'sessions',
        'notebooks',
        'collections',
        'reviews',
        'progress',
        'reviewActivity',
        'review_activity',
        'todaysReview',
        'todays_review',
        'usage_spikes',
        'streak',
    ] as $forbidden) {
        expect(dashboardHasKey($props, $forbidden))->toBeFalse("Payload leaked {$forbidden}");
    }
});

it('keeps the query count constant as accounts, audits and transactions grow', function (): void {
    $admin = User::factory()->admin()->create();

    dashboardSubscriber();
    AuditLog::factory()->count(2)->create();
    FinancialTransaction::factory()->count(2)->create(['occurred_at' => now()]);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

    DB::disableQueryLog();
    $baseline = count(DB::getQueryLog());

    for ($i = 0; $i < 8; $i++) {
        dashboardSubscriber(['email' => "growth{$i}@example.test"]);
        AuditLog::factory()->create();
        FinancialTransaction::factory()->create(['occurred_at' => now()]);
        CreditGrant::factory()->create();
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

    DB::disableQueryLog();
    $grown = count(DB::getQueryLog());

    expect($grown)->toBe($baseline)
        ->and($grown)->toBeLessThanOrEqual(40);
});
