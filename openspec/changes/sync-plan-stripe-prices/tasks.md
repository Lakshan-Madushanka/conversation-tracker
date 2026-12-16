# Tasks

## 1. Data foundation and test scaffolding

- [x] 1.1 Add a migration adding `stripe_product_id`, `stripe_sync_failed_at` and `stripe_sync_error` to `subscription_plans`, and a migration creating `subscription_plan_prices` (plan FK cascade, unique `stripe_price_id`, `amount_cents`, `currency`, `interval`, `archived_at`) with a backfill row for every existing price ID. Add `App\Models\SubscriptionPlanPrice` and `SubscriptionPlan` relations/helpers (`prices`, `stripePriceIds`, `pendingPriceIds`, and `forStripePriceId` matching the pointer or a ledger row); verify with feature tests that backfill rows exist and lookups resolve both current and superseded prices.
- [x] 1.2 Update `tests/Pest.php::activateBillingPlans()` and `SubscriptionPlanFactory` so every configured plan also gets its ledger row, add an `unconfigureBillingPlan()` helper that clears pointer and ledger together, and update `SubscriptionChangeTest` to use it; verify `SubscriptionChangeTest`, `StripeWebhookTest`, `AdminSubscribersTest` and `FinanceSubscriptionSnapshotsTest` still pass.

## 2. Stripe catalogue gateway

- [x] 2.1 Create `App\Support\StripeCatalogue` on `Cashier::stripe()` with `createProduct`, `updateProduct`, `findPrice`, `createPrice`, `archivePrice`, `archiveProduct` and `moveSubscriptionToPrice` (Cashier `swap` with `proration_behavior: 'none'`), carrying plan metadata and idempotency keys; verify with PHPStan and the gateway-mocked action tests added in later groups.

## 3. Price-to-plan lookups

- [x] 3.1 Add `App\Queries\PlanPriceLookup` and switch `PlanCatalogue::subscriberQuery` to all plan price IDs; verify with tests that an old-price subscriber is counted, locks edits inside seven days and blocks deactivation and deletion.
- [x] 3.2 Switch `AdminSubscribers` (plan filters, no-plan filter and raw select subqueries via the binding-free price map), `SubscribersOverview::planBreakdown`, `SubscriberDetail` and `SubscriberDetailResource` to all plan price IDs; verify old-price subscribers appear in plan-filtered and no-plan-filtered lists, show the plan name and detail, and the query-count guard stays green.
- [x] 3.3 Switch `FinanceOverview` and `SnapshotSubscriptionMetrics` MRR to each subscription price's ledger amount, and `AggregateDailyFinancials` usage attribution to all plan prices; extend invoice tests to show a paid invoice on a superseded price records the plan slug and grants current credits; verify with feature tests for mixed-price MRR, snapshot MRR and usage attribution.

## 4. Queued subscriber move

- [x] 4.1 Add `App\Queries\PlanPriceMoves` with `renewingSubscriptions` (`active|trialing|past_due`, `ends_at IS NULL`, price in pending IDs) and `pendingCount`; verify selection behaviour through the job tests below.
- [x] 4.2 Add audit case `AdminPlanSubscribersMoved` to every `AuditAction` match arm, a `PlanPriceSyncFailed` admin mail notification, and `App\Jobs\MovePlanSubscribersToCurrentPrice` (plan id only, `WithoutOverlapping` middleware, 6 tries with backoff, 60s timeout, bounded batches that release when more remain, per-subscriber failure collection and throw-to-retry, completion archiving/audit, `failed()` marking fields and notifying admins). Verify with job tests covering statuses moved/skipped, cancel-after-selection skipped, partial failure retried without re-moving successes, completion archive/audit, batch release, and exhausted failure state/notification.
- [x] 4.3 Add `POST /admin/plans/{plan}/price-sync` (`admin.plans.priceSync`) dispatching the job asynchronously and not gated by `isEditable`, plus `plans:sync-pending-prices` scheduled every five minutes for pending plans without a failure marker; verify with `Queue::fake` route tests (including a subscriber inside the seven-day window and a pending-state manual retry) and a command test that failed plans are skipped and pending ones are queued.
- [x] 4.4 Document in `SETUP.md` and `OPERATIONS.md` that the queue worker and scheduler must run for subscriber price moves, alongside the new scheduled command; verify the documented commands exist and match `routes/console.php`.

## 5. Admin plan sync actions and lifecycle

- [x] 5.1 Remove `stripe_price_id` from `SubscriptionPlanFormRequest` and make `CreateSubscriptionPlan` create the Stripe product and monthly USD price before/with the local save, write the ledger row, audit both IDs, and roll back with a `stripe` validation error on failure; verify with feature tests for successful provisioning and product/price failure leaving no plan, feature, price row or audit.
- [x] 5.2 Add `SyncPlanStripeProduct` and `ResolvePlanStripePrice` (adopt matching legacy price/product; replace mismatched, archived or missing legacy prices) and update `UpdateSubscriptionPlan` to run Stripe calls before local writes, keep the seven-day lock first, skip price/move work on non-price or pure-adoption edits, and dispatch the move job after commit when the pointer changed; verify with feature tests for product-only edits, price-change dispatch, Stripe failure aborting the save, and each legacy adoption/replacement case.
- [x] 5.3 Update `DeleteSubscriptionPlan` to archive unarchived prices, the current price and the product before deleting and abort on Stripe failure, and harden `ResumeSubscription` to swap a resumed subscription on a superseded price to the current price without proration; verify with feature tests for delete archive, delete abort, historical-price guard, unchanged activation (no gateway calls) and old-price resume.
- [x] 5.4 Update `AdminPlanManagementTest` payloads and gateway mocks for the removed price-ID field; update the SETUP.md Stripe section (app-managed products/prices, queued moves, optional legacy `STRIPE_PRICE_*`), `.env.example` notes, the `config/billing.php` catalogue comment and the affected passages in `design/features/feature-F17-Premium.md`; verify the targeted admin plan tests pass and no doc still instructs admins to paste Stripe price IDs.

## 6. Admin UI

- [x] 6.1 Add `App\Enums\PlanSyncState`, expose `sync_state` and `pending_price_moves` from `PlanAdminResource` (eager-load `prices`), and update `resources/js/types/admin.ts`; verify with an Inertia feature test for synced, pending, failed and unconfigured plans.
- [x] 6.2 Update `resources/js/pages/admin/Plans.vue`: remove the Stripe price-ID field, add sync helper copy, show a syncing/failed badge and a manual Retry sync button whenever `pending_price_moves > 0` (pending or failed), posting to the new route; regenerate Wayfinder helpers and verify with `npm run check` and `npm run types:check`.

## 7. Integration verification

- [x] 7.1 Run `composer rector`, `vendor/bin/pint --dirty --format agent`, `composer types:check` and `php artisan test --compact`; fix all failures and confirm the full suite passes.
- [ ] 7.2 Run `npm run check`, `npm run types:check` and a production build; with Stripe test keys, a running queue worker and scheduler, verify creating a plan creates the Stripe product/price, a price edit moves a subscriber with no invoice and archives the old price, the syncing badge clears, a stopped worker shows pending and Retry sync re-queues the move, and deleting a subscriber-free plan archives the product.

## Workflow follow-up

- Archive the change after implementation, review and sign-off are complete, then verify the archived specs.
