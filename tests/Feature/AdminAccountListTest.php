<?php

declare(strict_types=1);

use App\Models\KnownDevice;
use App\Models\Notebook;
use App\Models\PracticeSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The admin account list: who can open it, what one row holds, and what it must
 * never read.
 *
 * A learner is refused the whole area; an admin sees identity and status only.
 * No assertion here asks for a session, notebook, review or progress fact,
 * because the feature does not read one.
 */
it('sends a guest to sign in and returns them to the admin list', function (): void {
    asGuest();

    $admin = User::factory()->admin()->create([
        'email' => 'admin@example.com',
    ]);

    $this->get(route('admin.accounts.index'))
        ->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email' => 'admin@example.com',
        'password' => 'password',
    ])->assertRedirect(route('admin.accounts.index'));

    $this->assertAuthenticatedAs($admin);
});

it('refuses a verified learner the admin list', function (): void {
    $this->get(route('admin.accounts.index'))->assertForbidden();
});

it('sends an unverified admin to the verification screen', function (): void {
    $admin = User::factory()->admin()->unverified()->create();

    $this->actingAs($admin)
        ->get(route('admin.accounts.index'))
        ->assertRedirect(route('verification.notice'));
});

it('refuses a suspended admin the admin list', function (): void {
    $admin = User::factory()->admin()->suspended()->create();

    $this->actingAs($admin)
        ->get(route('admin.accounts.index'))
        ->assertForbidden();
});

it('opens the account list for an admin', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('admin.accounts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/Accounts')
            ->has('accounts')
            ->has('filters')
        );
});

it('lists twenty-five accounts per page', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    User::factory()->count(30)->create();

    $total = User::query()->count();

    $this->get(route('admin.accounts.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('accounts.data', 25)
            ->where('accounts.current_page', 1)
            ->where('accounts.per_page', 25)
            ->where('accounts.total', $total)
        );

    $this->get(route('admin.accounts.index', ['page' => 2]))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('accounts.data', $total - 25)
            ->where('accounts.current_page', 2)
        );
});

it('shows identity and status for an account and nothing else', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $account = User::factory()->create([
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
    ]);

    $this->get(route('admin.accounts.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/Accounts')
            ->where('accounts.data', function (Collection $rows) use ($account): bool {
                $row = $rows->firstWhere('id', $account->id);

                return $row !== null
                    && array_keys($row) === [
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
                    ]
                    && $row['name'] === 'Ada Lovelace'
                    && $row['email'] === 'ada@example.com'
                    && $row['role'] === 'learner'
                    && $row['role_label'] === 'Learner'
                    && $row['verified'] === true
                    && $row['status'] === 'active'
                    && $row['status_label'] === 'Active'
                    && is_string($row['created_at']);
            })
        );
});

it('reports the newest known device as the last sign-in', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $account = User::factory()->create();

    $olderSignIn = now()->subDay()->startOfSecond();
    $newestSignIn = now()->subHour()->startOfSecond();

    KnownDevice::query()->create([
        'user_id' => $account->id,
        'token_hash' => 'older-device',
        'last_seen_at' => $olderSignIn,
    ]);
    KnownDevice::query()->create([
        'user_id' => $account->id,
        'token_hash' => 'newer-device',
        'last_seen_at' => $newestSignIn,
    ]);

    $this->get(route('admin.accounts.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('accounts.data', function (Collection $rows) use ($account, $newestSignIn): bool {
                $row = $rows->firstWhere('id', $account->id);

                return $row !== null
                    && is_string($row['last_sign_in_at'])
                    && CarbonImmutable::parse($row['last_sign_in_at'])->timestamp
                        === $newestSignIn->timestamp;
            })
        );
});

it('shows suspended and pending-deletion accounts, with deletion winning', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $suspended = User::factory()->create();
    $suspended->forceFill(['suspended_at' => now()])->save();

    $pending = User::factory()->create();
    $pending->forceFill(['deletion_requested_at' => now()])->save();

    $both = User::factory()->create();
    $both->forceFill([
        'suspended_at' => now(),
        'deletion_requested_at' => now(),
    ])->save();

    $this->get(route('admin.accounts.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('accounts.data', fn (Collection $rows): bool => ($rows->firstWhere('id', $suspended->id)['status'] ?? null) === 'suspended'
                && ($rows->firstWhere('id', $pending->id)['status'] ?? null) === 'pending_deletion'
                && ($rows->firstWhere('id', $both->id)['status'] ?? null) === 'pending_deletion')
        );
});

