# Tasks

## 1. Dependency and package configuration

- [x] 1.1 Install `spatie/laravel-login-link` with `composer require --dev spatie/laravel-login-link` and verify `php artisan route:list --name=loginLinkLogin` lists the POST endpoint locally.
- [x] 1.2 Publish `config/login-link.php`, set `allowed_environments` to `['local']`, `allowed_hosts` to `localhost`, `127.0.0.1`, `*.test`, `automatically_create_missing_users` to `true`, `redirect_route_name` to `home`, and verify `php artisan config:show login-link` shows those values.

## 2. Backend behavior

- [x] 2.1 Write `tests/Feature/DevLoginTest.php` first, covering existing-role reuse, missing-role creation, unsupported-role rejection, non-local 404, non-local login page without the developer prop, allowed-host success, refused foreign host, redirect to Home and a changed session id; verify the tests fail for the missing behavior.
- [x] 2.2 Add `App\Http\Controllers\Auth\DevLoginLinkController` extending the package controller (404 outside local, reject roles outside `UserRole::values()`, regenerate the session after the login), point `login-link.login_link_controller` at it, and verify the feature tests from 2.1 pass with `php artisan test --compact tests/Feature/DevLoginTest.php`.
- [x] 2.3 Pass a local-only `dev_login` prop (login URL plus role values and labels from `UserRole::cases()`) from `AuthenticatedSessionController@create`, and verify the prop is present locally and absent elsewhere through the feature tests, plus `composer types:check`.

## 3. Login page panel

- [x] 3.1 Add `resources/js/components/DevSignInPanel.vue` using the shadcn `dropdown-menu` primitives: a "Developer sign in" trigger, one item per role, and an Inertia POST of `user_attributes` as a JSON string to the provided login URL; render it from `resources/js/pages/auth/Login.vue` only when the prop is present, and verify with `npm run check` and `npm run types:check`.
- [x] 3.2 Update the login page prop typing for `dev_login` and verify `npm run types:check` passes with no `any` fallback.
- [ ] 3.3 Run the app locally and sign in once as each role through the dropdown; confirm an existing account is reused, a missing role is created and signed in, and the panel is keyboard operable and fits mobile widths.

## 4. Documentation

- [x] 4.1 Add a "Developer sign-in" section to `SETUP.md` covering what the feature does, that it works only with `APP_ENV=local` on the allowed hosts, and that it adds no environment variables; verify the instructions by following them in a local checkout.
- [x] 4.2 Confirm `.env.example` needs no new entries and state that in the `SETUP.md` section.

## 5. Integration verification

- [x] 5.1 Run `composer rector`, `vendor/bin/pint --dirty --format agent`, `composer types:check` and `php artisan test --compact`; fix any failures, including PHPStan errors introduced by Rector.
- [x] 5.2 Run `npm run check` and `npm run types:check` after the final frontend edit and fix any failures.

## Workflow follow-up

- Archive the change after review and after the full suite passes.
