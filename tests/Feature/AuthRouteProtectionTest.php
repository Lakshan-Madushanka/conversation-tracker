<?php

declare(strict_types=1);

use App\Models\Notebook;
use App\Models\PracticeSession;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

it('protects every registered screen from a guest', function (): void {
    $guarded = collect(Route::getRoutes())
        ->filter(fn ($route): bool => in_array('GET', $route->methods(), true)
            && ! str_contains($route->uri(), '{')
            && in_array('auth', $route->gatherMiddleware(), true))
        ->reject(fn ($route): bool => in_array($route->getName(), [
            'password.confirm',
            'verification.notice',
        ], true));

    expect($guarded)->not->toBeEmpty();

    foreach ($guarded as $route) {
        asGuest();

        $this->get('/'.$route->uri())->assertRedirect(route('login'));
    }
});

it('protects a route that binds a model from a guest', function (): void {
    $session = PracticeSession::factory()->create();
    $notebook = Notebook::factory()->create();

    asGuest();

    $this->get(route('sessions.show', $session))->assertRedirect(route('login'));
    $this->get(route('notebooks.show', $notebook))->assertRedirect(route('login'));
});

it('refuses a guest from starting a social connection', function (): void {
    asGuest();

    $this->get(route('settings.security.social.connect', ['provider' => 'google']))
        ->assertRedirect(route('login'));
});

it('refuses a guest write from every method', function (): void {
    $session = PracticeSession::factory()->create();
    $notebook = Notebook::factory()->create();

    asGuest();

    $this->post(route('sessions.store'), [])->assertRedirect(route('login'));
    $this->put(route('sessions.update', $session), [])->assertRedirect(route('login'));
    $this->delete(route('notebooks.destroy', $notebook))->assertRedirect(route('login'));
});

it('returns a guest to the page they asked for after signing in', function (): void {
    $learner = User::factory()->create([
        'email' => 'returning@example.com',
    ]);

    asGuest();

    $this->get(route('sessions.index'))->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email' => 'returning@example.com',
        'password' => 'password',
    ])->assertRedirect(route('sessions.index'));

    $this->assertAuthenticatedAs($learner);
});

it('returns an admin to the admin page they asked for after signing in', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'returning-admin@example.com',
    ]);

    asGuest();

    $this->get(route('admin.plans.index'))->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email' => 'returning-admin@example.com',
        'password' => 'password',
    ])->assertRedirect(route('admin.plans.index'));

    $this->assertAuthenticatedAs($admin);
});

it('lets a signed-in verified learner reach the learning screens', function (): void {
    $this->get(route('sessions.index'))->assertOk();
    $this->get(route('progress.index'))->assertOk();
    $this->get(route('settings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->component('settings/Preferences'));
});
