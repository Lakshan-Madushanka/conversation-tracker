# Tasks

## 1. Notification foundation

- [x] 1.1 Add the standard `notifications` table migration (`php artisan make:notifications-table`), confirm it runs against the local SQLite database, and verify with `php artisan migrate` plus a schema check that the table has the morph, `data` and `read_at` columns.
- [x] 1.2 Create `App\Enums\NotificationVariant` (backed string `Success`, `Warning`, `Error` with a display label) and `App\Enums\BillingEvent` with one case per billing notice and behaviour methods for email subject, variant, alert flag and learner-vs-admin framing; add `tests/Unit/BillingEventTest.php` asserting every event's variant, alert flag and stable stored type value, and verify it passes.
- [x] 1.3 Add `App\Notifications\BillingNotice` (`ShouldQueueAfterCommit`, `via()` returning `mail` and `database`, one content builder producing `{title, lines, action, variant, alert, alert_key}` consumed by both `toMail()` and `toArray()`); verify with a feature test that sends it through the real database channel and asserts the stored row shape and the mail subject/lines match the same builder output.

## 2. Retire the mail-only classes

- [x] 2.1 Move `PaymentFailed`, `TrialEndingSoon` and `PlanPriceSyncFailed` call sites to `BillingNotice` (`StripeWebhookController::handleInvoicePaymentFailed`, `NotifyTrialsEndingCommand`, `MovePlanSubscribersToCurrentPrice::failed()`), delete the three classes, and update `TrialEndingNoticeTest`, `StripeWebhookTest` and `PlanPriceMoveTest` accordingly; verify the targeted tests pass and `grep -rn "Notifications\\\\PaymentFailed\|Notifications\\\\TrialEndingSoon\|Notifications\\\\PlanPriceSyncFailed" app tests` returns nothing.
- [x] 2.2 Make the trial-ending command and the price-sync failure path deliver synchronously with `Notification::sendNow(...)` — keeping the `trial_ending_notified_at` stamp after a successful send only — and verify with tests that a delivery failure leaves the account unstamped for retry and that an admin receives the failure notice with no worker running.

## 3. Learner action triggers

- [x] 3.1 Notify `TrialStarted` from `App\Actions\Billing\StartTrial` after its transaction with the trial end date and granted credits, and `PlanUpgraded` / `PlanDowngradeScheduled` from `ChangePlan` with the old and new plan names; verify with feature tests through the real routes that each action produces one `BillingNotice` with the expected event, recipient and payload, and that a failed action produces none.
- [x] 3.2 Notify `SubscriptionCancelled` from `CancelSubscription` using the refreshed subscription end date and `SubscriptionResumed` from `ResumeSubscription` after the resume (and any superseded-price move); verify with feature tests that each notice fires once with the correct variant and that cancelling a non-existent subscription still errors without notifying.

## 4. Stripe webhook triggers

- [x] 4.1 Notify `SubscriptionStarted` and `PaymentReceived` from `handleInvoicePaid` (split on `billing_reason = subscription_create` with a recorded payment) and `TopupPurchased` from `handleCheckoutSessionCompleted` after credits are granted, using `config('billing.topup')`; verify by extending `StripeWebhookTest` with payload fixtures for first payment, renewal and top-up, asserting event, recipient, variant and amount/credit lines, and that a replayed delivery notifies once.
- [x] 4.2 Notify `RenewalUpcoming` from `handleInvoiceUpcoming` after `ApplyPendingPlan`, skipping zero-amount, trialing and cancelling subscriptions and deduped per subscription + billing period with `Cache::add`; verify with tests that a normal renewal warns once, a repeat delivery for the same period is silent, and each skip case sends nothing.
- [x] 4.3 Add a `handleCustomerSubscriptionDeleted` override that calls the Cashier parent and then notifies `SubscriptionEnded`, and give `PaymentFailed` its error variant and `payment_failed:{invoiceId}` alert key; verify with webhook tests that the local subscription is marked canceled before the notice exists, that the notice is a warning/error respectively, and that retried failures for the same invoice collapse to one alert in the summary.

## 5. Plan-detail change notices

- [x] 5.1 Add `App\Support\PlanChangeDiff` comparing the snapshot already captured in `UpdateSubscriptionPlan` against the incoming attributes and features (material fields only, normalised features and numerics, human `old → new` lines, null when nothing material changed) and unit-test each field, feature add/remove, normalisation, and the internal-only and no-op cases.
- [x] 5.2 Add `App\Queries\PlanChangeRecipients` selecting users renewing on any of the plan's price IDs (ledger plus live pointer) and users with a scheduled downgrade to this plan, excluding cancelled-at-period-end, incomplete and trial-only accounts; verify with feature tests covering superseded-price subscribers, scheduled downgrades, and each exclusion.
- [x] 5.3 Wire the notice into `UpdateSubscriptionPlan` after the transaction and only when the diff is non-null — notify `PlanDetailsChanged` (warning, alert) before dispatching `MovePlanSubscribersToCurrentPrice` — with wording that the change applies from the next renewal; verify with `AdminPlanManagementTest`/`PlanChangeNoticeTest` that a price or benefit edit notifies affected subscribers with old → new lines, a sort-order/activation-only edit notifies nobody, and a Stripe rejection notifies nobody.

## 6. Inbox reads and endpoints

