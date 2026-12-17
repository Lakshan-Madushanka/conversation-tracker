<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

it('renders a friendly Inertia page for an unavailable server', function (int $status): void {
    $this->withoutVite();
    config(['app.debug' => false]);

    Route::middleware('web')->get('/step-five-unavailable', fn () => abort($status));

    $this->get('/step-five-unavailable')
        ->assertStatus($status)
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('errors/Unavailable')
            ->where('status', $status));
})->with([500, 503]);

it('renders Laravel exception details for server errors when debug is enabled', function (): void {
    $this->withoutVite();
    $this->app['env'] = 'local';
    config(['app.debug' => true]);

    Route::middleware('web')->get('/debug-server-error', function (): never {
        throw new RuntimeException('Debug exception details');
    });

    $this->get('/debug-server-error')
        ->assertStatus(500)
        ->assertSee('Debug exception details')
        ->assertSee('Stack trace');
});

it('keeps the friendly not-found page in local debug mode', function (): void {
    $this->withoutVite();
    $this->app['env'] = 'local';
    config(['app.debug' => true]);

    Route::middleware('web')->get('/debug-missing-page', fn () => abort(404));

    $this->get('/debug-missing-page')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('errors/404'));
});
