<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

it('keeps an unverified learner out of the app', function (): void {
    $learner = User::factory()->unverified()->create();
    $this->actingAs($learner);

    $this->get(route('sessions.index'))->assertRedirect(route('verification.notice'));
    $this->get(route('progress.index'))->assertRedirect(route('verification.notice'));
    $this->get(route('settings.index'))->assertRedirect(route('verification.notice'));
});

it('shows the verification notice to an unverified learner', function (): void {
    $learner = User::factory()->unverified()->create();
    $this->actingAs($learner);

    $this->get(route('verification.notice'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->component('auth/VerifyEmail'));
});

it('sends an already verified learner away from the notice', function (): void {
    $this->get(route('verification.notice'))->assertRedirect(route('home'));
});

it('unlocks the app from a signed verification link', function (): void {
    $learner = User::factory()->unverified()->create();
    $this->actingAs($learner);

    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $learner->id,
        'hash' => sha1($learner->email),
    ]);

    $this->get($url)->assertRedirect(route('home').'?verified=1');

    expect($learner->refresh()->hasVerifiedEmail())->toBeTrue();
    $this->get(route('sessions.index'))->assertOk();
});

it('sends a newly verified admin to the admin overview', function (): void {
    $admin = User::factory()->admin()->unverified()->create();
    $this->actingAs($admin);

    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $admin->id,
        'hash' => sha1($admin->email),
    ]);

    $this->get($url)->assertRedirect(route('admin.dashboard'));

    expect($admin->refresh()->hasVerifiedEmail())->toBeTrue();
});

it('fails calmly on a tampered or expired verification link', function (): void {
    $learner = User::factory()->unverified()->create();
    $this->actingAs($learner);

    $this->get(route('verification.verify', [
        'id' => $learner->id,
        'hash' => sha1($learner->email),
    ]))->assertForbidden();

    $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
        'id' => $learner->id,
        'hash' => sha1($learner->email),
    ]);

    $this->get($expired)->assertForbidden();

    expect($learner->refresh()->hasVerifiedEmail())->toBeFalse();
});

it('will not verify another learner from one learner’s link', function (): void {
    $learner = User::factory()->unverified()->create();
    $other = User::factory()->unverified()->create();
    $this->actingAs($learner);

    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $other->id,
        'hash' => sha1($other->email),
    ]);

    $this->get($url)->assertForbidden();

    expect($other->refresh()->hasVerifiedEmail())->toBeFalse();
});

it('resends the verification email and throttles repeats', function (): void {
    Notification::fake();

    $learner = User::factory()->unverified()->create();
    $this->actingAs($learner);

    $this->post(route('verification.send'))->assertRedirect();
    Notification::assertSentTo($learner, VerifyEmail::class);

    $this->post(route('verification.send'))->assertRedirect();
    $this->post(route('verification.send'))->assertTooManyRequests();
});
