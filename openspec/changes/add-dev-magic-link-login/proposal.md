# Proposal

## Why

Working on role-specific screens in local development currently means remembering seeded credentials, or creating a matching account by hand before every check. A local-only sign-in link removes that friction while keeping password, two-factor and suspension rules untouched for real sign-ins.

## What Changes

- Add a dev-only dependency, `spatie/laravel-login-link`, which registers a POST "magic" sign-in endpoint that logs a user in and is limited to configured environments and hosts.
- Publish its config for this project: local environment only, the app's local hosts, this app's `User` model via the `web` guard, and redirect to Home after sign-in.
- Add a thin app controller that extends the package controller to:
    - answer 404 outside the local environment,
    - accept only a role from `App\Enums\UserRole` (reject anything else),
    - regenerate the session after the login.
- Show a developer sign-in panel on the login page only in the local environment. The panel uses the existing shadcn `dropdown-menu` component to choose a role.
- When a role is chosen:
    - log in the first existing account with that role, or
    - create a verified account with that role through the existing `UserFactory`, then log it in.
- Cover the behavior with feature tests and document the local-only integration in `SETUP.md`.

No behavior changes for learners or administrators in non-local environments: the package is a `require-dev` dependency, its route is not registered with `--no-dev`, and the app controller refuses non-local requests.

## Capabilities

### New Capabilities

- `dev-sign-in`: local-only developer sign-in from the login page, role selection, and reuse-or-create of an account with the chosen role.

### Modified Capabilities

- None.

## Impact

- **Dependencies**: `spatie/laravel-login-link` in `require-dev`; `config/login-link.php` published.
- **Backend**: new `app/Http/Controllers/Auth/DevLoginLinkController.php`; `AuthenticatedSessionController@create` passes a local-only `dev_login` prop.
- **Frontend**: new developer sign-in panel component rendered by `resources/js/pages/auth/Login.vue`; shared prop type update.
- **Tests**: new feature test covering local/non-local access, role reuse, role creation and invalid roles.
- **Docs**: `SETUP.md` section describing the local-only sign-in and its environment/host guards. No new environment variables.
