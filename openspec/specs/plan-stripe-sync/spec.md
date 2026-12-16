# Plan Stripe Sync Specification

## Purpose

Keeps each subscription plan's Stripe product and monthly price in step with the admin-managed catalogue, preserves recognition of subscribers and invoices on superseded prices, and moves renewing subscribers to a changed price without disturbing the period they already paid for.

## Requirements

### Requirement: Creating a plan provisions its Stripe product and price

Creating a plan SHALL create a Stripe product and one active monthly recurring price in the billing currency for it, so the plan is ready for checkout without an admin pasting a Stripe price ID. If Stripe refuses either call, no plan, features, price record or audit entry SHALL be saved and the admin SHALL see an error.

#### Scenario: New plan is ready for checkout

- **WHEN** an admin creates a plan named Team at $30.00 per month
- **THEN** a Stripe product and a monthly USD price of 3000 cents exist for it, the plan is stored deactivated with both Stripe IDs, and it is treated as configured for checkout

#### Scenario: Stripe rejects plan creation

- **WHEN** Stripe fails while creating the product or price for a new plan
- **THEN** no plan, feature, price record or audit entry is stored and the admin is shown an error saying nothing was saved

### Requirement: Plan edits mirror to the Stripe product and price

The admin Plans form SHALL no longer accept a Stripe price ID. Editing a plan's name or description SHALL update its Stripe product; changing the monthly amount SHALL create a new monthly price on the same product and point the plan at it; editing features, credits, credit value or tagline SHALL NOT create a price or move any subscriber.

#### Scenario: Rename updates only the product

- **WHEN** an admin renames a plan without changing its amount
- **THEN** the Stripe product's name and description are updated, no new Stripe price is created and no subscriber is moved

#### Scenario: Price change creates a new price

- **WHEN** an admin changes a plan's monthly amount from $5.00 to $6.00
- **THEN** a new 600-cent monthly price is created on the plan's existing product and the plan points at it

#### Scenario: Benefit-only edit stays local

- **WHEN** an admin changes only a plan's credits or feature list
- **THEN** no Stripe product or price call is made and no subscriber is moved

#### Scenario: Stripe fails before the edit is saved

- **WHEN** Stripe rejects the product update or new price while an admin saves an edit
- **THEN** the plan, its features and its Stripe identifiers are unchanged and the admin is shown an error

### Requirement: Existing Stripe prices are adopted or replaced on first sync

A plan carrying a pre-existing Stripe price ID from the environment seed SHALL adopt that price and its product when the price is active and matches the plan's amount, currency and monthly interval. When the price is missing, inactive or different, the plan SHALL get a compatible new price, and the superseded price SHALL remain linked to the plan. A plan with no price SHALL get a new product and price.

#### Scenario: Matching seeded price is adopted

- **WHEN** an admin first saves a plan whose existing Stripe price is active, monthly, USD and for the plan's amount
- **THEN** that price and its product are kept, the product is brought in line with the plan, no new price is created and no subscriber is moved

#### Scenario: Mismatched seeded price is replaced

- **WHEN** the seeded price's amount differs from the plan or its interval is not monthly
- **THEN** a new compatible price is created for the plan, the old price remains linked to the plan and renewing subscribers are moved to the new one

#### Scenario: Seeded price no longer exists in Stripe

- **WHEN** the stored Stripe price cannot be found in Stripe
- **THEN** a product and price are created for the plan and the stale price remains linked to it

### Requirement: Superseded prices remain part of the plan

Every Stripe price a plan has been sold at SHALL stay linked to that plan. Subscribers, paid invoices and usage recorded on a superseded price SHALL keep resolving to the plan for subscriber counts, the seven-day renewal edit lock, deactivate and delete guards, the subscriber directory, subscriber detail, income attribution and credit grants.

#### Scenario: Old-price subscriber still counts and locks edits

- **WHEN** a subscriber remains on a superseded price and renews within seven days
- **THEN** the plan counts that subscriber as active and refuses edits, deactivation and deletion

#### Scenario: Old-price subscriber appears in the directory and finance

- **WHEN** an admin filters the subscriber directory by the plan or opens that subscriber's detail
- **THEN** the subscriber is listed and shown under the plan even though their Stripe price is not the plan's current price

#### Scenario: Paid invoice on an old price still funds the plan

- **WHEN** a paid invoice line references a superseded price of the plan
- **THEN** the payment is attributed to the plan and the plan's current credits are granted for the period

### Requirement: Price changes move renewing subscribers without proration

When a plan's price changes, every renewing subscriber on a superseded price SHALL be moved to the new price with no charge and no credit for the current period. The current paid period SHALL be untouched and the next renewal invoice SHALL bill the new amount. Subscribers scheduled to cancel at period end, ended or incomplete subscriptions, subscribers of other plans and trial-only accounts MUST NOT be moved.

#### Scenario: Active subscriber moves and is billed at renewal

- **WHEN** an admin changes the price of a plan with an active monthly subscriber
- **THEN** the subscription is moved to the new price without an invoice or credit, and its next renewal bills the new amount

#### Scenario: Trialing and past-due renewing subscribers move

- **WHEN** a subscriber is trialing or past due with no cancellation scheduled
- **THEN** their subscription is moved to the new price in the same way

