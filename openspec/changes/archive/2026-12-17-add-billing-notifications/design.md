# Design

## Context

See `proposal.md` for motivation and `specs/` for the required behaviour.

Current state that shapes the design:

- Billing mail exists as three standalone, mail-only notification classes: `PaymentFailed` (notified from `StripeWebhookController::handleInvoicePaymentFailed`), `TrialEndingSoon` (`NotifyTrialsEndingCommand`, which stamps `trial_ending_notified_at` only after a successful send), and `PlanPriceSyncFailed` (`MovePlanSubscribersToCurrentPrice::failed()`, sent to every admin). `SecurityNotice` + `SecurityEvent` already show the preferred shape: one class, one enum carrying the per-event wording.
- There is no `notifications` table and no in-app notification surface. `User` already uses `Notifiable`.
- Stripe arrives through `StripeWebhookController`, which extends Cashier's webhook controller and claims `stripe_event_id` in `processed_webhook_events` before the handler runs, releasing the claim if the handler throws. Handlers exist for checkout completion (top-up), invoice paid, refund, dispute, invoice upcoming (`ApplyPendingPlan`) and invoice payment failed; there is no `customer.subscription.deleted` override, so Cashier's parent marks the subscription canceled without any notice.
- `UpdateSubscriptionPlan` snapshots the old plan row and features, refuses edits inside the seven-day renewal window, does Stripe product/price work before the local write, saves plan + features + price ledger + audit in one transaction, and dispatches `MovePlanSubscribersToCurrentPrice` after commit when the Stripe price pointer moved. `PlanPriceMoves::RENEWING_STATUSES` (`active`, `trialing`, `past_due`) and `subscription_plan_prices` already define who will renew and on which price.
- Queue is the `database` driver in production (`sync` in tests) and the scheduler runs; `MAIL_MAILER=log` locally.
- Frontend is Inertia v3 + Vue 3 + shadcn-vue. `resources/js/components/ui/alert` exposes `Alert`, `AlertTitle`, `AlertDescription`, `AlertAction` with cva variants `default` and `destructive` only. `ui/sheet`, `ui/toggle-group`, `ui/pagination`, `ui/badge` exist. Sidebar destinations come from `sidebarNav` in `resources/js/lib/navigation.ts`; `AppLayout.vue` renders the mobile header, `<main><slot /></main>`, and a `Toaster`.
- `HandleInertiaRequests` shares auth, preferences and plan state, and several feature tests assert a fixed query budget per page, so anything added to shared props is paid for on every request.

## Goals / Non-Goals

**Goals:**

- One notification definition per billing event, so email text and in-app text cannot disagree.
- Email plus an in-app record for every event, delivered only after the change it describes is committed.
- A variant (success/warning/error) that drives presentation everywhere and is a server-side filter.
- Persistent, dismissible top-of-app alerts for the three events that must stay visible, collapsing repeated occurrences of the same condition.
- Zero new shared Inertia props, packages, or environment variables.

**Non-Goals:**

- Per-user notification preferences, opt-out, or email-vs-inbox channel choice.
- Converting the existing `SecurityNotice`, `PricingSyncAlert` or `ReconciliationAlert` mail to in-app records.
- Realtime push (websockets) or notification retention/archival policy.
- Inline admin form errors: a Stripe rejection while saving a plan stays a validation error, never a notification.

## Decisions

### 1. One `BillingNotice` class driven by a `BillingEvent` enum

`App\Notifications\BillingNotice` follows `SecurityNotice`: it takes a `BillingEvent` case plus the values needed for wording, and a single private content builder returns `{title, lines[], action: {label, url}, variant, alert, alert_key}`. `toMail()` renders that as the email and `toArray()` stores it in the notification row, so both channels are generated from the same data by construction.

`App\Enums\BillingEvent` holds one case per notice (`TrialStarted`, `TrialEndingSoon`, `SubscriptionStarted`, `PaymentReceived`, `RenewalUpcoming`, `PaymentFailed`, `TopupPurchased`, `PlanUpgraded`, `PlanDowngradeScheduled`, `SubscriptionCancelled`, `SubscriptionResumed`, `SubscriptionEnded`, `PlanDetailsChanged`, `PlanPriceSyncFailed`) with behaviour methods for subject, variant, alert flag, and whether the actor is the learner or the admin. Alternatives considered: a class per event (fourteen near-identical mail/database classes, and nothing stops mail and UI wording from drifting) and a free-form payload built at each call site (duplicates wording rules across controllers and actions). Both rejected.

The three existing classes are deleted and every call site and test moves to `BillingNotice`; no aliases, per project convention.

`App\Enums\NotificationVariant` is a backed string enum (`Success`, `Warning`, `Error`) with a display label, used by the notification payload, the request validation rule, and the frontend mapping.

### 2. Standard `notifications` table, everything else inside `data`

The migration comes from `php artisan make:notifications-table` (uuid id, `type`, morphs, `text data`, nullable `read_at`, timestamps) so Laravel's database channel keeps working untouched. Variant, alert flag and alert key live in `data`:

