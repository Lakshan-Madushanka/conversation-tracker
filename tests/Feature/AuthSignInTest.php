<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Auth;

it('signs a learner in and regenerates the session id', function (): void {
    $learner = User::factory()->create([
        'email' => 'signin@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();
    $this->get(route('login'))->assertOk();
    $before = session()->getId();

    $this->post(route('login.store'), [
        'email' => 'signin@example.com',
        'password' => 'secret-password',
    ])->assertRedirect(route('home'));

    expect(session()->getId())->not->toBe($before);
    $this->assertAuthenticatedAs($learner);
});

it('sets no remember cookie unless the learner asks for one', function (): void {
    User::factory()->create([
        'email' => 'plain@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();
    $this->post(route('login.store'), [
        'email' => 'plain@example.com',
        'password' => 'secret-password',
    ])->assertCookieMissing(Auth::guard('web')->getRecallerName());
});

it('sets a remember cookie when the learner asks for one', function (): void {
    User::factory()->create([
        'email' => 'remember@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();
    $this->post(route('login.store'), [
        'email' => 'remember@example.com',
        'password' => 'secret-password',
        'remember' => true,
    ])->assertCookie(Auth::guard('web')->getRecallerName());
});

it('answers a wrong password and an unknown email the same way', function (): void {
    User::factory()->create([
        'email' => 'known@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();

    $this->post(route('login.store'), [
        'email' => 'known@example.com',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors([
        'email' => 'These credentials do not match our records.',
    ]);

    $this->post(route('login.store'), [
        'email' => 'unknown@example.com',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors([
        'email' => 'These credentials do not match our records.',
    ]);

    $this->assertGuest();
});

it('throttles repeated sign-in attempts', function (): void {
    User::factory()->create([
        'email' => 'throttled@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post(route('login.store'), [
            'email' => 'throttled@example.com',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    $this->post(route('login.store'), [
        'email' => 'throttled@example.com',
        'password' => 'wrong-password',
    ])->assertTooManyRequests();
});
