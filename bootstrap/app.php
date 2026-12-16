<?php

declare(strict_types=1);

use App\Http\Controllers\DatabaseBackupController;
use App\Http\Controllers\ExportController;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsurePremiumAccess;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Support\LandingPage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            AddSecurityHeaders::class,
        ]);

        // Guests are sent to sign in and returned to the address they asked
        // for; a signed-in learner who opens a guest screen goes Home, and an
        // admin goes to the overview.
        $middleware->redirectGuestsTo(fn (): string => route('login'));
        $middleware->redirectUsersTo(function (Request $request): string {
            $user = $request->user();

            return $user instanceof User ? LandingPage::defaultFor($user) : route('home');
        });

        // The whole-database backup is an admin tool, so every route that
        // reaches it carries this alias rather than its own inline check.
        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'premium' => EnsurePremiumAccess::class,
        ]);

        // Stripe posts to the webhook without a session or a CSRF token; its
        // signature is the authentication for that address.
        $middleware->validateCsrfTokens(except: [
            'stripe/*',
        ]);

        // The export screen reads these markers itself to learn that a file
        // really arrived, so they must reach the browser unencrypted.
        $middleware->encryptCookies(except: [
            ExportController::DONE_COOKIE,
            DatabaseBackupController::DONE_COOKIE,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