```php
['type' => $event->value, 'title' => string, 'lines' => list<string>,
 'action' => ['label' => string, 'url' => string],
 'variant' => 'success'|'warning'|'error', 'alert' => bool, 'alert_key' => ?string]
```

Adding first-class columns would work but the database channel only writes the schema it knows, so custom columns would need a custom sender for no gain: per-user notification volume is tiny (a handful of rows per subscriber lifetime), variant filtering and per-variant counting run over `data` for a single user, and reads are indexed by the standard `notifiable_id`/`notifiable_type` morph index. If volume ever becomes a problem, the fix is a denormalised column plus backfill, not a redesign.

### 3. Append-only records plus `alert_key` collapse

Sending again never mutates an earlier notification. Instead, alert-flagged events carry an `alert_key` (`payment_failed:{invoiceId}`, `plan_sync_failed:{planId}`) and the inbox summary dedupes unread alerts by that key, keeping the newest. `MarkNotificationRead` also marks unread siblings with the same non-null key, so a dismissed banner cannot reappear on the next poll. Plan-detail edits use `null`: each distinct edit is its own alert. Alternative considered: update the existing row in place (loses the history trail, races with concurrent webhook deliveries, and makes "newest first" meaningless).

### 4. Delivery timing: queued after commit, with two synchronous exceptions

`BillingNotice` implements `ShouldQueueAfterCommit`, so a rolled-back write produces no notice and a successful one costs the request nothing. Two call sites use `Notification::sendNow(...)` deliberately:

- `NotifyTrialsEndingCommand` must stamp `trial_ending_notified_at` only after the notice really went out; queueing would make the stamp a lie and lose the retry-on-failure guarantee the current command documents.
- `MovePlanSubscribersToCurrentPrice::failed()` runs precisely when the queue is unhealthy, so the admin alert cannot depend on it.

### 5. Event triggers stay on the existing write paths

Each event fires where the fact is established, not in a listener:

- `StartTrial` (after its transaction) → `TrialStarted` with the trial end date and granted credits.
- `ChangePlan` → `PlanUpgraded` for an immediate swap, `PlanDowngradeScheduled` for a pending one. The prorated upgrade charge still arrives later as a separate `PaymentReceived` from the webhook; those are two facts and are kept separate rather than deduped.
- `CancelSubscription` → `SubscriptionCancelled` with the refreshed `ends_at`; `ResumeSubscription` → `SubscriptionResumed`.
- `StripeWebhookController::handleInvoicePaid` → `SubscriptionStarted` when `billing_reason` is `subscription_create` and a payment row was recorded, otherwise `PaymentReceived` with plan and amount. `handleCheckoutSessionCompleted` (top-up purpose, after credits are granted) → `TopupPurchased` using `config('billing.topup')`. `handleInvoicePaymentFailed` → `PaymentFailed`.
- `handleInvoiceUpcoming` → `RenewalUpcoming` after `ApplyPendingPlan`, skipping zero-amount, trialing and cancelling subscriptions and deduped per subscription + period with `Cache::add` (the cache table is already in use). The `processed_webhook_events` claim already guarantees a replayed event notifies once.
- New `handleCustomerSubscriptionDeleted` override: call the parent (which marks the subscription canceled locally) and then notify `SubscriptionEnded`, so the notice describes a reconciled state.

`PlanPriceSyncFailed` keeps its admin recipient query (`role = admin`) but gains the error variant and alert flag.

### 6. Plan-detail notices: pure diff, then a recipients query, then send

`App\Support\PlanChangeDiff` compares the old snapshot `UpdateSubscriptionPlan` already captures with the incoming attributes/features and returns human-readable lines (`Price: $12.00 → $15.00 per month`, `Monthly credits: 1,500 → 2,000`, added/removed feature lines, `Description updated`) or null when nothing material changed. Material fields are `name`, `label`, `price_cents`, `credits`, `credit_value`, `description`, `features`; `stripe_*`, `sort_order` and `is_active` never notify. Feature lists are trimmed and order-normalised, and numerics compared as numbers, so a no-op save is silent. Pure and unit-tested.

`App\Queries\PlanChangeRecipients` reads the plan's price IDs from the ledger plus the live pointer (the eager relation may be stale after the save), selects subscriptions whose `stripe_price` is in those IDs with status in `PlanPriceMoves::RENEWING_STATUSES` and `ends_at IS NULL`, and unions users whose `pending_plan` is this plan's slug and who hold a renewing subscription. Cancelled-at-period-end, incomplete and trial-only (no Stripe subscription) accounts are excluded, matching who the price-move job actually touches — which is what makes "applies from your next renewal" truthful.

Wiring happens in `UpdateSubscriptionPlan` after `DB::transaction(...)` returns and only when the diff is non-null: notify recipients first, then dispatch the existing move job. A Stripe failure never reaches this code because the save is refused earlier. Alternative considered: a model observer on `SubscriptionPlan` (rejected — it cannot see the old values without extra queries, and it would fire for seeders and tests).

### 7. Reads: one query class, two resources, no shared prop

