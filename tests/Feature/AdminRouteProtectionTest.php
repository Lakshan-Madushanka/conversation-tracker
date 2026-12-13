<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Every admin screen answers a verified learner with 403.
 *
 * The walk is driven by the routes themselves, so a new admin route joins the
 * guard the moment it is registered rather than when someone remembers to add
 * it to a list here. Parameterised routes are covered by the feature that owns
 * them, which can build a model for the address.
 */
it('refuses a verified learner every parameterless admin screen', function (): void {
    $adminScreens = collect(Route::getRoutes())
        ->filter(fn ($route): bool => in_array('GET', $route->methods(), true)
            && ! str_contains($route->uri(), '{')
            && in_array('admin', $route->gatherMiddleware(), true)
            && str_starts_with($route->uri(), 'admin'));

    expect($adminScreens)->not->toBeEmpty();

    $this->actingAs(User::factory()->create());

    foreach ($adminScreens as $route) {
        $this->get('/'.$route->uri())->assertForbidden();
    }
});

it('refuses a verified learner every admin account write route', function (): void {
    $adminWriteRoutes = collect(Route::getRoutes())
        ->filter(fn ($route): bool => array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== []
            && in_array('admin', $route->gatherMiddleware(), true)
            && str_starts_with($route->uri(), 'admin'));

    expect($adminWriteRoutes)->not->toBeEmpty();

    $learner = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($learner);

    foreach ($adminWriteRoutes as $route) {
        $uri = '/'.preg_replace('/\{[^}]+\}/', (string) $target->id, $route->uri());
        $method = strtolower(collect($route->methods())->first(fn (string $method): bool => $method !== 'HEAD') ?? 'post');

        // The walk spends one shared admin-writes budget; forget the attempts
        // so the throttle never answers before the admin gate does. The key is
        // the limiter's own by() string, which the middleware hashes with the
        // limiter name in front of it.
        clearLimiter('admin-writes', 'admin-writes:'.$learner->getKey().':127.0.0.1');

        $this->call($method, $uri, [
            'confirm' => $target->email,
            'current_password' => 'password',
            'role' => 'learner',
        ])->assertForbidden();
    }

    expect($target->refresh()->suspended_at)->toBeNull();
});

it('redirects a guest from every admin account write route to sign in', function (): void {
    $adminWriteRoutes = collect(Route::getRoutes())
        ->filter(fn ($route): bool => array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== []
            && in_array('admin', $route->gatherMiddleware(), true)
            && str_starts_with($route->uri(), 'admin'));

    expect($adminWriteRoutes)->not->toBeEmpty();

    $target = User::factory()->create();
    asGuest();

    foreach ($adminWriteRoutes as $route) {
        $uri = '/'.preg_replace('/\{[^}]+\}/', (string) $target->id, $route->uri());
        $method = strtolower(collect($route->methods())->first(fn (string $method): bool => $method !== 'HEAD') ?? 'post');

        $this->call($method, $uri)->assertRedirect(route('login'));
    }
});
