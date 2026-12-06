<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the confirmation screen', function (): void {
    $this->get(route('password.confirm'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->component('auth/ConfirmPassword'));
});

it('accepts the correct password and remembers the confirmation', function (): void {
    $learner = User::factory()->create([
        'password' => 'secret-password',
    ]);
    $this->actingAs($learner);

    $this->post(route('password.confirm.store'), [
        'password' => 'secret-password',
    ])->assertRedirect(route('home'));

    expect(session('auth.password_confirmed_at'))->toBeInt();
});

it('refuses a wrong password', function (): void {
    $learner = User::factory()->create([
        'password' => 'secret-password',
    ]);
    $this->actingAs($learner);

    $this->post(route('password.confirm.store'), [
        'password' => 'wrong-password',
    ])->assertSessionHasErrors([
        'password' => 'The password is incorrect.',
    ]);

    expect(session('auth.password_confirmed_at'))->toBeNull();
});

it('asks again once the confirmation has timed out', function (): void {
    config(['auth.password_timeout' => 60]);

    Route::middleware(['web', 'auth', 'password.confirm'])
        ->get('/__confirmation-check', fn (): string => 'ok');

    $learner = User::factory()->create();
    $this->actingAs($learner);

    $this->withSession(['auth.password_confirmed_at' => time()]);
    $this->get('/__confirmation-check')->assertOk();

    $this->flushSession();
    $this->withSession(['auth.password_confirmed_at' => time() - 120]);
    $this->get('/__confirmation-check')->assertRedirect(route('password.confirm'));
});
