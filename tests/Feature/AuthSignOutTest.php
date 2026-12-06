<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Auth;

it('signs a learner out and ends the session', function (): void {
    $learner = User::factory()->create();
    $this->actingAs($learner);

    $this->get(route('sessions.index'))->assertOk();
    $sessionId = session()->getId();

    $this->post(route('logout'))->assertRedirect('/');

    expect(session()->getId())->not->toBe($sessionId);
    $this->assertGuest();
});

it('clears the remember cookie on sign-out', function (): void {
    User::factory()->create([
        'email' => 'remembered@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();
    $recaller = Auth::guard('web')->getRecallerName();

    $login = $this->post(route('login.store'), [
        'email' => 'remembered@example.com',
        'password' => 'secret-password',
        'remember' => true,
    ]);
    $login->assertCookie($recaller);

    $remembered = $login->getCookie($recaller)?->getValue();
    expect($remembered)->toBeString()->not->toBeEmpty();

    $this->withCookie($recaller, (string) $remembered)
        ->post(route('logout'))
        ->assertRedirect('/')
        ->assertCookieExpired($recaller);

    $this->assertGuest();
});

it('sends a guest to sign in when they try to sign out', function (): void {
    asGuest();

    $this->post(route('logout'))->assertRedirect(route('login'));
});
