<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\DevLoginLinkController;

return [
    /*
     * A developer sign-in link exists for local work only. Every other
     * environment refuses it, so a deployed copy can never be entered
     * through it.
     */
    'allowed_environments' => ['local'],

    /*
     * The local hosts Laragon and `php artisan serve` use. A request from
     * any other host is refused even in a local environment.
     */
    'allowed_hosts' => [
        'localhost',
        '127.0.0.1',
        '*.test',
    ],

    /*
     * A role with no account yet creates one through the user factory, so a
     * developer can reach a screen without seeding it first.
     */
    'automatically_create_missing_users' => true,

    /*
     * Null means the model behind the `web` guard in config/auth.php.
     */
    'user_model' => null,

    /*
     * A developer signs in to reach the app, not a page they last asked for.
     */
    'redirect_route_name' => 'home',

    /*
     * The app controller refuses non-local requests and unsupported roles,
     * then regenerates the session after the package signs the account in.
     */
    'login_link_controller' => DevLoginLinkController::class,

    /*
     * The developer sign-in panel posts from the login page, which is part
     * of the web group.
     */
    'middleware' => ['web'],
];
