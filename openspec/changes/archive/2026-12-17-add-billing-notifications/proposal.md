# Proposal

## Why

Billing events reach learners by email only, so a payment failure or a plan change the admin made is invisible inside the app: there is no `notifications` table, no inbox, and no persistent alert. `design/features/feature-F17-Premium.md` defers subscriber plan-change notices to a "Notifications feature", and the now-merged Stripe price sync means a plan edit really does move renewing subscribers, so the app can finally tell them what changed and when it applies.

## What Changes

- One billing notification system: every key billing/subscription event is delivered by **email and in-app** from a single notification class, so the two channels can never state different facts.
- Covered events: trial started, trial ending soon, first subscription payment, renewal payment, upcoming renewal, failed payment, top-up purchase, plan upgrade, scheduled downgrade, cancellation, resume, subscription ended, admin plan-detail changes, and exhausted plan price sync.
- A notification inbox behind a header/sidebar bell: per-user list with unread state, a "mark all as read" action, and delivery on the same paths the learner already uses.
- A dedicated **`/notifications` page** as the primary inbox, with variant filters (**All / Errors / Warnings / Success**) showing per-variant totals, pagination, and filter-specific empty states. The bell opens a lightweight preview of the six newest notices that links to the page.
- **Dismissible top-of-page alerts** for the notices that must stay visible: plan-detail changes (warning), failed payments (error), and plan price sync failures (error).
- Every notice carries a `success`, `warning` or `error` variant, and both the top alerts and inbox items render through the shadcn-vue `Alert` composition (icon, title, description, action) styled by that variant.
- Admin plan edits with material changes (name, price, credits, credit value, tagline, description, features) notify the subscribers who will renew on them, stating that the new terms apply from the next renewal. Internal-only edits stay silent, and a Stripe rejection during the save remains an inline form error.
- **BREAKING** (internal): the mail-only `PaymentFailed`, `TrialEndingSoon` and `PlanPriceSyncFailed` notification classes are removed and replaced by the unified notice; call sites and tests move to it with no aliases.

## Capabilities

### New Capabilities

- `billing-notifications`: billing and subscription events notify the right recipient by email and in-app with a success/warning/error variant, a filterable inbox page, a bell preview, and dismissible pinned alerts for the events that must stay visible.

### Modified Capabilities

- `plan-stripe-sync`: the "Exhausted sync failures are visible and recoverable" requirement now notifies admins through the billing notification system — email plus a dismissible in-app error alert delivered without depending on the queue — instead of an email-only notice.

## Impact

- **Data**: a standard Laravel `notifications` table migration; `User` already uses `Notifiable`. No new environment variables, packages or config.
- **Backend**: new `App\Enums\BillingEvent`/`NotificationVariant`, `App\Notifications\BillingNotice`, `App\Support\PlanChangeDiff`, `App\Queries\PlanChangeRecipients`/`NotificationInbox`, notification resources, read actions, a list request and controllers/routes. Write paths gain a notify step: `StartTrial`, `ChangePlan`, `CancelSubscription`, `ResumeSubscription`, `StripeWebhookController` (checkout completed, invoice paid, payment failed, invoice upcoming, subscription deleted), `UpdateSubscriptionPlan`, `MovePlanSubscribersToCurrentPrice::failed()`, `NotifyTrialsEndingCommand`.
- **Frontend**: `resources/js/pages/Notifications.vue`, `NotificationAlert.vue`, `NotificationBell.vue`, `NotificationAlerts.vue`, extended `ui/alert` variants, notification types, `AppLayout` and `AppSidebar` mounts, regenerated Wayfinder helpers.
- **Operations**: the queue worker also carries notification delivery; two paths (trial-ending stamp, admin sync-failure alert) send synchronously. `SETUP.md`/`OPERATIONS.md` and the Premium feature/design docs record the delivered notifications.
