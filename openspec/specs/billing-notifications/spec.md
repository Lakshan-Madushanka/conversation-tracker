# Billing Notifications Specification

## Purpose

Keeps learners and admins informed about billing and subscription changes through email and an in-app notification centre whose items are classified by severity, filterable, and pinned as persistent alerts for the events that must not be missed.

## Requirements

### Requirement: Billing events notify by email and in-app

Each billing or subscription event in the notification set SHALL be delivered to its recipient both as an email and as an in-app notification, and the two SHALL state the same facts.

#### Scenario: Failed renewal reaches both channels

- **WHEN** Stripe cannot take a learner's renewal payment
- **THEN** the learner receives the failed-payment email and an unread in-app notification carrying the same message and action

#### Scenario: Renewal receipt reaches both channels

- **WHEN** a renewal invoice is paid
- **THEN** the learner receives a payment-received email and the matching in-app notification

### Requirement: Event set covers the billing lifecycle

The system SHALL notify trial start, trial ending soon, first subscription payment, renewal payment, upcoming renewal, failed payment, top-up purchase, plan upgrade, scheduled downgrade, cancellation, resume, subscription ended, admin plan-detail changes, and exhausted plan price sync.

#### Scenario: Trial start

- **WHEN** a learner starts a free Premium trial
- **THEN** they are notified that the trial is active with its end date and the credits granted

#### Scenario: Upgrade and its charge are separate facts

- **WHEN** a learner upgrades to a higher plan and is charged the difference
- **THEN** they are notified of the new plan and receive a separate payment receipt for the charge

#### Scenario: Subscription ends

- **WHEN** Stripe reports a subscription as deleted
- **THEN** the learner is notified that Premium has ended and that their sessions and notebooks remain available

### Requirement: Each notification carries a variant

Every notification SHALL be classified as success, warning or error according to its event, and that classification SHALL drive how it is presented and be usable as a filter.

#### Scenario: Positive money events are success

- **WHEN** a trial starts, a payment or top-up succeeds, a subscription starts, a plan is upgraded, or a cancelled subscription is resumed
- **THEN** the notification is classified as success

#### Scenario: Advance notices and endings are warnings

- **WHEN** a renewal is upcoming, a trial is ending soon, a downgrade is scheduled, or a subscription is cancelled or ended
- **THEN** the notification is classified as warning

#### Scenario: Money trouble is an error

- **WHEN** a payment fails or a plan price sync exhausts its automatic retries
- **THEN** the notification is classified as error

### Requirement: Notifications reach the right audience

Notices about an account SHALL go to that account's owner, plan-detail changes SHALL go only to subscribers who will renew under the new terms, and price-sync failures SHALL go to administrators.

#### Scenario: A learner sees only their own notices

- **WHEN** a signed-in learner opens the notification list
- **THEN** it contains only notifications belonging to their own account

#### Scenario: Only renewing subscribers hear about a plan edit

- **WHEN** an admin edits a plan that other accounts subscribe to
- **THEN** subscribers who will renew on that plan are notified and accounts that never subscribed receive nothing

### Requirement: The inbox lists notifications newest first

The `/notifications` page SHALL list the signed-in user's notifications newest first with their severity, details, action link and time, SHALL distinguish unread from read items without relying on colour alone, and SHALL page through older notices.

#### Scenario: Opening the inbox

- **WHEN** a signed-in user opens the notifications page
- **THEN** their newest notifications appear first with unread ones explicitly marked

#### Scenario: Older notices are reachable

- **WHEN** a user has more notifications than fit on one page
- **THEN** they can move to the older pages and still see them newest first

#### Scenario: Empty inbox

- **WHEN** a user has no notifications at all
- **THEN** the page says there is nothing to show instead of rendering an empty list

### Requirement: Notifications are filterable by variant

The inbox SHALL offer All, Errors, Warnings and Success filters, apply the chosen filter on the server, and show how many notifications exist in each variant regardless of which filter is active.

#### Scenario: Filtering to errors

- **WHEN** a user chooses Errors while the account also has successful notices
- **THEN** only error notifications are listed and the Errors total still counts every error notice on the account

#### Scenario: Nothing matches the filter

- **WHEN** a user chooses Errors and the account has none
- **THEN** the page states that there are no errors rather than showing an empty list

#### Scenario: Filter is part of the page address

- **WHEN** a user reloads or shares the notifications address with an error filter selected
- **THEN** the same filtered list opens without needing the bell

#### Scenario: Unknown variant requested

- **WHEN** a notification list request asks for a variant that does not exist
- **THEN** the request is rejected instead of returning an unfiltered list

### Requirement: Notifications are marked read

The system SHALL mark a notification read when the user follows its action or acknowledges it, SHALL support marking every unread notification read at once, SHALL be safe to repeat, and SHALL refuse to touch another user's notification.

#### Scenario: Following an action

- **WHEN** a user activates a notification's action link
- **THEN** the notification is marked read before the browser continues to the target

#### Scenario: Mark all as read

