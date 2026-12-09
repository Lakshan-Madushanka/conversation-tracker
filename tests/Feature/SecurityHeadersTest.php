<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The headers every web response carries, so a test reads them in one place.
 *
 * @return array<string, string>
 */
function securityHeaders(): array
{
    return [
        'X-Frame-Options' => 'DENY',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), geolocation=(), microphone=(self)',
        'Content-Security-Policy' => "base-uri 'self'; form-action 'self'; frame-ancestors 'none'",
    ];
}

it('sends the hardening headers and marks a signed-in page private', function (): void {
    $response = $this->get(route('home'))->assertOk();

    foreach (securityHeaders() as $header => $value) {
        $response->assertHeader($header, $value);
    }

    $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('sends the hardening headers to a guest without marking the page private', function (): void {
    asGuest();

    $response = $this->get(route('login'))->assertOk();

    foreach (securityHeaders() as $header => $value) {
        $response->assertHeader($header, $value);
    }

    $response->assertHeaderMissing('X-Robots-Tag');
});

it('keeps the headers on a redirect, including a refused one', function (): void {
    $this->freezeTime();

    User::factory()->create([
        'email' => 'headed@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();

    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), [
            'email' => 'headed@example.com',
            'password' => 'wrong-password',
        ])->assertRedirect();
    }

    $this->post(route('login.store'), [
        'email' => 'headed@example.com',
        'password' => 'wrong-password',
    ])
        ->assertStatus(429)
        ->assertHeader('X-Frame-Options', 'DENY');
});

it('sends nothing private to the guest auth screens', function (string $route): void {
    asGuest();

    $this->get(route($route))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('auth.user', null)
            ->where('read_aloud', null)
            ->missing('notebook')
            ->missing('sessions')
            ->missing('progress'));
})->with(['login', 'register', 'password.request']);

it('refuses a state-changing request that carries no token', function (): void {
    // The framework only steps aside from forgery checks while testing, so the
    // guard is exercised the way a deployment runs it.
    app()['env'] = 'production';

    asGuest();

    $this->postJson(route('login.store'), [
        'email' => 'nobody@example.com',
        'password' => 'wrong-password',
    ])
        ->assertStatus(419)
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeaderMissing('X-Robots-Tag');

    $this->assertGuest();
});

it('follows the configuration on a long-lived cookie', function (): void {
    expect(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax');

    User::factory()->create([
        'email' => 'stay-in@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();

    $cookie = $this->post(route('login.store'), [
        'email' => 'stay-in@example.com',
        'password' => 'secret-password',
        'remember' => true,
    ])->assertRedirect()->getCookie(Auth::guard('web')->getRecallerName(), decrypt: false);

    expect($cookie->isHttpOnly())->toBe((bool) config('session.http_only'))
        ->and(strtolower((string) $cookie->getSameSite()))->toBe((string) config('session.same_site'))
        ->and($cookie->isSecure())->toBe((bool) config('session.secure'));
});
