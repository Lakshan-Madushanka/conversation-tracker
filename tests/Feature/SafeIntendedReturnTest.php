<?php

declare(strict_types=1);

use App\Models\User;

/**
 * The address a learner was reaching for before sign in is remembered, and it
 * is attacker-controlled. Every screen that finishes an auth step reads it
 * through SafeIntendedUrl, so these tests walk the real round trip and then
 * poison the remembered address.
 */
it('brings the learner back to the page they asked for', function (): void {
    User::factory()->create([
        'email' => 'on-my-way@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();

    $this->get(route('sessions.index'))->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email' => 'on-my-way@example.com',
        'password' => 'secret-password',
    ])->assertRedirect(route('sessions.index'));
});

it('refuses a return address that points off the app', function (string $intended): void {
    User::factory()->create([
        'email' => 'staying-put@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();

    $this->withSession(['url.intended' => $intended])
        ->post(route('login.store'), [
            'email' => 'staying-put@example.com',
            'password' => 'secret-password',
        ])
        ->assertRedirect(route('home'))
        ->assertSessionMissing('url.intended');
})->with([
    'another site' => ['https://evil.example/collect'],
    'a protocol-relative address' => ['//evil.example/collect'],
    'a script instead of an address' => ['javascript:alert(1)'],
]);

it('keeps a learner on a path they asked for', function (): void {
    User::factory()->create([
        'email' => 'round-trip@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();

    $ownHost = (string) parse_url(route('home'), PHP_URL_HOST);

    $this->withSession(['url.intended' => "https://{$ownHost}/sessions?page=2"])
        ->post(route('login.store'), [
            'email' => 'round-trip@example.com',
            'password' => 'secret-password',
        ])->assertRedirect('/sessions?page=2');
});

it('returns to the remembered page after a password confirmation', function (): void {
    $this->actingAs(User::factory()->create(['password' => 'secret-password']));

    $this->withSession(['url.intended' => '/sessions'])
        ->post(route('password.confirm.store'), [
            'password' => 'secret-password',
        ])->assertRedirect('/sessions');
});

it('refuses a return address that points off the app after a password confirmation', function (): void {
    $this->actingAs(User::factory()->create(['password' => 'secret-password']));

    $this->withSession(['url.intended' => 'https://evil.example/collect'])
        ->post(route('password.confirm.store'), [
            'password' => 'secret-password',
        ])->assertRedirect(route('home'));
});

it('refuses a return address that points off the app at the second factor', function (): void {
    $this->freezeTime();

    $learner = User::factory()->withTwoFactor()->create([
        'email' => 'two-factor-return@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();

    $this->post(route('login.store'), [
        'email' => $learner->email,
        'password' => 'secret-password',
    ])->assertRedirect(route('two-factor.challenge'));

    $this->withSession(['url.intended' => 'https://evil.example/collect'])
        ->post(route('two-factor.challenge.store'), [
            'code' => totpCode($learner->two_factor_secret),
        ])->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($learner);
});
