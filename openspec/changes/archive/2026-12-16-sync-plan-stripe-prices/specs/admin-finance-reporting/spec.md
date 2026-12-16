# Spec Delta

## ADDED Requirements

### Requirement: MRR values each subscription at its own price amount

MRR SHALL value every active subscription at the amount of the Stripe price that subscription is currently on. When a plan's catalogue price changes, subscribers still on a superseded price SHALL contribute that price's amount until they are moved, and subscribers on the new price SHALL contribute the new amount.

#### Scenario: Subscriber on a superseded price keeps the old amount

- **WHEN** a plan's catalogue price changes from $5.00 to $6.00 and one active subscriber is still on the $5.00 price
- **THEN** the finance dashboard and the nightly snapshot count that subscriber as 500 cents of MRR, not 600

#### Scenario: Mixed prices on one plan sum honestly

- **WHEN** one subscriber has moved to the new $6.00 price and another remains on the $5.00 price
- **THEN** the plan contributes 1100 cents of MRR in total

#### Scenario: All subscribers moved uses the new amount

- **WHEN** every subscriber on the plan has been moved to the $6.00 price
- **THEN** each contributes 600 cents of MRR
