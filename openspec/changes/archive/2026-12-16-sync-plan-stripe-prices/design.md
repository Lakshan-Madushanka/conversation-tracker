# Design

## Context

See `proposal.md` for motivation and `specs/` for the required behaviour.

Current state that shapes the design:

- `subscription_plans` holds the catalogue, with a manually entered `stripe_price_id` (seeded from `STRIPE_PRICE_*`). Admin edits only touch local rows.
- Stripe is accessed through Cashier 16.12 / stripe-php 21.3. `StripeBilling` is the single mockable gateway for learner money flows; the database queue (`jobs` table, `QUEUE_CONNECTION=database`) and scheduler (`routes/console.php`) are already in use.
- Many reads assume one price per plan (`subscriptions.stripe_price = subscription_plans.stripe_price_id`): `PlanCatalogue`, `AdminSubscribers`, `SubscribersOverview`, `SubscriberDetail`, `FinanceOverview`, `SnapshotSubscriptionMetrics`, `AggregateDailyFinancials`, plus `SubscriptionPlan::forStripePriceId` used by `User::currentPlan`, `GrantInvoiceCredits` and `RecordInvoicePayment`.
- Stripe prices are immutable for amount and archiving is irreversible. Cashier's `Subscription::swap()` updates Stripe, then synchronously writes the local subscription row and clears `ends_at`; it refuses incomplete subscriptions.
- `ApplyPendingPlan` applies scheduled downgrades at `invoice.upcoming` with a no-proration swap. That flow must keep working for old and new prices alike.

## Goals / Non-Goals

**Goals:**

- One-way sync from the local catalogue to Stripe products and prices, with no admin-pasted price IDs.
- Every Stripe price a plan has ever had stays linked to it, so all existing lookups and reports remain correct.
- Renewing subscribers move to a changed price with no charge or credit in the current period, through an automatic, idempotent background job with backoff, a manual Retry sync control, and a scheduled safety sweep.

**Non-Goals:**

- Making Stripe the source of truth or importing dashboard price edits back into the catalogue.
- Syncing features, credits, credit value, tagline or sort order to Stripe.
- Stripe Subscription Schedules, annual/other intervals, other currencies, or changing the interval of an existing plan.
- Moving subscribers who will not renew (canceled at period end, ended, incomplete) or trial-only accounts.
- Retrying a failed move forever without an admin; fixing the pre-existing limitation that snapshots recompute past months from current subscription rows.

## Decisions

### 1. New `StripeCatalogue` gateway; `StripeBilling` stays for learner flows

`App\Support\StripeCatalogue` mirrors the existing gateway pattern (`Cashier::stripe()` like `StripeBalance`) and is mocked in tests. Methods: `createProduct`, `updateProduct`, `findPrice`, `createPrice`, `archivePrice`, `archiveProduct`, `moveSubscriptionToPrice`. Product/price metadata carries the plan slug and id; currency comes from `config('billing.currency')` and interval is fixed `month`. Creates pass Stripe idempotency keys (product keyed per plan; price keyed per plan, amount and previous price id so a same-day revert never returns an archived price).

`moveSubscriptionToPrice(Subscription $subscription, string $priceId)` takes a subscription row and hard-codes `proration_behavior: 'none'`. Keeping catalogue calls out of `StripeBilling` avoids breaking every existing learner-flow test that mocks `StripeBilling`.

### 2. Price ledger, with `stripe_price_id` kept as the current pointer

New table `subscription_plan_prices`: `subscription_plan_id` (cascade delete), unique `stripe_price_id`, `amount_cents`, `currency` (`usd`), `interval` (`month`), `archived_at` nullable, timestamps. `subscription_plans` gains `stripe_product_id`, `stripe_sync_failed_at` and `stripe_sync_error`. The migration backfills one ledger row for each existing non-null price ID with `amount_cents = price_cents`. Actions also upsert the old pointer before repointing, so history cannot be missed.

`archived_at` means "superseded and no renewing subscriber remains". A non-current, unarchived row is pending work; this doubles as the sync-state source. `SubscriptionPlan` gains `prices()`, `stripePriceIds()` and `pendingPriceIds()`; `forStripePriceId()` matches the pointer or a ledger row. `amount_cents` on the ledger row is what MRR and finance use.

Alternative considered: keeping only `stripe_price_id` and storing history as JSON. Rejected because raw SQL in the subscriber directory and finance joins need a queryable relation, and MRR needs each price's own amount.

