# Spec Delta

## MODIFIED Requirements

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