#### Scenario: Canceling subscriber is left alone

- **WHEN** a subscriber is scheduled to cancel at the end of the current period
- **THEN** their subscription stays on the old price and keeps its cancellation

#### Scenario: Trial-only account is unaffected

- **WHEN** an account is on a card-free trial with no Stripe subscription
- **THEN** nothing is moved and a later checkout uses the plan's new price

### Requirement: Subscriber moves run in the background with automatic retry

After a price change is saved, moving subscribers SHALL run as a background job so the admin's save returns at once. Failed moves SHALL be retried automatically with increasing delays, and already-moved subscribers MUST NOT be moved again. The plan card SHALL show how many subscribers are still on an old price while a move is pending.

#### Scenario: Save returns while subscribers are still moving

- **WHEN** an admin saves a price change for a plan with subscribers
- **THEN** the plan is saved and the admin returns to the Plans screen with the plan marked as syncing until the background move finishes

#### Scenario: Transient failure completes on retry

- **WHEN** moving one subscriber fails once with a temporary Stripe error and other subscribers succeed
- **THEN** the successful subscribers are not touched again and the failed subscriber is retried automatically until moved

#### Scenario: Another price change arrives mid-move

- **WHEN** an admin changes the price again before a pending move has finished
- **THEN** subscribers on every superseded price are moved to the newest price and the pending count reflects all that remain

### Requirement: Exhausted sync failures are visible and recoverable

When automatic retries are exhausted, the plan SHALL be marked failed with the remaining subscriber count, admins SHALL be notified by email and as a dismissible in-app error alert, and automatic attempts SHALL stop. The plan card SHALL offer a manual Retry sync control whenever subscribers remain on an old price; choosing it SHALL re-queue the move even while the seven-day edit lock is active. A periodic sweep SHALL re-queue pending moves that have not failed.

#### Scenario: Retries exhausted marks the plan failed

- **WHEN** a subscriber cannot be moved after all automatic attempts
- **THEN** the plan is marked failed with the remaining count, admins receive the failure email and an unread error alert in the app, and the plan card shows the failure with a Retry sync button

#### Scenario: Admin re-queues a failed move

- **WHEN** an admin chooses Retry sync on a failed plan whose subscriber now renews within seven days
- **THEN** the move is queued again despite the edit lock and completes, clearing the failure

#### Scenario: Admin manually retries a syncing move

- **WHEN** an admin chooses Retry sync while a move is still pending
- **THEN** the move is queued again without moving already-moved subscribers twice and without charging or crediting anyone

#### Scenario: Failed plan waits for the admin

- **WHEN** the periodic sweep runs for a plan already marked failed
- **THEN** the sweep does not queue it again until an admin retries

#### Scenario: Sweep recovers a lost pending move

- **WHEN** a plan has subscribers pending on an old price and no failure mark
- **THEN** the periodic sweep queues its move again without moving already-moved subscribers twice

### Requirement: Superseded prices are archived only after the move completes

An old Stripe price SHALL be archived only once no renewing subscriber remains on it. Until then it SHALL stay usable so every remaining subscriber can keep renewing at the old price. If a move is never completed, subscribers SHALL continue renewing at the old price and the plan SHALL keep showing the pending or failed state.

#### Scenario: Old price archived after all renewers move

- **WHEN** the last renewing subscriber on a superseded price has been moved
- **THEN** the old price is marked archived locally and archived in Stripe

#### Scenario: Old price kept usable on partial failure

- **WHEN** at least one renewing subscriber could not be moved
- **THEN** the old price is not archived and remains valid for that subscriber's renewal

#### Scenario: Never retried failure bills the old price

- **WHEN** a move fails and the admin never retries
- **THEN** the remaining subscribers renew at the old price and are not charged the new amount

### Requirement: Plan lifecycle keeps subscribers on a valid price

Deactivating a plan SHALL remain a local sale switch with no Stripe change. Deleting a subscriber-free plan SHALL archive its Stripe prices and product before removing it, and a Stripe failure SHALL abort the deletion. Resuming a subscription that was scheduled to cancel and sits on a superseded price SHALL move it to the plan's current price without proration. The seven-day edit lock SHALL continue to refuse plan edits, regardless of which plan price a subscriber is on.

#### Scenario: Deactivation leaves Stripe alone

- **WHEN** an admin deactivates a plan with no subscribers
- **THEN** its Stripe product and price remain active and existing checkout availability is driven only by the local switch

#### Scenario: Delete archives Stripe first

- **WHEN** an admin deletes a plan with no live subscribers on any of its prices
- **THEN** its prices and product are archived in Stripe before the plan is removed

#### Scenario: Delete aborts when Stripe fails

- **WHEN** Stripe rejects archiving during deletion
- **THEN** the plan and its features remain and the admin sees an error

#### Scenario: Resuming on an old price moves to current

- **WHEN** a subscriber on a superseded price resumes before their cancellation takes effect
- **THEN** their subscription is moved to the plan's current price without proration

#### Scenario: Edit lock still blocks price changes

- **WHEN** an admin tries to edit a plan whose only subscriber on a superseded price renews within seven days
- **THEN** the edit is refused and no Stripe product, price or subscription is changed
