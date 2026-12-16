# Proposal

## Why

Admin plan edits currently stop at the local catalogue row: Stripe keeps billing the old price, and once an admin changes the pasted Stripe price ID, existing subscribers on the old price are no longer recognised by subscriber counts, the renewal edit lock, the directory or finance reports. The Premium design already promises that a price change creates a new Stripe price and moves subscribers, so the catalogue and Stripe need to stay in step.

## What Changes

- The app manages each plan's Stripe product and monthly USD price. Creating a plan creates both; editing the name or description updates the product; a price change creates a new Stripe price and repoints the plan. The manual Stripe price ID input is removed from the admin form.
- Every Stripe price a plan has ever had is recorded against the plan. Subscribers, invoices and usage on a superseded price keep resolving to their plan everywhere (counts, renewal lock, deactivate/delete guards, subscriber directory, finance and MRR).
- A price change moves every renewing subscriber to the new price with no charge or credit: the current paid period is untouched and the next renewal invoice bills the new amount. The move runs as a queued job with automatic retries and backoff; the admin sees pending or failed state on the plan card and has a manual Retry sync control to re-queue the move at any time while subscribers remain on an old price.
- Non-price edits (features, credits, credit value) stay local and take effect for the next period. Activation and deactivation stay local so existing subscribers keep renewing.
- Deleting a subscriber-free plan archives its Stripe prices and product; resuming a grace-period subscription on a superseded price moves it to the current price.
- Existing env-seeded Stripe prices are adopted on a plan's first save instead of being duplicated.

## Capabilities

### New Capabilities

- `plan-stripe-sync`: the admin plan catalogue keeps a Stripe product and price in step, records superseded prices so subscribers remain recognised, and moves renewing subscribers to a changed price with automatic retry and visible sync state.

### Modified Capabilities

- `admin-finance-reporting`: MRR values each active subscription at the amount of the Stripe price it is actually on, including a superseded price of a plan whose catalogue price has since changed.

## Impact

- Admin: `AdminPlansController`, plan create/update/delete actions, form request, `PlanAdminResource`, the Plans page and Wayfinder routes; new queued move job, scheduled recovery command and admin failure notification.
- Data: `subscription_plans` gains Stripe product and sync-failure columns; a new price-history table is backfilled from existing price IDs; existing seeded and factory-created plans keep mapping.
- Queries: `PlanCatalogue`, `AdminSubscribers`, `SubscribersOverview`, `SubscriberDetail`, `FinanceOverview` and the finance snapshot/aggregation actions move from a single plan price ID to all of a plan's price IDs; invoice credit and payment actions resolve through the same history.
- Billing: a new Stripe catalogue gateway, resume-price hardening, and docs updates for Stripe setup, `.env.example`, billing config and the Premium feature document. No new environment variables; the queue worker and scheduler become required for subscriber moves to complete.
