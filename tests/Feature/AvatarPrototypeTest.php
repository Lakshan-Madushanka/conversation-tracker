<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('refuses the avatar prototype outside the local environment', function (): void {
    $this->get(route('dev.avatar'))->assertNotFound();
});

it('renders the avatar prototype for a verified learner locally', function (): void {
    $this->app['env'] = 'local';

    $this->get(route('dev.avatar'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('dev/AvatarPrototype'));
});

it('sends an unverified learner to the verification notice locally', function (): void {
    $this->app['env'] = 'local';

    $this->actingAs(User::factory()->unverified()->create());

    $this->get(route('dev.avatar'))
        ->assertRedirect(route('verification.notice'));
});