- [x] 6.1 Add `App\Queries\NotificationInbox` (paginated newest-first list optionally narrowed by variant, six-row preview, summary with unread count, `alert_key`-deduped unread alerts and global per-variant counts) plus `NotificationResource` and `NotificationSummaryResource`; verify with feature tests for ordering, unread counts, alert filtering, collapse behaviour and count stability under a filter.
- [x] 6.2 Add `App\Actions\Notifications\MarkNotificationRead` (owner-scoped, idempotent, marks same-`alert_key` siblings read) and `MarkAllNotificationsRead`, and verify with tests that a foreign notification id is refused, repeat marks are harmless, same-key siblings disappear from alerts, and mark-all zeroes the unread count.
- [x] 6.3 Add `ListNotificationsRequest` (`Rule::enum(NotificationVariant::class)`), `NotificationController` for the Inertia page, `NotificationApiController` for summary/recent/read/read-all, and the five routes in the `auth`+`verified` group; verify with feature tests that the page renders the expected props, an invalid variant is rejected rather than ignored, guest/unverified and suspended access is refused, and `php artisan route:list --path=notifications` shows all five named routes.
- [x] 6.4 Confirm no Inertia shared props changed and verify the existing query-budget assertions (`AdminDashboardTest`, daily-review query cap) still pass.

> Note on 6.3: this app has no per-page suspension gate — `AttemptSignIn` refuses a
> suspended account and `EnsureUserIsAdmin` guards the admin screens, so a suspended
> session never reaches any learner page. The inbox sits behind the same
> `auth`+`verified` group as every other learner page rather than inventing a check
> the rest of the app does not have.

## 7. Frontend notification primitives

- [x] 7.1 Extend `resources/js/components/ui/alert/index.ts` with `success`, `warning` and `error` cva variants (emerald / amber / red-destructive tints with dark-mode classes) while keeping `default` and `destructive`; verify with a component test that each variant renders its classes and that the existing alert usages still compile.
- [x] 7.2 Add `resources/js/types/notifications.ts` and `resources/js/components/NotificationAlert.vue` (variant-mapped `Alert` + `@lucide/vue` icon + `AlertTitle`/`AlertDescription`/`AlertAction`, unread marker, `compact`/`dismissible` modes, `read`/`dismiss` emits) and regenerate Wayfinder helpers for the new routes; verify with `npm run types:check` and a component test covering each variant's icon and the action/dismiss behaviour.

## 8. Bell, page and top alerts

- [x] 8.1 Add `resources/js/components/NotificationBell.vue` (unread badge, 60 s polling while visible, refresh on open, six-row preview via `notifications.recent`, "View all" link) mounted in the mobile header beside `UserMenu` and in the `AppSidebar` footer (icon-only when collapsed); verify with a component test that the badge shows the count, polling pauses when hidden, and the preview renders variant-styled rows.
- [x] 8.2 Add `resources/js/pages/Notifications.vue` with the All / Errors / Warnings / Success `ToggleGroup` filters and counts, Inertia `preserveState` visits, pagination, mark-all, unread markers, and filter-specific empty states; verify with a feature test for the page props plus a component test that selecting Errors requests `variant=error`, ignores a stale response and renders the "No errors" state, and confirm `npm run check` and `npm run types:check` pass.
- [x] 8.3 Add `resources/js/components/NotificationAlerts.vue` above `<slot />` in `AppLayout.vue`, rendering each unread alert as a non-compact `NotificationAlert` whose dismiss marks it and its same-key siblings read; verify with a component test that only alert-flagged unread rows appear, dismiss removes the banner, and non-alert notices never pin.
- [x] 8.4 Add a "Notifications" entry to `sidebarNav` and `mobileMoreNav` in `resources/js/lib/navigation.ts`; verify with an Inertia test or a browser pass that the page is reachable from the sidebar and mobile "More" sheet and highlights when active.

## 9. Documentation

- [x] 9.1 Record the delivered notification set, inbox page, filters and top alerts in `design/features/feature-F17-Premium.md` and `design/spec.md`, closing the deferred "subscriber plan-change notice" item; verify no passage still says plan-change notices are deferred to a future notifications feature.
- [x] 9.2 Add one line to `SETUP.md` and `OPERATIONS.md` that billing notifications are queued after commit (with the trial-ending and admin price-sync alerts sent immediately) alongside the existing queue-worker requirement; verify the documented commands match `routes/console.php` and the notification paths.

## 10. Integration verification

- [x] 10.1 Run `composer rector`, `vendor/bin/pint --dirty --format agent`, `composer types:check` and `php artisan test --compact`; fix every failure, including new PHPStan findings, and confirm the full suite is green.
- [x] 10.2 Run `npm run check`, `npm run types:check`, `npm run test` and `npm run build`; confirm all pass.
  Baseline: the full suite reports one **pre-existing** unhandled error — ProseMirror's
  `DOMObserver` timer reaching `target.getClientRects` after
  `resources/js/pages/__tests__/CreateRolePlay.test.ts` finishes. It reproduces with
  `NotificationBell` and `NotificationAlerts` removed from `AppLayout.vue`, so it
  predates this change and is not caused by the shell chrome.
- [ ] 10.3 With `php artisan queue:work` and `MAIL_MAILER=log`, manually smoke-test as a learner and an admin: trigger a trial start, a payment event and an admin plan edit with a subscriber, then confirm the bell count, sheet preview, `/notifications` filters and counts, per-variant Alert styling in light and dark mode at mobile width, the pinned plan-change and payment-failure alerts with dismiss behaviour, and the admin price-sync error alert when the move job fails.

## Workflow follow-up

- Open the pull request and address review, then archive this change with `openspec archive` once it is merged and verify the synced main specs.
