# Developer Philosophy

- Prefer simple solutions over clever ones
- Write code that is clear and self-explanatory
- Build with the long term with mind

# UI/UX

- Follow mobile-first approach - interfaces must be fit on any device
- Must be web accessible
- SEO friendly
- Simple yet modern
- Dark mode support
- Always use the semantic shadcn/ui design tokens defined in `resources/css/app.css` (mapped in `@theme inline` for both light and dark themes) instead of hardcoded Tailwind palette colors (`emerald-*`, `amber-*`, `rose-*`, `red-*`, `green-*`, `yellow-*`, `blue-*`, `sky-*`):
    - **Success (green):** `success`, `success-foreground`, `success-border`, `success-muted`
    - **Warning (amber/yellow):** `warning`, `warning-foreground`, `warning-border`, `warning-muted`
    - **Error / Destructive (red):** `destructive`, `destructive-foreground`, `destructive-border`, `destructive-muted`
    - **Information (blue):** `info`, `info-foreground`, `info-border`, `info-muted`
    - **Neutral:** `muted`, `muted-foreground`, `card`, `card-foreground`, `border`
- Prefer the existing semantic component variants rather than ad-hoc utility overrides:
    - `Alert`: `default`, `info`, `success`, `warning`, `error`, `destructive`
    - `Badge`: `default`, `secondary`, `outline`, `ghost`, `link`, `success`, `warning`, `info`, `destructive`
    - `Button`: `default`, `secondary`, `outline`, `ghost`, `link`, `success`, `warning`, `info`, `destructive` (pointer cursor on hover is enforced globally in `app.css` and `buttonVariants`)
    - Toasts (`Sonner`): automatically wired to the semantic tokens above
- Use `ConfirmDialog` (`resources/js/components/ConfirmDialog.vue`, built on `AlertDialog`) for critical, destructive, or irreversible actions (deletes, revocations, disabling important features) instead of native `window.confirm()` or unguarded buttons. Keep routine, reversible actions unblocked.

# Design

- Refer /design folder for spec.md and features.md

# Setup & Configuration

- `SETUP.md` is the home for external-service setup instructions. It currently covers Stripe and Cloudflare Turnstile.
- When an implementation adds or changes an integration, environment variable or required third-party setting, update `SETUP.md` in the same change. Cover what the service does for the app, where to create the credentials, the environment variables, local testing, and what happens when a value is missing.
- Add every new variable to `.env.example` with a short comment. `SETUP.md` holds the full instructions; `.env.example` holds the current values.

# TDD

- Create tests beforehand where ever possible
- Prefer feature tests that go through the route the learner uses; add a unit test for pure logic (enums, support classes, formatting)
- Cover the behaviour at its boundary, not only inside the class that implements it

# Architecture

## Where code goes

- `app/Actions` — every write operation (Laravel Actions Pattern). One class, one job, a `handle()` method.
- `app/Http/Requests` — every validation rule. Never validate inside a controller.
- `app/Http/Controllers` — thin. Take input, call an action or a query, render or respond. Nothing else.
- `app/Queries` — reads that compose more than a single model call: filtering, sorting, pagination, aggregates, multi-table reads.
- `app/Http/Resources` — shaping a model into a payload. This is the only place a payload's shape is decided.
- `app/Support` — stateless helpers shared across the app: projections, shared rules, text formatting. Static or `final readonly`.
- `app/Enums` — any fixed set of values. Never a `TYPE_*` string constant.

## Models

- Keep relations, casts, `#[Scope]` scopes and cheap derivations on the model.
- Derived reads that need only already-loaded relations stay on the model (`counts()`, `needsAttention()`, `isEmpty()`, `sessionDate()`).
- Anything that builds a payload, paginates, filters, sorts or sums across tables belongs in a query class or a resource.

## Rules

- Models never write. No read path (controller, resource, query) may change the database.
- Reads that compose behaviour belong in a query class, not a static model method.
- Payload shape belongs in a resource, not on the model. Do not introduce DTOs — use Resources.
- Fixed value sets belong in an enum, with behaviour as methods (`$type->isTable()`, `$type->sortOrder()`), not as parallel constant arrays and `is*()` helpers.
- When replacing an API, remove the old one and update every call site including tests. Do not leave deprecation aliases.
- Put the legacy/repair side effects of a read in one place in the controller, so every endpoint keeps the same behaviour without the model mutating on read.
- Prefer grouping.
- Use vue best practices - https://vuejs.org/style-guide/rules-strongly-recommended.html
    - Prefer directive shorthands

# Commits

- use conventional commits
- Prefer separate, logically grouped commits that are easy to review and understand
- Each commit should be small enough to understand clearly but substantial enough to represent meaningful functionality or a significant improvement
- Avoid oversized commits that bundle unrelated changes and overly small commits that provide little value
- Aim for a clean, logical commit history that clearly reflects the development process

# Static Analysis & Tests

- After every change to the codebase, you MUST run Rector, Pint, static analysis, and the test suite before considering the task done:
    - For PHP-only changes, at minimum run, in this order:
        1. `composer rector` — applies Rector rules (use `composer rector:check` for a dry run).
        2. `vendor/bin/pint --dirty --format agent` — formats the code Rector just touched.
        3. `composer types:check` — PHPStan.
        4. `php artisan test --compact` — on the narrowest covering tests, then the full suite.
    - `composer test` — runs Pint (lint check), PHPStan (`composer types:check`), and the Pest test suite.
    - For frontend/TypeScript changes, run `npm run check` and `npm run types:check`.
- Fix any failures (including new PHPStan errors introduced by Rector's changes) and re-run until everything passes. Report the results.

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:

- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
    - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.
- After the feature tests pass, ask the user to run the complete suite with `php artisan test --compact`.

=== inertia-vue/core rules ===

# Inertia + Vue

Vue components must have a single root element.

- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

</laravel-boost-guidelines>

# UI Component Focus Behavior

- When changing the internal structure of feedback components (e.g., adding sub-fields like fieldId-add in MistakesTable), always verify and update the focus logic in FeedbackBox.vue to pass the correct target id. Failure to do so causes the box to close immediately on open due to focusout/focus management.
