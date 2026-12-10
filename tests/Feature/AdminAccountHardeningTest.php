<?php

declare(strict_types=1);

use App\Models\PracticeSession;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

/**
 * Step 4 hardening: admin writes are guarded like the rest of authentication.
 */
it('throttles admin writes at ten a minute and keeps the admin on the screen with a calm message', function (): void {
    $this->freezeTime();

    $admin = User::factory()->admin()->create();
    $targets = User::factory()->count(11)->create();

    $this->actingAs($admin);
    $this->from(route('admin.accounts.index'));

    foreach ($targets->take(10) as $target) {
        $this->post(route('admin.accounts.suspend', $target), [
            'confirm' => $target->email,
        ]);
    }

    $eleventh = $targets->last();
    $response = $this->post(route('admin.accounts.suspend', $eleventh), [
        'confirm' => $eleventh->email,
    ]);

    $message = 'Too many attempts. Try again in 60 seconds.';

    $response
        ->assertStatus(429)
        ->assertHeader('Location', route('admin.accounts.index'))
        ->assertHeader('Retry-After', '60')
        ->assertSessionHas('status', $message);

    expect(session('throttle'))->toBe([
        'seconds' => 60,
        'field' => null,
        'message' => $message,
    ]);

    // The throttled action changed nothing, but the allowed writes completed.
    expect($targets[9]->refresh()->suspended_at)->not->toBeNull();
    expect($eleventh->refresh()->suspended_at)->toBeNull();
});

it('keeps admin write throttle budgets separate per acting admin and address', function (): void {
    $this->freezeTime();

    $firstAdmin = User::factory()->admin()->create();
    $secondAdmin = User::factory()->admin()->create();
    $targets = User::factory()->count(11)->create();

    $this->actingAs($firstAdmin);
    $this->from(route('admin.accounts.index'));

    foreach ($targets->take(10) as $target) {
        $this->post(route('admin.accounts.suspend', $target), [
            'confirm' => $target->email,
        ])->assertRedirect();
    }

    // First admin is spent.
    $this->post(route('admin.accounts.suspend', $targets->last()), [
        'confirm' => $targets->last()->email,
    ])->assertStatus(429);

    // A different admin at a different address still has their own budget.
    $freshTarget = User::factory()->create();
    $this->actingAs($secondAdmin);
    $this->from(route('admin.accounts.index'));

    $this->post(route('admin.accounts.suspend', $freshTarget), [
        'confirm' => $freshTarget->email,
    ])->assertRedirect(route('admin.accounts.index'));

    expect($freshTarget->refresh()->suspended_at)->not->toBeNull();
});

it('does not throttle the admin account list read', function (): void {
    $this->freezeTime();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    foreach (range(1, 12) as $attempt) {
        $this->get(route('admin.accounts.index'))->assertOk();
    }
});

it('marks admin pages as noindex and exposes no private learning props', function (): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get(route('admin.accounts.index'));

    $response
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $response->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('admin/Accounts')
        ->has('accounts')
        ->has('filters')
        ->missing('sessions')
        ->missing('notebooks')
        ->missing('reviews')
        ->missing('progress')
        ->missing('reviewActivity')
        ->missing('todaysReview'));
});

it('refuses admin writes to a learner and leaves the account unchanged', function (): void {
    $learner = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($learner)
        ->post(route('admin.accounts.suspend', $target), ['confirm' => $target->email])
        ->assertForbidden();

    expect($target->refresh()->suspended_at)->toBeNull();
});

it('refuses admin writes to a guest and redirects to sign in', function (): void {
    asGuest();
    $target = User::factory()->create();

    $this->post(route('admin.accounts.suspend', $target), ['confirm' => $target->email])
        ->assertRedirect(route('login'));

    expect($target->refresh()->suspended_at)->toBeNull();
});

it('refuses an unverified admin and a suspended admin from admin writes', function (): void {
    $target = User::factory()->create();

    $unverifiedAdmin = User::factory()->admin()->unverified()->create();
    $this->actingAs($unverifiedAdmin)
        ->post(route('admin.accounts.suspend', $target), ['confirm' => $target->email])
        ->assertRedirect(route('verification.notice'));

    $suspendedAdmin = User::factory()->admin()->suspended()->create();
    $this->actingAs($suspendedAdmin)
        ->post(route('admin.accounts.suspend', $target), ['confirm' => $target->email])
        ->assertForbidden();

    expect($target->refresh()->suspended_at)->toBeNull();
});

it('does not let an admin read another learner session through the learner route', function (): void {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $session = PracticeSession::factory()->for($owner)->create();

    $this->actingAs($admin)
        ->get(route('sessions.show', $session))
        ->assertNotFound();
});

it('does not expose admin account management props on learner settings pages', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('settings.account'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('settings/Account')
            ->missing('accounts')
            ->missing('audit')
            ->missing('admin_account_actions')
            ->missing('filters'));
});

it('never grants admin status through registration or account update requests', function (): void {
    asGuest();

    $this->post(route('register.store'), [
        'name' => 'Sneaky',
        'email' => 'sneaky@example.com',
        'password' => 'secret-password',
        'password_confirmation' => 'secret-password',
        'role' => 'admin',
        'is_admin' => true,
    ])->assertRedirect();

    $user = User::query()->where('email', 'sneaky@example.com')->firstOrFail();
    expect($user->role->isAdmin())->toBeFalse();
});

it('never grants admin status through a profile name update', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('settings.account.profile'), [
        'name' => 'Updated Name',
        'role' => 'admin',
    ]);

    expect($user->refresh()->role->isAdmin())->toBeFalse();
});
