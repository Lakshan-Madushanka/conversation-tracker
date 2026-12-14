# Design

## Context

See `proposal.md` for motivation and `specs/dev-sign-in/spec.md` for the behavior contract.

- The login screen is guest-only (`routes/web.php`) and rendered by `AuthenticatedSessionController@create` as the Inertia page `auth/Login`. Shared props come from `HandleInertiaRequests`; page-specific props are passed by the controller.
- `App\Enums\UserRole` is the single source of account roles (`learner`, `admin`) and already carries the display label.
- `UserFactory` provides verified accounts with a default password. Laravel factories run inside `Model::unguarded`, so `User::factory()->create(['role' => 'admin'])` sets the role even though `role` is intentionally not mass-assignable in normal code.
- Sign-in normally completes through `App\Actions\Auth\CompleteSignIn`, which restores accounts, regenerates the session and records the device. Developer sign-in must not reuse it because it would produce device notices and audit noise for throwaway sessions.
- `spatie/laravel-login-link` (v1.6.x, Laravel 13 / PHP 8.3 compatible) registers `POST /laravel-login-link-login` (route name `loginLinkLogin`). It looks up the first user matching `user_attributes`, creates one through the model's factory when none matches, logs them in on the configured guard, and redirects to the configured route. It refuses environments outside `login-link.allowed_environments` and hosts outside `login-link.allowed_hosts`. Its `user_attributes` payload is decoded with `json_decode`, so the client must send a JSON-encoded string.

## Goals / Non-Goals

**Goals:**

- A local-only role picker on the login page that signs in through the Spatie login-link endpoint.
- Reuse an existing account with the chosen role, or create a verified one with that role.
- Keep the endpoint unreachable and invisible outside local development.
- Reuse the project's existing components, conventions and test style.

**Non-Goals:**

- Email delivery, expiring tokens or mailbox verification. The feature is a developer shortcut, not a passwordless flow for learners.
- Changing password, two-factor, suspension or verification rules for regular sign-ins.
- Making roles mass-assignable or changing how roles are stored.

## Decisions

### Use `spatie/laravel-login-link` as a dev-only dependency

The requested `spatie/laravel-magiclink` does not exist on Packagist or GitHub. `spatie/laravel-login-link` is the maintained Spatie package with this exact local-login behavior, Laravel 13 support, environment and host guards, and automatic user creation. Alternatives considered: `cesargb/laravel-magiclink` (real token URLs but no role-aware reuse/create), and a custom signed route (more code to own). The dependency goes in `require-dev`; production installs use `--no-dev`, so the provider and route never exist there.

### Constrain and harden the endpoint with a thin app controller

Configure `login-link.login_link_controller` to `App\Http\Controllers\Auth\DevLoginLinkController`, extending the package controller and:

1. answering 404 when `app()->environment()` is not `local`;
2. rejecting a `role` that is not one of `UserRole::values()` (422);
3. calling the package behavior and then `$request->session()->regenerate()`.

This keeps the package's lookup-or-create logic, adds the app's session hygiene, and avoids a 500 from the package's environment exception on any deployment that still has dev dependencies installed (for example a staging host). Extending the controller is preferred over overriding `getAuthenticatable`, which would duplicate creation logic.

### Keep the published config narrow

`config/login-link.php` keeps `allowed_environments` as `['local']`, `allowed_hosts` as `localhost`, `127.0.0.1`, `*.test` (Laragon serves the app on a `.test` host), `user_model` null (the `web` provider's `App\Models\User`), `automatically_create_missing_users` true and `redirect_route_name` `home`. No new environment variables are introduced.

### Server-driven role list and page-specific prop

`AuthenticatedSessionController@create` passes `dev_login` only in local, built from `UserRole::cases()`:

```php
'dev_login' => app()->environment('local') ? [
    'login_url' => route('loginLinkLogin'),
    'roles' => [... value/label pairs ...],
] : null,
```

This keeps enum labels out of the frontend and means the panel disappears entirely when the environment changes. `route('loginLinkLogin')` is only resolved in the local branch because the route does not exist without the package.

### shadcn dropdown with an Inertia POST

A new `DevSignInPanel.vue` renders below the social buttons, separated by a border and a "Local development only" note. It uses the existing shadcn `DropdownMenu` set: a trigger button labelled "Developer sign in" and one `DropdownMenuItem` per role. Choosing a role posts:

```ts
router.post(props.dev.login_url, {
    user_attributes: JSON.stringify({ role }),
});
```

`user_attributes` is JSON-encoded because the package request decodes it with `json_decode`. Inertia is used rather than a native form so CSRF handling matches the rest of the page; the package's plain redirect causes Inertia to fall back to a full navigation, which is the desired outcome. Selecting a role is the sign-in action; there is no second confirmation step. Keyboard navigation and focus handling come from the dropdown primitives.

### Test through the real route in a simulated local environment

Feature tests set `$this->app['env'] = 'local'` (Laravel's `environment()` and the package both read this) and post to `route('loginLinkLogin')` with a JSON `user_attributes` string. This exercises the package, the app controller, the model factory and the session together, matching the project's preference for boundary tests. The host guard is tested by sending a different `Host` header.

## Risks / Trade-offs

- **Local-only guarantee depends on configuration staying narrow** → the controller returns 404 outside `local`, the package default is `['local']`, and the UI is only mounted from a local-only prop; a review of `config/login-link.php` is part of the change.
- **Developer sign-in bypasses password, two-factor and suspension checks** → acceptable because the endpoint is local-only and host-guarded; the app controller refuses anything outside local, and no learner-facing flow changes.
- **Session fixation** → the package logs in without regenerating the session; the app controller regenerates immediately after.
- **First matching account is database-order dependent** → the spec only requires an existing account with the role, not a specific one; accounts with the same role are interchangeable for development.
- **`user_attributes` must be a JSON string** → the panel encodes explicitly; an array would raise a type error in the package request.
- **Dev-created accounts are real rows** → they are verified factory accounts (random name/email) and can be deleted like any other local account; production data is untouched.

## Migration Plan

1. `composer require --dev spatie/laravel-login-link` and publish `config/login-link.php`; commit the config and lock file.
2. Deploy normally; production (`composer install --no-dev`) installs no provider, route or UI.
3. Rollback is removing the dependency, config, controller and panel; no schema or data migration is involved.

## Open Questions

None.
