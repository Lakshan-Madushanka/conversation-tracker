<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The payload the developer panel posts: the package decodes this field as a
 * JSON string.
 *
 * @return array<string, string>
 */
function devSignInPayload(string $role): array
{
    return ['user_attributes' => json_encode(['role' => $role], JSON_THROW_ON_ERROR)];
}

/**
 * Answer requests as a local checkout, where the developer panel exists.
 */
beforeEach(function (): void {
    asGuest();

    // Switching the application to the local environment also turns off the
    // "skip forgery checks while testing" guard, so the panel's POST would be
    // rejected. Forgery is not what these tests are about.
    $this->withoutMiddleware(PreventRequestForgery::class);
});

it('signs in an existing account that holds the chosen role', function (): void {
    $this->app['env'] = 'local';

    $admin = User::factory()->admin()->create();
    $accounts = User::count();
    $sessionBefore = session()->getId();

    $this->post(route('loginLinkLogin'), devSignInPayload(UserRole::Admin->value))
        ->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($admin);
    expect(session()->getId())->not->toBe($sessionBefore);
    expect(User::count())->toBe($accounts);
});

it('returns an admin to the requested page after developer sign-in', function (): void {
    $this->app['env'] = 'local';

    $admin = User::factory()->admin()->create();

    $this->get(route('admin.plans.index'))->assertRedirect(route('login'));

    $this->post(route('loginLinkLogin'), devSignInPayload(UserRole::Admin->value))
        ->assertRedirect(route('admin.plans.index'));

    $this->assertAuthenticatedAs($admin);
});

it('creates a verified account with the role when none holds it', function (): void {
    $this->app['env'] = 'local';

    $this->post(route('loginLinkLogin'), devSignInPayload(UserRole::Admin->value))
        ->assertRedirect(route('admin.dashboard'));

    $admin = User::query()->where('role', UserRole::Admin->value)->sole();

    expect($admin->email_verified_at)->not->toBeNull();
    $this->assertAuthenticatedAs($admin);
});

it('lands a learner on home when signing in with the developer panel', function (): void {
    $this->app['env'] = 'local';

    $learner = User::query()->where('role', UserRole::Learner->value)->firstOrFail();
    $sessionBefore = session()->getId();

    $this->post(route('loginLinkLogin'), devSignInPayload(UserRole::Learner->value))
        ->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($learner);
    expect(session()->getId())->not->toBe($sessionBefore);
});

it('rejects a role that is not supported', function (): void {
    $this->app['env'] = 'local';

    $accounts = User::count();

    $this->post(route('loginLinkLogin'), devSignInPayload('owner'))
        ->assertStatus(422);

    $this->assertGuest();
    expect(User::count())->toBe($accounts);
});

it('refuses developer sign-in outside the local environment', function (): void {
    $accounts = User::count();

    $this->post(route('loginLinkLogin'), devSignInPayload(UserRole::Learner->value))
        ->assertNotFound();

    $this->assertGuest();
    expect(User::count())->toBe($accounts);
});

it('refuses developer sign-in from a host that is not allowed', function (): void {
    $this->app['env'] = 'local';

    $this->post('http://public.example.com/laravel-login-link-login', devSignInPayload(UserRole::Learner->value))
        ->assertNotFound();

    $this->assertGuest();
});

it('offers the developer panel on the login page only in the local environment', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('auth/Login')
            ->where('dev_login', null));

    $this->app['env'] = 'local';

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('auth/Login')
            ->where('dev_login.login_url', route('loginLinkLogin'))
            ->where('dev_login.roles', [
                ['value' => 'learner', 'label' => 'Learner'],
                ['value' => 'admin', 'label' => 'Admin'],
            ]));
});