`App\Queries\NotificationInbox` owns every read for one user: paginated newest-first list optionally narrowed by variant, the six-row bell preview, the summary (unread count, unread alerts deduped by `alert_key`, per-variant totals over all of the user's notifications). `NotificationResource` and `NotificationSummaryResource` are the only places the shapes are decided.

Routes inside the existing `auth`/`verified` group in `routes/web.php`:

- `GET /notifications` (`notifications.index`) — Inertia `Notifications.vue`, query-driven `variant` + `page`, props `{items, counts, filters, meta}`
- `GET /notifications/summary` (`notifications.summary`) — JSON `{unread_count, counts, alerts[]}`
- `GET /notifications/recent` (`notifications.recent`) — JSON `{items[]}` (six newest, unfiltered preview)
- `POST /notifications/{notification}/read` (`notifications.read`)
- `POST /notifications/read-all` (`notifications.readAll`)

`ListNotificationsRequest` validates `variant` with `Rule::enum(NotificationVariant::class)`, and the read actions scope the query to `$user->notifications()` so another account's id 404s. Reads are idempotent.

A shared Inertia prop was rejected: it adds notification queries to every request, breaks the existing per-page query-budget assertions, and makes the bell pay for a full inbox it does not show.

### 8. UI: one variant-aware Alert wrapper reused by every surface

`resources/js/components/ui/alert/index.ts` gains `success`, `warning` and `error` cva variants alongside `default`/`destructive` — emerald, amber and red/destructive tints with dark-mode classes. `resources/js/components/NotificationAlert.vue` is the single presentational component (props: notification item, `compact`/`dismissible`; emits: `read`, `dismiss`) rendering `<Alert :variant>` with the matching `@lucide/vue` icon (`CircleCheckIcon`, `TriangleAlertIcon`, `CircleXIcon`), `AlertTitle`, `AlertDescription` for lines and timestamp, and `AlertAction` for the link and dismiss control. Severity therefore always travels with an icon and text, never colour alone, and the banner, bell preview and page cannot diverge in styling.

`resources/js/pages/Notifications.vue` is the primary filterable inbox: `ToggleGroup` chips (All / Errors / Warnings / Success) with counts, Inertia visits with `preserveState` so `/notifications?variant=error` is shareable, the existing pagination control, "Mark all as read", unread markers, and filter-specific empty states. `NotificationBell.vue` (mobile header beside `UserMenu`, sidebar footer, icon-only when collapsed) polls the summary endpoint every 60 s while the document is visible, refreshes on open, and shows the six newest notices plus a "View all" link. `NotificationAlerts.vue` renders above `<slot />` in `AppLayout.vue`, one non-compact `NotificationAlert` per unread alert, dismiss marking the row and its same-key siblings read. "Notifications" is appended to `sidebarNav` and `mobileMoreNav` so the page is reachable without the bell.

Mutating actions update the summary, counts and list locally through Inertia `router.reload({ only: [...] })` and the normal poll, with no full reload.

### 9. Test seams

Feature tests use `Notification::fake()` and assert the `BillingEvent`, recipient and payload through the real action/webhook/command route; one test exercises the real database channel round trip so the row shape is verified rather than mocked. `PlanChangeDiff` and `BillingEvent` are unit-tested. Frontend components get Vitest coverage for variant mapping, dismiss and filter requests where the existing test patterns allow.

## Risks / Trade-offs

- **JSON filtering in `data`** → scoped to a single user's small notification set; if it ever shows up in a slow query, add denormalised `variant`/`alert` columns with a backfill.
- **Unbounded notification growth** → accepted for this change; the inbox paginates and the counts stay cheap per user, and a retention policy is a separate decision.
- **Email volume from receipts** → every successful payment now also writes an in-app row and mails a receipt; the spec keeps receipt mail as intended behaviour, and opt-out is explicitly out of scope.
- **A learner without a working queue sees no notices** → the two paths that must not wait (`sendNow`) cover the trial stamp and the admin failure alert; the rest recover when the worker restarts, and the same worker is already required for price moves.
- **Duplicate-looking notices for one upgrade** (action notice plus webhook receipt) → deliberate, and called out in the spec as two facts; wording distinguishes "plan changed" from "payment received".
- **`invoice.upcoming` fires repeatedly for one period** → per-subscription-per-period `Cache::add` guard plus the webhook claim; a cache flush mid-period could allow a second warning, which is tolerable and self-collapsing in the inbox.
- **Alert storms for admins** (one failure per plan) → `plan_sync_failed:{planId}` collapses retries into a single banner.
- **Dark-mode contrast and colour-blind users** → variant is always icon + text; verification checks both themes at mobile width.

## Migration Plan

1. `php artisan make:notifications-table` migration ships with the code; run migrations during deploy. Nothing reads the table before it exists.
2. Deploy with the queue worker running (already required by price sync). No config, secret or environment change is needed.
3. The three removed notification classes leave no data behind: mail notifications were never stored, so there is nothing to migrate.
4. Rollback: revert the code and drop the `notifications` table migration. Emails already sent stay sent; no application state depends on notification rows.

## Open Questions

None blocking: retention, notification preferences and in-app coverage for the security/pricing mail notices are explicitly out of scope and can be decided later without changing these requirements.
