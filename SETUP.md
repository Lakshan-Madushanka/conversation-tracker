# Setup

This file documents the external services the app needs credentials for. It currently covers the ones that need account and dashboard setup: Cloudflare Turnstile, Stripe, the AI providers and the on-device model AI Mode downloads. Each section covers the dashboard work, the environment variables, how to test locally, and what the app does when a value is missing.

`.env.example` lists every variable with a short note; this file explains how to obtain the values. Google sign-in, outgoing mail and S3 backups also read credentials from `.env`; they are optional for local work and are described inline there.

For the app's custom Artisan commands and scheduled tasks (what runs when, and how to run it by hand), see [OPERATIONS.md](OPERATIONS.md).

## Services at a glance

| Service              | Used for                                        | Environment variables                                                                     |
| -------------------- | ----------------------------------------------- | ----------------------------------------------------------------------------------------- |
| Cloudflare Turnstile | Bot protection on the public auth forms         | `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`                                              |
| Stripe (Cashier)     | Premium plans, Checkout, subscription webhooks  | `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` (optional legacy `STRIPE_PRICE_*`) |
| OpenAI / Gemini      | Metered AI answers through the AI gateway       | `OPENAI_API_KEY`, `GEMINI_API_KEY`                                                        |
| Hugging Face Hub     | The Whisper model a learner's browser downloads | `VITE_WHISPER_MODEL` (optional)                                                           |

## Before you start

```bash
cp .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run dev
```

Set `APP_URL` to the address you open the app at. Stripe redirects and webhook URLs are built from it.

## Cloudflare Turnstile

Turnstile guards the login, registration, forgot-password and reset-password forms.

- The widget is `resources/js/components/TurnstileWidget.vue`.
- The public site key is shared with Inertia as `turnstile.site_key`; the widget is hidden when it is empty.
- The server check is `App\Support\Turnstile`, used by `App\Http\Requests\Concerns\VerifiesTurnstile`.
- The secret key never leaves the server.

### 1. Create the widget

