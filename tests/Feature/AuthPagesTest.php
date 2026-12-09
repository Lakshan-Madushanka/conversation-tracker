<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('renders the guest auth pages without any learning props', function (string $routeName, string $component): void {
    asGuest();

    $url = $routeName === 'password.reset'
        ? route($routeName, ['token' => 'a-token', 'email' => 'learner@example.com'])
        : route($routeName);

    $this->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component($component)
            ->where('auth.user', null)
            ->where('read_aloud', null)
            ->where('social.providers', [
                ['key' => 'google', 'label' => 'Google', 'available' => false],
            ])
            ->missing('progress')
            ->missing('sessions')
            ->missing('recentSessions')
            ->missing('unfinishedSession')
            ->missing('dailyActivity')
            ->missing('todayReview'));
})->with([
    'login' => ['login', 'auth/Login'],
    'register' => ['register', 'auth/Register'],
    'forgot password' => ['password.request', 'auth/ForgotPassword'],
    'reset password' => ['password.reset', 'auth/ResetPassword'],
]);

it('shows the learner their name and no learning data on the verification screen', function (): void {
    $learner = User::factory()->unverified()->create([
        'name' => 'Ayesha Patel',
    ]);
    $this->actingAs($learner);

    $this->get(route('verification.notice'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('auth/VerifyEmail')
            ->where('auth.user.name', 'Ayesha Patel')
            ->missing('progress')
            ->missing('sessions'));
});

it('keeps the two-factor challenge free of learning props', function (): void {
    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    asGuest();

    $this->post(route('login.store'), [
        'email' => $learner->email,
        'password' => 'secret-password',
    ]);

    $this->get(route('two-factor.challenge'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('auth/TwoFactorChallenge')
            ->where('auth.user', null)
            ->where('read_aloud', null)
            ->missing('progress')
            ->missing('sessions')
            ->missing('recentSessions')
            ->missing('unfinishedSession')
            ->missing('dailyActivity')
            ->missing('todayReview'));
});

it('keeps the landing page free of learning props', function (): void {
    asGuest();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('Welcome')
            ->where('auth.user', null)
            ->missing('progress')
            ->missing('recentSessions'));
});