### 3. One lookup for list, map and raw-SQL uses

`App\Queries\PlanPriceLookup`: `priceIdsForPlan`, `priceIdsForSlug`, `allPriceIds`, `plansByPrice`, `amountsByPrice`, `mrrCents`, and a binding-free derived-table SQL constant mapping every ledger/current price ID to plan slug and name. Applied as follows:

- `PlanCatalogue::subscriberQuery` uses `whereIn('stripe_price', $plan->stripePriceIds())`, fixing counts, the edit lock and deactivate/delete guards.
- `AdminSubscribers`: plan and "no plan" filters use the lookup lists (empty list guarded); `applySelect` reads plan slug/name from the derived table inside the same SQL statement, preserving binding order and the query-count guard.
- `SubscribersOverview::planBreakdown` uses `whereIn` over all plan price IDs.
- `SubscriberDetail` returns a `plansByPrice` map from the lookup; `SubscriberDetailResource` consumes it.
- `FinanceOverview` and `SnapshotSubscriptionMetrics` compute MRR with `mrrCents()` (each subscription's price amount); `AggregateDailyFinancials` attributes usage through `plansByPrice`.
- `User::currentPlan`, `GrantInvoiceCredits`, `RecordInvoicePayment` need no edits once `forStripePriceId` covers history.

### 4. Admin save flow: Stripe first, then local write, then queued move

Small actions keep `UpdateSubscriptionPlan` as orchestration: `SyncPlanStripeProduct` (update only when name/description changed; adopt a legacy price's product via `findPrice`; create when absent) and `ResolvePlanStripePrice` (adopt a legacy price when active, monthly, USD and amount match; otherwise create a new price). Both run before any local write.

- **Create:** inside one transaction, insert plan + features, create product and price, store both IDs, write the ledger row, audit. A Stripe error rolls back and returns a validation error on `stripe`; best-effort archive a product created before a failed price call.
- **Update:** keep the `isEditable` check first (a locked plan makes no Stripe call). Snapshot old values, run the two Stripe helpers, then save plan, features, ledger row and audit in a transaction. If the pointer changed, dispatch `MovePlanSubscribersToCurrentPrice` after commit with the plan id. Stripe failure before the write leaves the catalogue untouched. Non-price or pure-adoption edits skip the move.
- **Delete:** archive unarchived prices, the current price and the product before deleting; a Stripe error aborts. The existing subscriber guard now covers subscribers on historical prices.
- **Activation/deactivation:** unchanged, local only.
- **Resume:** after `StripeBilling::resume`, if the subscription's price is not the plan's current price, swap it with no proration so a resumed subscriber is not left on an old price.

### 5. Subscriber move is a queued job, selected fresh and idempotent

`App\Jobs\MovePlanSubscribersToCurrentPrice` (`ShouldQueue`, database queue) takes only the plan id and always re-reads the plan, so a newer price change before or during the run is picked up.

- `App\Queries\PlanPriceMoves::renewingSubscriptions` selects `stripe_price` in pending old price IDs with status `active|trialing|past_due` and `ends_at IS NULL`. This excludes incomplete rows (swap guards them) and canceled-at-period-end rows (swap would clear their cancellation). Each subscription is re-read immediately before swapping and skipped if canceled or ended since selection.
- Middleware `WithoutOverlapping("plan-price-sync:{$planId}")->releaseAfter(30)->expireAfter(300)` serialises runs per plan; overlapping dispatches are released, not dropped.
- `$tries = 6`, backoff `[30, 120, 300, 900, 1800]` seconds, `$timeout = 60` (under the queue's 90-second `retry_after`). Each run handles at most a bounded batch (50) of swap attempts and releases itself for the next batch when more remain.
- Per-subscriber exceptions are caught so the rest of the batch proceeds; if anything failed, the job throws at the end so the queue retries with backoff. Moved subscribers have the new local `stripe_price` and are skipped on retry.
- When no renewing subscriber remains on any pending old price, a transaction marks those ledger rows `archived_at`, clears failure fields and audits `AdminPlanSubscribersMoved` (system actor). Best-effort archive of old Stripe prices happens after commit; failures are reported but do not undo the local move.
- `failed(Throwable)` sets `stripe_sync_failed_at`/`stripe_sync_error`, audits, and sends a new `PlanPriceSyncFailed` notification to admins (same recipient pattern as `SyncAiPricing::notifyAdmins`).

Alternatives considered: synchronous swaps inside the admin request (rejected: slow requests and manual-only recovery), Stripe Subscription Schedules (rejected: conflicts with Cashier `swap` used by learner plan changes and pending downgrades), applying at `invoice.upcoming` (rejected: depends on reminder timing).

### 6. Manual Retry sync and scheduled recovery

`POST /admin/plans/{plan}/price-sync` (`admin.plans.priceSync`) dispatches the job asynchronously and is not gated by `isEditable`. The plan card shows Retry sync whenever `pending_price_moves > 0`, whether the state is pending or failed; it never calls Stripe in the request. The sync state enum `App\Enums\PlanSyncState` (`unconfigured|synced|pending|failed`) and count are derived in `PlanAdminResource` from the pointer, pending ledger rows and failure fields.

`plans:sync-pending-prices` runs every five minutes with `withoutOverlapping`, dispatching the job for plans with pending rows and no failure marker. This recovers lost dispatches or queue outages; failed plans wait for an admin so a permanently stuck subscription does not loop.

### 7. Admin form and resource

`SubscriptionPlanFormRequest` drops `stripe_price_id`. `PlanAdminResource` and the TypeScript `AdminPlanRow` drop it and add `sync_state` and `pending_price_moves`; the controller eager-loads `prices`. `Plans.vue` removes the price-ID input, adds helper copy about Stripe sync, and shows the syncing/failed badge plus the Retry sync action.

### 8. Test seams

- `tests/Pest.php::activateBillingPlans()` also seeds ledger rows; add `unconfigureBillingPlan()` to clear pointer and ledger together where tests unconfigure a plan.
- `SubscriptionPlanFactory` writes a ledger row in `afterCreating` when a price ID exists; `unconfigured()` writes none.
- Feature tests mock `StripeCatalogue`; dispatch tests use `Queue::fake`; job tests call `handle()` directly with the mocked gateway; `PlanPriceSyncFailed` is asserted with `Notification::fake`.
- Existing admin plan tests drop `stripe_price_id` from payloads and mock the gateway where Stripe would be called.

## Risks / Trade-offs

- **Missing queue worker or scheduler** → moves sit pending; the card shows the remaining count, the sweep re-queues them once a worker runs, and setup docs state both are required.
- **A permanently failing subscription** (e.g. incomplete payment, unusual Stripe state) → excluded where safe (incomplete), otherwise retried automatically then parked in failed state with an admin notification and manual Retry sync; it never loops forever.
- **Learner cancels/upgrades during a move** → subscriptions are re-read before each swap and canceled ones skipped; Stripe webhooks reconcile local rows if a local write lags after a successful swap; re-swapping to the same price is a no-op.
- **Pointer changes while a job is running** → job reads the current pointer each run and pending rows include all superseded prices; `WithoutOverlapping` releases the newer dispatch so it runs after the current one.
- **Archiving is irreversible** → old prices are archived only when zero renewing subscribers remain; failed or pending moves keep old prices usable, and subscribers never silently keep an old price without a visible state.
- **Legacy data gaps** → migration backfill plus upserting the old pointer in the update action plus pointer fallback in `forStripePriceId`/lookup cover rows seeded before the ledger.
- **Historical snapshot re-runs** → deriving past months from live subscription rows remains a pre-existing limitation; the ledger fixes amounts for subscribers still on an old price but a re-run after a swap will see the current price.

## Migration Plan

1. Add the plan columns migration and the ledger migration with backfill; run migrations before or with the code deploy. Existing pointer rows keep working through the fallback even before first save.
2. Deploy code with the queue worker and scheduler running (including `plans:sync-pending-prices` every five minutes). No Stripe dashboard step is needed; the first save of each env-seeded plan adopts its matching price or replaces a mismatched one.
3. `STRIPE_PRICE_*` become optional legacy seed values; new installs leave them blank and plans are provisioned in Stripe on creation.
4. Rollback: stop workers, roll back the code and the two migrations (drops ledger and columns). Stripe products/prices created by the app remain and can be archived manually; price history recorded only in the dropped ledger is lost, so back up before rolling back. The old manual price-ID flow returns only with the old code.

## Open Questions

None blocking; the sync mechanism, retry policy and price-history model are settled by the specs and the decisions above.