it('searches names and emails by any case-insensitive substring', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $alice = User::factory()->create([
        'name' => 'Alice Smith',
        'email' => 'alice@example.com',
    ]);
    $zoe = User::factory()->create([
        'name' => 'Zoe Zhang',
        'email' => 'zoe@elsewhere.test',
    ]);

    // Background factory users (bootstrap learner, admin) can carry faker
    // names that happen to contain "ali", so assert inclusion/exclusion
    // rather than an exact result count.
    $this->get(route('admin.accounts.index', ['q' => 'ALI']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('accounts.data', fn (Collection $rows): bool => $rows->contains('id', $alice->id)
                && ! $rows->contains('id', $zoe->id))
            ->where('filters.q', 'ALI')
        );

    $this->get(route('admin.accounts.index', ['q' => 'ALICE@EXAMPLE.COM']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('accounts.data', fn (Collection $rows): bool => $rows->contains('id', $alice->id)
                && ! $rows->contains('id', $zoe->id))
        );

    $this->get(route('admin.accounts.index', ['q' => 'z']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('accounts.data', fn (Collection $rows): bool => $rows->contains('id', $zoe->id))
            ->where('filters.q', 'z')
        );

    $this->get(route('admin.accounts.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('accounts.total', User::query()->count())
        );
});

it('combines the role and status filters with the search', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $target = User::factory()->admin()->create(['name' => 'Target Admin']);
    $suspended = User::factory()->admin()->suspended()->create(['name' => 'Target Suspended']);
    User::factory()->create(['name' => 'Target Learner']);

    $this->get(route('admin.accounts.index', ['role' => 'admin']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('accounts.data', fn (Collection $rows): bool => $rows->every(
                fn (array $row): bool => $row['role'] === 'admin',
            ))
        );

    $this->get(route('admin.accounts.index', ['status' => 'suspended']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('accounts.data', fn (Collection $rows): bool => $rows->every(
                fn (array $row): bool => $row['status'] === 'suspended',
            ))
            ->where('accounts.data', fn (Collection $rows): bool => $rows->contains('id', $suspended->id))
        );

    $this->get(route('admin.accounts.index', [
        'q' => 'target',
        'role' => 'admin',
        'status' => 'active',
    ]))->assertInertia(fn (Assert $page): Assert => $page
        ->has('accounts.data', 1)
        ->where('accounts.data.0.id', $target->id)
        ->where('filters.q', 'target')
        ->where('filters.role', 'admin')
        ->where('filters.status', 'active')
    );
});

it('ignores a role or status it does not understand', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('admin.accounts.index', [
        'role' => 'moderator',
        'status' => 'banned',
    ]))->assertInertia(fn (Assert $page): Assert => $page
        ->where('filters.role', null)
        ->where('filters.status', 'all')
        ->where('accounts.total', User::query()->count())
    );
});

it('keeps the search and filters across pages', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    User::factory()->count(30)->create([
        'name' => fn (): string => 'Persist Learner',
    ]);

    $this->get(route('admin.accounts.index', [
        'q' => 'persist',
        'role' => 'learner',
        'status' => 'active',
        'page' => 2,
    ]))->assertInertia(fn (Assert $page): Assert => $page
        ->where('accounts.current_page', 2)
        ->where('filters.q', 'persist')
        ->where('filters.role', 'learner')
        ->where('filters.status', 'active')
        ->where('accounts.prev_page_url', fn (?string $url): bool => is_string($url)
            && str_contains($url, 'q=persist')
            && str_contains($url, 'role=learner')
            && str_contains($url, 'status=active'))
    );
});

it('reads no study data for the account list', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $learner = User::factory()->create();
    PracticeSession::factory()->for($learner)->create();
    Notebook::factory()->for($learner)->create();

    $this->get(route('admin.accounts.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/Accounts')
            ->missing('sessions')
            ->missing('notebooks')
            ->missing('reviews')
            ->missing('progress')
            ->where('accounts.data', fn (Collection $rows): bool => $rows->every(
                fn (array $row): bool => ! array_key_exists('sessions_count', $row)
                    && ! array_key_exists('notebooks_count', $row)
                    && ! array_key_exists('reviews_count', $row),
            ))
        );
});

it('marks the admin list noindex', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('admin.accounts.index'))
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});
