<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the landing page to a guest', function (): void {
    asGuest();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->component('Welcome'));
});

it('shows Home to a signed-in verified learner', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->component('Home'));
});

it('sends a signed-in unverified learner to the verification notice', function (): void {
    $this->actingAs(User::factory()->unverified()->create());

    $this->get(route('home'))->assertRedirect(route('verification.notice'));
});
