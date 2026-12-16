# Admin Finance Reporting Specification

## Purpose

Lets an administrator review the finance dashboard's income, outcome, net profit, and subscription measures for a chosen calendar month, span of months, or span of years, and export exactly that range.

## Requirements

### Requirement: Granularity selects the range picker

The finance dashboard SHALL offer three granularities that each select a different calendar range: By day chooses one month, By week chooses an inclusive range of months, and By month chooses an inclusive range of years. The chosen granularity and range SHALL be encoded in the page URL so the view can be reloaded or shared.

#### Scenario: By day selects a month

- **WHEN** an admin opens the finance dashboard with granularity By day and month `2026-11`
- **THEN** the dashboard covers 1 November 2026 through 30 November 2026 with one trend row per day

#### Scenario: By week selects a month range

- **WHEN** an admin selects a By week month range of September 2026 through December 2026
- **THEN** the dashboard covers 1 September 2026 through 31 December 2026 with one trend row per week starting on Monday, clipped to the range edges

#### Scenario: By month selects a year range

- **WHEN** an admin selects a By month year range of 2024 through 2026
- **THEN** the dashboard covers 1 January 2024 through 31 December 2026 with one trend row per month

### Requirement: Range defaults and bounds

A request without valid range parameters SHALL use natural calendar defaults: the current month for By day and By week, and the current year for By month. Future months and years MUST NOT be selectable, a reversed range SHALL be normalised by swapping its ends, and ranges longer than the supported span SHALL be clamped. Supported spans are 24 months for By week and 10 years for By month.

#### Scenario: Defaults on first visit

- **WHEN** an admin opens the finance dashboard without range parameters for each granularity
- **THEN** By day and By week show the current month and By month shows the current year

#### Scenario: Future end is clamped

- **WHEN** an admin requests a range whose end is in a future month or year
- **THEN** the end is clamped to the current month or year

#### Scenario: Reversed range is swapped

- **WHEN** an admin requests a week-month range ending before it starts
- **THEN** the start and end are swapped and the dashboard renders the range in ascending order

#### Scenario: Oversized range is clamped

- **WHEN** an admin requests a By week range longer than 24 months or a By month range longer than 10 years
- **THEN** the dashboard is limited to the most recent supported span ending at the requested end

#### Scenario: Pickers prevent invalid selections

- **WHEN** an admin opens a month or year picker
- **THEN** future options are disabled and options that would reverse the range or exceed the supported span are disabled

### Requirement: Totals and trend follow the selected range

The summary totals (income, outcome, net profit, trial AI cost) and the trend table SHALL cover the same canonical range chosen by the picker. The trend SHALL omit buckets that begin after today so a current month or year does not render empty future rows. Changing granularity SHALL reset the range to that granularity's default.

#### Scenario: Totals use the selected range

- **WHEN** an admin selects November 2026 in By day
- **THEN** income, outcome, net profit, and trial AI cost sum only statement days from 1 to 30 November 2026

#### Scenario: Current period hides future buckets

- **WHEN** the selected range includes today and the range end is later than today
- **THEN** the trend shows only buckets that have started on or before today

#### Scenario: Switching granularity resets the range

- **WHEN** an admin switches from By month with years 2020–2023 to By day
- **THEN** By day opens on the current month

### Requirement: Exports cover the selected range

Both CSV downloads (transactions and daily summaries) SHALL cover exactly the canonical range shown on the dashboard, without the previous 366-day truncation. Export ranges SHALL be limited by a 10-year safety clamp, and each download SHALL record its export type and date range in the audit log.

#### Scenario: Multi-year export is complete

- **WHEN** an admin viewing By month for 2024 through 2026 downloads the daily CSV
- **THEN** the file contains rows from 1 January 2024 through 31 December 2026 and its filename names that range

#### Scenario: Export clamps extreme range

- **WHEN** a download is requested with a range longer than 10 years
- **THEN** the export is limited to the most recent 10 years ending at the requested end

#### Scenario: Export is audited

- **WHEN** an admin downloads either CSV
- **THEN** an audit entry records the export type and the canonical start and end dates

### Requirement: Subscription metrics are range-aware

MRR, active subscribers, and accounts on trial SHALL be reported as of the end of the selected range, using that day's snapshot, or live values when the range includes today. Trials started, trials converted, and conversion rate SHALL cover the selected range only. When the range precedes the first snapshot, these figures SHALL read zero and the dashboard SHALL state that subscription history begins at the first snapshot.

#### Scenario: Historical as-of figures

- **WHEN** an admin selects a past range whose end is a day with a snapshot
- **THEN** MRR, active subscribers, and on-trial figures match that day's snapshot and are labelled with that as-of date

#### Scenario: Current range uses live values

- **WHEN** the selected range includes today
- **THEN** MRR, active subscribers, and on-trial figures are the current live values labelled as of today

#### Scenario: Trial flow limited to the range

- **WHEN** the selected range starts after some trials began
- **THEN** trials started, trials converted, and conversion rate count only trials that started within the range

#### Scenario: Range before history exists

- **WHEN** the selected range ends before the first subscription snapshot
- **THEN** the subscription figures read zero and the dashboard notes that subscription history begins at the first snapshot

### Requirement: Nightly subscription snapshot

Each nightly finance aggregation SHALL record one subscription snapshot for the aggregated date, replacing any existing snapshot for that date. The snapshot SHALL hold end-of-day MRR, active subscriber count, on-trial count, and cumulative trials started and converted.

#### Scenario: Snapshot is written each night

- **WHEN** the nightly finance aggregation runs for a date
- **THEN** exactly one subscription snapshot exists for that date with the day's MRR, active subscribers, accounts on trial, and cumulative trial counters

#### Scenario: Rebuild replaces the snapshot

- **WHEN** the aggregation is re-run for a date that already has a snapshot
- **THEN** the existing snapshot is replaced rather than duplicated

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