1. Open the [Cloudflare dashboard](https://dash.cloudflare.com/) and go to **Turnstile**.
2. Choose **Add widget** (Cloudflare may call it "Add site").
3. Give it a clear name, for example "Spoken English Companion".
4. Add the production hostname only, for example `app.example.com`. Leave `localhost` out of the production widget.
5. Keep the widget mode as **Managed**.
6. Choose the region. It cannot be changed after the widget is created.
7. Copy the **Site Key** and **Secret Key**.

Use a separate widget for staging and production when possible.

### 2. Add the keys

```ini
TURNSTILE_SITE_KEY=your-site-key
TURNSTILE_SECRET_KEY=your-secret-key
```

Then clear the cached configuration:

```bash
php artisan config:clear
```

### 3. Test locally

The cleanest local setup is to leave both keys empty. The app skips the challenge in `local` and `testing`, so the widget is not shown at all.

If you want to exercise the widget locally, use Cloudflare's official test keys. They work on any hostname, including `localhost`:

```ini
TURNSTILE_SITE_KEY=1x00000000000000000000AA
TURNSTILE_SECRET_KEY=1x0000000000000000000000000000000AA
```

| Test site key              | Test secret key                       | Result                          |
| -------------------------- | ------------------------------------- | ------------------------------- |
| `1x00000000000000000000AA` | `1x0000000000000000000000000000000AA` | Always passes                   |
| `2x00000000000000000000AB` | `2x0000000000000000000000000000000AA` | Always fails                    |
| `3x00000000000000000000FF` | `1x0000000000000000000000000000000AA` | Forces an interactive challenge |

See [Cloudflare's testing guide](https://developers.cloudflare.com/turnstile/troubleshooting/testing/) for the full list. Never use test keys in production.

### Behaviour when the keys are missing

| Environment           | Secret key | Result                                              |
| --------------------- | ---------- | --------------------------------------------------- |
| `local`, `testing`    | empty      | Challenge skipped; auth forms work without a widget |
| `local`, `testing`    | set        | Challenge verified normally                         |
| Any other environment | empty      | Fails closed: auth submissions are rejected         |
| Any other environment | set        | Challenge verified normally                         |

The app sends the token, secret and visitor IP to `https://challenges.cloudflare.com/turnstile/v0/siteverify`, with a 3 second connect timeout and a 5 second request timeout. A failed request is rejected and logged rather than allowed through.

### Troubleshooting

- **No widget on the auth pages**: `TURNSTILE_SITE_KEY` is empty, or the config cache still holds the old value. Run `php artisan config:clear`.
- **"We could not check that you are human"** in production: the secret is missing or wrong, the hostname is not allowed on the widget, the token is older than 5 minutes, or the token was already used. Turnstile tokens are single-use.
- **Works locally but not in production**: the production build has no secret and is failing closed on purpose. Set both keys in the production environment.

## Stripe

Stripe (through Laravel Cashier) powers the Premium plans, the card-free trial, Checkout, plan changes, cancellation and resume.

- Plans, prices, credits and selling points live in the database (`subscription_plans` and `plan_features`) and are managed on `/admin/plans`. Migrations seed Starter, Plus and Pro **deactivated**, so Premium stays closed until an admin turns a plan on.
- The app manages each plan's Stripe product and monthly USD price: creating a plan creates both, editing the name or description updates the product, changing the amount creates a new price, and deleting a subscriber-free plan archives its prices and product. Every price a plan has been sold at stays linked to it, so old-price subscribers and invoices keep resolving to the plan.
- Checkout is `App\Actions\Billing\StartCheckout` through `App\Support\StripeBilling`.
- The webhook endpoint is `POST /stripe/webhook` handled by `App\Http\Controllers\StripeWebhookController`.

A plan price change moves renewing subscribers to the new Stripe price through the queued `App\Jobs\MovePlanSubscribersToCurrentPrice` job. Run the queue worker (`php artisan queue:work`) and the scheduler (see [OPERATIONS.md](OPERATIONS.md)) so those moves run; without them subscribers stay on the old price and the Plans screen keeps showing them as pending. Old prices are archived only after the last renewing subscriber moves. The scheduled `plans:sync-pending-prices` command re-queues pending moves every five minutes, while a plan marked failed waits for an admin's **Retry sync**.

All amounts are in USD, and the app creates monthly USD prices. Keep the Stripe account consistent with USD, because the app formats the plan amounts itself.

### 1. Get API keys

Use **test mode** while developing.

1. Open the [Stripe dashboard](https://dashboard.stripe.com/) and switch test mode on.
2. Go to **Developers → API keys**.
3. Copy the **Publishable key** and **Secret key**.

```ini
STRIPE_KEY=pk_test_...
STRIPE_SECRET=sk_test_...
```

### 2. Products and prices

The app manages Stripe products and prices for you — there is no need to create them in the Stripe dashboard. Each plan on `/admin/plans` maps to one Stripe product and one active monthly recurring price in USD (`billing.currency`). Creating a plan creates both; renaming it or changing its description updates the product; changing its monthly amount creates a new price; deleting a subscriber-free plan archives its prices and product. Past prices stay linked to the plan so old subscribers and invoices remain attributed.

On a fresh install leave `STRIPE_PRICE_STARTER`, `STRIPE_PRICE_PLUS` and `STRIPE_PRICE_PRO` blank. The seeded Starter, Plus and Pro plans start deactivated without Stripe IDs; save each plan on `/admin/plans` to provision its Stripe product and price before activating it. A plan without a Stripe price is treated as unavailable: it stays visible to learners but checkout is disabled.

Those three variables are optional legacy seed values. If your Stripe account already has prices you want to reuse, set them **before the first `php artisan migrate`**; the seed migration stores them as the plans' initial price pointers. On the first save of each plan the app adopts the existing price and its product when the price is active, monthly, USD and matches the plan's amount; otherwise it creates a compatible new price and keeps the old price linked. After the first migration these variables are never read again.

```ini
STRIPE_PRICE_STARTER=
STRIPE_PRICE_PLUS=
STRIPE_PRICE_PRO=
```

A plan can only be edited while no subscriber renews within the next seven days, and its displayed amount is always set on the admin Plans screen.

The trial is a local, card-free trial managed by the app, so no Stripe trial settings are needed.

### 3. Create the webhook endpoint

The URL is:

```text
{APP_URL}/stripe/webhook
```

The route is CSRF-exempt in `bootstrap/app.php` and Cashier verifies Stripe's signature. The controller also records each event ID in `processed_webhook_events`, so a replayed delivery is acknowledged but changes nothing.

In production, go to **Developers → Webhooks → Add endpoint** and subscribe it to these events:

```text
customer.subscription.created
customer.subscription.updated
customer.subscription.deleted
customer.updated
customer.deleted
payment_method.automatically_updated
invoice.payment_action_required
invoice.payment_succeeded
invoice.payment_failed
invoice.upcoming
```

`invoice.payment_succeeded` records subscription payments and grants the credits for the paid plan period. Keep it enabled for subscriber credit balances to stay current.

`invoice.payment_failed` sends the payment-failure notification. `invoice.upcoming` applies a scheduled downgrade before the next invoice is finalised. Those two are handled by this app rather than by Cashier's defaults, so they must be added explicitly.

Copy the endpoint's **Signing secret** (`whsec_...`) into `.env`:

```ini
STRIPE_WEBHOOK_SECRET=whsec_...
```

Then reload the config:

```bash
php artisan config:clear
```

You can let Cashier create the endpoint instead:

```bash
php artisan cashier:webhook --url="https://app.example.com/stripe/webhook"
```

That command only subscribes to Cashier's built-in events. Add `invoice.payment_failed` and `invoice.upcoming` in the Stripe dashboard afterwards.

### 4. Receive webhooks locally

Install the [Stripe CLI](https://docs.stripe.com/stripe-cli), then run:

```bash
stripe login
stripe listen --all-snapshot --forward-to http://127.0.0.1:8000/stripe/webhook
```

The listener prints a session signing secret (`whsec_...`). Put it in `.env` as `STRIPE_WEBHOOK_SECRET` and run `php artisan config:clear`. Keep the listener running while you test. The CLI forwards all events, regardless of which events the production endpoint subscribes to.

Send a test event with:

```bash
stripe trigger invoice.payment_succeeded
```

### 5. Test a payment

- Use test card `4242 4242 4242 4242` with any future expiry date, any three-digit CVC and any postal code.
- Use `4000 0025 0000 3155` when you need a payment that requires 3-D Secure. Cashier's `/stripe/payment/{id}` route is there for the incomplete-payment flow.
- See [Stripe's test cards](https://docs.stripe.com/testing#cards) for more cases.

### 6. Billing notifications

Every billing event is emailed and recorded as an in-app notice (see the notification section of [F17](design/features/feature-F17-Premium.md)), so the mailer in `.env` is part of the Stripe setup: `MAIL_MAILER=log` is enough locally, where each notice lands in `storage/logs/laravel.log`, and a real transport with a verified sending domain is needed in production. Notifications are queued **after** the database transaction commits, which means they need the same `php artisan queue:work` worker as the subscriber price moves — except the day-5 trial notice and the administrator plan-price-sync failure alert, which are sent during the run that produces them so a stalled queue cannot lose them. A learner who never sees an email still sees the same notice in `/notifications`.

### Behaviour when configuration is missing

- **A plan has no Stripe price**: the plan is shown as unavailable and checkout is refused. Saving it on `/admin/plans` provisions its Stripe product and price.
- **Missing legacy `STRIPE_PRICE_*`**: no effect on a fresh install; the seeded plans simply have no Stripe price until saved on `/admin/plans`.
- **Missing `STRIPE_KEY` or `STRIPE_SECRET`**: a configured plan still looks available, but the request to Stripe fails. Admin plan create, edit and delete requests show an error and save nothing. Set both before offering checkout or managing plans.
- **Missing `STRIPE_WEBHOOK_SECRET`**: Cashier skips signature verification, so the webhook endpoint accepts unsigned requests. Always set it in production.
- **Wrong `STRIPE_WEBHOOK_SECRET`**: Stripe receives a 403 and retries. Subscriptions and the local trial mirror stay out of date until it is fixed.
- **Webhook endpoint not reachable**: plan changes, cancellations and payment results made in Stripe are not reflected locally. Cashier syncs subscription state from webhooks.

### Going live checklist

- [ ] Switch the Stripe dashboard to live mode and use live API keys.
- [ ] Save each seeded plan on `/admin/plans` (or create new plans) to create the live Stripe products and prices before activating it; only set optional legacy `STRIPE_PRICE_*` first if reusing existing live prices.
- [ ] Create the live webhook endpoint with all events listed above and set its signing secret.
- [ ] Set `APP_URL` to the real HTTPS address.
- [ ] Set the real Turnstile keys and restrict the widget to the production hostname.
- [ ] Point `MAIL_*` at a real transport with a verified sending domain so billing notifications leave the server, and keep a queue worker running (see [OPERATIONS.md](OPERATIONS.md)).
- [ ] Run `php artisan config:cache` (or the project's deploy command) after the production environment is set.

## AI providers

Premium AI features run through `App\Support\AiGateway`, which talks to providers with the Laravel AI SDK (`laravel/ai`). Every call is metered against the learner's credit ledger, so two things must line up: the provider key in `.env` and a priced model row in the database.

- Each AI feature points at a provider+model pair through the `feature_ai_settings` table, configured by an admin at **Admin → AI settings** (`/admin/ai-settings`) together with the `max_tokens` bound and optional temperature.
- The gateway resolves the pair to the newest active `ai_models` row (`is_active`, `effective_from <= now`). Its `provider` and `model` values are passed to the SDK, and `input_rate` / `output_rate` (USD per million tokens) decide what the call costs.
- Pricing is historical: a rate change inserts a new row with a later `effective_from`, so past usage keeps the rate that was in force. Every admin change is written to `audit_logs`.

### 1. Get an API key

- **OpenAI**: create a key at <https://platform.openai.com/api-keys>.
- **Google Gemini**: create a key at <https://aistudio.google.com/apikey>.

Only configure the providers you actually price in `ai_models`.

### 2. Set the environment variables

```dotenv
OPENAI_API_KEY=sk-...
GEMINI_API_KEY=...
```

Run `php artisan config:clear` after changing them.

### 3. Keep prices current with the pricing sync

`php artisan ai:sync-pricing` runs daily at 04:10 (see `routes/console.php`) and reads the OpenAI and Google provider catalogs from <https://models.dev/experimental/v2.0/providers/>. The Gemini SDK provider maps to models.dev's `google` catalog. Only models with text input/output and published input/output prices are considered. No models.dev account, credential or environment variable is needed.

- Rates are USD per million tokens. Input and output use `cost.text.input.price` and `cost.text.output.price`; cached input uses `cost.text.input.cache.read` when published.
- The sync inserts a new `ai_models` row only when an input, output or cached-input rate actually changed; identical prices are a no-op.
- A change larger than the jump guard (`config('billing.pricing_sync.jump_threshold')`, default 50%) or a rise from zero is **blocked**: nothing is written, the run logs a warning and mails a `PricingSyncAlert` to every admin-role user. An admin reviews it on the AI settings screen and, if the new price is correct, applies it there with **New rate**.
- If either provider catalog is missing, malformed or unreachable, the whole run fails (logged, audited, admins mailed) without changing rates. Pairs an admin retired are never resurrected by the sync.
- To apply a price deliberately, insert the rate directly on the admin screen.

### 4. Test locally

Feature tests fake the agent (`MeteredAgent::fake()`) and the models.dev HTTP responses, so the suite needs neither provider keys nor network access. In `local`, the database seeder creates a priced `ai_models` row and one `feature_ai_settings` row per AI feature, so the gateway works out of the box. For a real smoke test, set a provider key and run a premium feature that calls the gateway; the response, cost and credit draw land in the `usage` table.

### Add a model from the provider catalog

The **Add model** dialog loads searchable text models and their published token prices from <https://models.dev/experimental/v2.0/providers/>. The server fetches the catalog for the selected provider; this service needs no account, credential or environment variable. Feature tests fake the catalog request, so local test runs do not need network access.

If a provider catalog is missing or unreachable, the dialog displays an error and does not add a model. No separate local setup is required.

### Behaviour when configuration is missing

- **No `feature_ai_settings` row for a feature**: the gateway refuses the call ("No AI model is configured for the … feature yet.") — nothing is charged.
- **Configured pair has no active `ai_models` row**: the gateway refuses the call ("The configured AI model has no active price.") — nothing is charged.
- **Missing provider key for the active model row**: the provider request fails, the exception propagates, and no usage row is written. The learner keeps their credits.

## On-device speech for AI Mode

AI Mode takes a spoken answer with Whisper running in the learner's own browser. Nothing is sent to the server: the recording is resampled to 16 kHz on the page, read by the model inside a Web Worker, and only the resulting words reach the answer field and the database. Transcription spends no credits, and the model is fetched once per browser and cached there.

### 1. Choose the model

The model files come from the Hugging Face Hub, so no account or key is needed — only outbound access to `huggingface.co` from the learner's browser. The default is the smallest English-only model that keeps up with a fluent answer:

```dotenv
# Blank uses Xenova/whisper-base.en (~100 MB, downloaded once by the browser).
VITE_WHISPER_MODEL=
```

English-only variants are the ones this app needs, so `Xenova/whisper-tiny.en` is the smaller option and a self-hosted or mirrored model id works too when a host cannot reach the CDN. Because the value is baked into the bundle, restart `npm run dev` or run `npm run build` after changing it.

### 2. Test locally

Sign in as a Premium learner and open a session in AI Mode. The record control on an answer appears only there; the first press downloads the model and shows progress, and later presses reuse it. The transcript joins what was already typed, and leaving the editor gives the model back.

Microphone access needs a secure context, so use `http://localhost` rather than a LAN address.

### Behaviour when configuration is missing

- **Blank or unset `VITE_WHISPER_MODEL`**: the bundled default model is used. Nothing else changes.
- **The Hub is unreachable**: the download fails and the answer stays where it was, with the failure said plainly. Typing the answer still works, and no credits are spent.
- **The microphone is refused or unsupported**: the recorder explains what to do instead of failing quietly, and the rest of AI Mode is unaffected.

## Finance reporting

The finance screens report on money and AI cost from the local ledgers, not from a live Stripe call. Every amount is integer USD cents; credits are decimal strings kept apart from money so no float is ever involved. There is no environment variable and no switch for this feature.

- `financial_transactions` is the append-only money ledger: subscription payments, top-ups, refunds, disputes, Stripe fees and manual adjustments. Rows are written by the Stripe webhook and the reconciliation run; a unique `(type, stripe_ref)` stops a replayed event from counting a payment twice. Learners never see this table directly.
- `usage` and `credit_grants` hold what an AI call cost and what credits moved, so the report can separate paid use from trial use.
- Two commands keep the report current. Both are registered in `routes/console.php` and must run from the server's cron (`php artisan schedule:run` every minute):
    - `php artisan finance:aggregate` runs daily at 00:20. It rebuilds the report rows for the chosen date (yesterday by default) from the ledger, usage and grants. A late webhook is picked up by re-running the date, never by editing an aggregate.
    - `php artisan finance:reconcile` runs daily at 05:10. It asks Stripe for the day's balance transactions, records the fees Stripe charged, and compares the day's income, fees and refunds with the ledger. A mismatch notifies every admin through `ReconciliationAlert`; it does not rewrite history.
- Pass `--date=YYYY-MM-DD` when back-filling after an outage: `php artisan finance:aggregate --date=2026-12-01` and `php artisan finance:reconcile --date=2026-12-01`.
- The admin screens read the aggregate: `/admin/finance` (income, outcome, net, the trend and subscriptions), `/admin/finance/margin` (plan, feature, model and provider margin), `/admin/finance/credit-health` (granted, drawn, expired, live balance, top-up revenue and the manual adjustment form) and `/admin/finance/risk` (negative-margin learners and use spikes). The transaction and daily statement can be downloaded as CSV from the same area. Each view and download is written to the audit log.
- A learner sees only their own credits and payments at `/settings/billing`. Another learner's grants, use and payments never appear.
- A manual adjustment needs a learner email, a non-zero signed credit amount and a reason. It writes a `CreditGrant` of type `adjustment` and an audit row; nothing is edited in place.

### Behaviour when configuration is missing

- **Missing or wrong Stripe key**: reconciliation cannot read Stripe. It logs the failure and alerts the admins; the report keeps the last figures it had. Fix the key and re-run the date.
- **Aggregate not yet run for a day**: the screen reads zero for that day rather than inventing a figure from the raw tables. Run `finance:aggregate` for the date.
- **No AI rates configured**: AI cost reads zero and the margin looks better than it is. Configure the rates under **Admin → AI settings**.

## Audit log

The append-only audit trail is built on `spatie/laravel-activitylog`. It needs no credentials, no worker and no queue: rows are written in the same transaction as the action they describe.

- `config/activitylog.php` points `activity_model` at `App\Models\AuditLog`, which stores rows on the existing `audit_logs` table and adds the `actor_type` (`user`, `admin`, `system`, `stripe`) the package cannot express.
- Every row is written through `App\Actions\Audit\RecordAudit`. The model and a guarded query builder refuse update and delete, so a row is append-only in code.
- The trail records billing and subscription events, agreement acceptance, credit grants, expiry and manual adjustment (with the reason), admin settings, model and pricing changes, admin sign-ins, finance report views, CSV exports, role changes and processed webhook IDs.
- Deleting an account removes the person, not the money or the trail. `financial_transactions` keeps its row and nulls `user_id`; credit grants and usage are removed with the account; audit rows keep their causer id but resolve to no name, because the trail is never rewritten. The financial and audit rows are retained for `billing.retention_years` (seven years).
- The package's `activitylog:clean` command is **not scheduled**. `clean_after_days` is `2555` (seven years) to mirror `billing.retention_years`, so a deliberate manual prune cannot quietly use the package's one-year default. Pruning stays a deliberate operation, not a cron job.
- There is no environment variable for this feature and no switch to turn logging off. A missing audit row is treated as a bug.
- In production, give the app's database user no `UPDATE` or `DELETE` rights on `audit_logs`. The code guards stop Eloquent writes; only database privileges stop raw SQL.

## Developer sign-in

A local shortcut past the sign-in form. The login page shows a **Developer sign in** dropdown with five verified learner accounts and five verified admin accounts. Choose a specific account; the first seeded learner account is preselected by default. Existing local accounts are also listed, and choosing one signs in that exact account.

- Built on `spatie/laravel-login-link`, installed as a development dependency. Production installs (`composer install --no-dev`) leave it out.
- `config/login-link.php` allows the endpoint only when `APP_ENV=local`, and only from the hosts `localhost`, `127.0.0.1` or a `*.test` Laragon host. Any other environment or host answers 404.
- `Database\Seeders\DeveloperAccountsSeeder` creates five verified accounts for each role when the local database is seeded. Running it again does not duplicate those accounts.
- `App\Http\Controllers\Auth\DevLoginLinkController` narrows the package further: unsupported roles and account/role mismatches are refused with 422, and the session is regenerated once the sign-in succeeds.
- The panel appears only when `AuthenticatedSessionController@create` passes the `dev_login` prop, which it does only in the local environment.

### Test locally

1. Install development dependencies with `composer install`.
2. Serve the app with `APP_ENV=local` (`php artisan serve` or your Laragon `.test` address).
3. Open `/login` and choose an account under **Developer sign in**. The first learner is selected by default; choosing any entry signs in as that account.

### Behaviour when configuration is missing

- **Not local, or not an allowed host**: the endpoint answers 404 and the login page shows no panel.
- **Package missing** (`composer install --no-dev`): the endpoint does not exist. Run a normal `composer install` to develop.
- **Local developer accounts are missing**: run `php artisan db:seed` while `APP_ENV=local`; the seeder adds five verified accounts for each role and is safe to rerun.
- **No environment variables**: the feature reads `APP_ENV` and the shared `APP_URL` only, so `.env.example` and the table above are unchanged.

## Keeping this file current

When an implementation adds or changes a service, credential, dashboard setting or other configuration that the app needs to function, update this file in the same change. Include the new environment variables, where to get them, how to test locally, and what happens when they are missing. Add the variable to `.env.example` too.