- **WHEN** a user chooses mark all as read
- **THEN** every unread notification on the account becomes read and the unread count falls to zero

#### Scenario: Marking twice

- **WHEN** the same notification is marked read again
- **THEN** nothing changes and no error is reported

#### Scenario: Another account's notification

- **WHEN** a request marks a notification that belongs to a different account
- **THEN** the request is refused and the notification stays unread

### Requirement: Alert-worthy events stay visible at the top of the app

Notifications flagged as alerts SHALL be pinned above page content on every screen until dismissed, presented with the same severity styling as the inbox, and their controls SHALL be keyboard reachable.

#### Scenario: Payment failure stays visible

- **WHEN** a learner's payment fails and they next open any page
- **THEN** an error alert states the failure and links to plan management until they dismiss it

#### Scenario: Ordinary notices are not pinned

- **WHEN** a renewal payment succeeds
- **THEN** the notice appears in the inbox without producing a top alert

#### Scenario: Dismissed alerts stay in the inbox

- **WHEN** a learner dismisses a pinned alert
- **THEN** the notification remains in their inbox marked as read

### Requirement: Repeated alerts collapse into one banner

Alerts describing the same recurring condition SHALL be pinned once, and dismissing one SHALL dismiss its duplicates so the same banner does not return.

#### Scenario: Retried payment failure

- **WHEN** Stripe retries the same unpaid invoice and the failure notice is sent again
- **THEN** only one alert is pinned and dismissing it clears every copy

#### Scenario: Separate edits stay separate

- **WHEN** an admin saves two distinct material edits to a plan
- **THEN** each edit pins its own alert

### Requirement: The bell surfaces unread notices

The app SHALL show a bell with an unread count in the learner chrome that previews the newest notifications and links to the full inbox.

#### Scenario: New notice raises the badge

- **WHEN** a notification is created for the signed-in user and they refresh or revisit the app
- **THEN** the bell count includes it

#### Scenario: Preview leads to the inbox

- **WHEN** a user opens the bell
- **THEN** the newest notifications are previewed with their severity styling alongside a link to the full list

### Requirement: Plan-detail change notices describe what subscribers get

When an admin materially changes a plan, the subscribers who will renew on it SHALL be told each change in human terms and that it takes effect from their next renewal.

#### Scenario: Price change

- **WHEN** an admin raises a plan's monthly price
- **THEN** renewing subscribers see the old and new price, that billing changes from their next renewal, and a link to manage their plan

#### Scenario: Benefit-only change

- **WHEN** an admin changes a plan's credits, tagline, description or feature list
- **THEN** subscribers are told what changed without any claim that they will be charged differently

#### Scenario: Internal-only edit stays silent

- **WHEN** an admin changes only a plan's activation, sort order or Stripe identifiers
- **THEN** no subscriber is notified

#### Scenario: Nothing material changed

- **WHEN** an admin saves a plan whose material fields are unchanged
- **THEN** no notification is sent

#### Scenario: Accounts that will not renew are excluded

- **WHEN** a plan changes while some subscribers are scheduled to cancel at period end, are incomplete, or are on a card-free trial
- **THEN** those accounts receive no plan-change notice

### Requirement: Notices never describe work that did not happen

A notification SHALL be created only after the change it describes is committed, and a replayed or duplicated source event SHALL NOT notify twice.

#### Scenario: Rolled-back change

- **WHEN** a billing write fails and is rolled back
- **THEN** no notification exists for it

#### Scenario: Replayed webhook

- **WHEN** Stripe delivers the same billing event more than once
- **THEN** the recipient is notified once

### Requirement: Upcoming-renewal notices are deduplicated and skip empty renewals

The system SHALL warn about an upcoming renewal once per subscription per billing period and SHALL stay silent for subscriptions that will not be billed.

#### Scenario: Nothing to bill

- **WHEN** an upcoming invoice for a subscription is for zero amount
- **THEN** no renewal-upcoming notice is sent

#### Scenario: Not renewing

- **WHEN** a subscription is scheduled to cancel at period end or is still trialing
- **THEN** no renewal-upcoming notice is sent

#### Scenario: Same period delivered twice

- **WHEN** the upcoming-invoice event for one period is processed more than once
- **THEN** the subscriber is warned about that renewal only once

### Requirement: Alerts that must not wait for background delivery

Trial-ending notices and administrator plan-sync failure alerts SHALL be delivered during the run that produces them so a stalled background queue cannot lose them.

#### Scenario: Trial notice records delivery

- **WHEN** the trial-ending sweep notifies a learner successfully
- **THEN** the account is recorded as notified and is not warned again for that trial

#### Scenario: Failed delivery is retried

- **WHEN** trial-ending delivery fails for an account
- **THEN** the account stays unrecorded so a later run retries it

#### Scenario: Admin alert during a queue outage

- **WHEN** a plan price move exhausts its retries while background delivery is unavailable
- **THEN** administrators still receive the failure notice immediately by email and in the app
