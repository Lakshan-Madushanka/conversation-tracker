<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

it('renders a friendly Inertia page for an unavailable server', function (int $status): void {
    $this->withoutVite();

    Route::middleware('web')->get('/step-five-unavailable', fn () => abort($status));

    $this->get('/step-five-unavailable')
        ->assertStatus($status)
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('errors/Unavailable')
            ->where('status', $status));
})->with([500, 503]);
