# Design

## Context

See `proposal.md` for motivation and `specs/admin-finance-reporting/spec.md` for the required behavior.

Current state:

- `AdminFinanceController` reads `period` and derives a rolling window (14 days / 8 weeks / 12 months ending now). `FinanceOverview::series()` builds bucket starts the same way, and `subscriptions()` computes MRR, active subscribers, on-trial, and all-time trial conversion live, ignoring the range.
- `AdminFinanceExportController::range()` accepts `from`/`to` and truncates any range longer than 366 days.
- `daily_financials` is rebuilt per date by `AggregateDailyFinancials`, invoked by the nightly `finance:aggregate` command. There is no subscription history table.
- Frontend has shadcn-vue primitives (`Popover`, `Button`, `Separator`, `RangeCalendar`), `@internationalized/date`, and Wayfinder route helpers. No shadcn month/year picker exists.

## Goals / Non-Goals

**Goals:**

- One range model shared by the dashboard, the trend, exports, and subscription metrics.
- URL-addressable ranges with lenient, deterministic normalisation.
- Range-aware subscription metrics backed by nightly snapshots, with no backfill required.
- Reusable month and year picker components built only from existing shadcn-vue primitives.

**Non-Goals:**

- No backfill of `daily_subscription_snapshots`; history begins with the first nightly run after deploy.
- No changes to the margin, credit health, or risk pages (they keep `days`).
- No live statement computation: totals and trend still read `daily_financials`, so today's activity appears the morning after aggregation, as it does now.
- No new frontend or backend dependencies.

## Decisions

### 1. FinancePeriod enum and FinanceRange value object

Add `App\Enums\FinancePeriod` (Day, Week, Month) owning the value strings (`day`, `week`, `month`), default range, maximum span (unbounded for Day, 24 months for Week, 10 years for Month), query-parameter names, and trend column label. Replaces the string `period` contract in controller, query, resource, and frontend types.

Add `App\Support\FinanceRange` (`final readonly`) holding the resolved period, canonical `from`/`to`, and normalised selection (`month`, `fromMonth`/`toMonth`, `fromYear`/`toYear`). Responsibilities:

- `resolve(FinancePeriod, query array, now, ...)`: parse; fall back to defaults on missing/invalid values; clamp future end to current month/year; swap reversed ends; clamp span to the period maximum ending at the requested end.
- `buckets()`: ordered bucket list `{key, start, end, label}` for the trend. Day = each calendar day; Week = week starts (Monday, Carbon default) clipped to month-range edges; Month = each calendar month. Day/Month buckets run to the canonical range end; the trend query omits buckets whose start is after today.
- `from`/`to` are always the full calendar bounds (month start..month end, first month start..last month end, Jan 1..Dec 31) so dashboard and exports agree.

Alternative considered: client sends arbitrary `from`/`to`. Rejected because range meaning would drift between page and exports and odd partial periods (mid-month starts) would be representable.

### 2. Query validation in a FormRequest

Add `App\Http\Requests\FinanceRangeRequest` that reads `period`, `month`, `from_month`, `to_month`, `from_year`, `to_year`, validates their shapes, and returns the resolved `FinanceRange`. Invalid values fall back to defaults instead of a 422/redirect because these are GET navigation filters; the request class owns all parsing and validation so the controller stays thin. The controller passes the range to `FinanceOverview` and `FinanceDashboardResource`, and records the canonical range in the audit properties.

### 3. Trend series built from range buckets

Replace `FinanceOverview::series(string $period, CarbonImmutable $now)` with `series(FinanceRange $range, CarbonImmutable $today)`:

- Fetch `daily_financials` rows between `range.from` and `range.to` (existing `betweenDates` scope).
- Assign each row to the bucket containing its date and sum income and outcome.
- Return points `{key, label, income_cents, outcome_cents, net_cents}` where `key` is the bucket start date so the Vue table has a stable key.
- Omit buckets starting after `today`.

`totals($from, $to)` is unchanged and called with `range.from`/`range.to`.

### 4. Daily subscription snapshots

New table `daily_subscription_snapshots`:

| Column                                        | Purpose                            |
| --------------------------------------------- | ---------------------------------- |
| `date` (unique)                               | Snapshot day (app timezone)        |
| `mrr_cents`, `active_subscribers`, `on_trial` | End-of-day point-in-time values    |
| `trials_started`, `trials_converted`          | Cumulative totals as of end of day |
| timestamps                                    | Standard                           |

New `App\Models\DailySubscriptionSnapshot` with factory. New `App\Actions\Finance\SnapshotSubscriptionMetrics::handle(CarbonImmutable $date)` computes values as of `$date->endOfDay()` using the same definitions the dashboard uses today (active/trialing subscriptions not ended, plan price lookup for MRR, distinct users for active subscribers, `trial_ends_at > asOf` for on-trial, cumulative trial users and those with subscriptions), then upserts/replaces the row for that date inside a transaction. `AggregateDailyFinancialsCommand` calls it right after `AggregateDailyFinancials::handle()` for the same date, so the existing nightly schedule covers it and `--date` rebuilds it.

Alternative considered: deriving history from `subscriptions` and `users` timestamps on read. Rejected because Cashier rows do not preserve past status/price transitions; snapshots capture the state when it was true.

### 5. Range-aware subscription metrics

`FinanceOverview::subscriptions(FinanceRange $range, CarbonImmutable $today)` returns:

- `as_of`: `today` when `range.to >= today`, otherwise `range.to`.
- Point-in-time figures (`mrr_cents`, `active_subscribers`, `on_trial`): live computation when the range includes today; otherwise the latest snapshot with `date <= range.to`; zeros if none.
- Flow figures (`trials_started`, `trials_converted`): cumulative counters at range end minus cumulative counters as of the day before `range.from`. Range end uses a snapshot `<= range.to`, or live cumulative values when the range includes today. A missing baseline counts as zero; differences are clamped at zero. `conversion_rate = started > 0 ? converted / started : 0`.
- `history_starts_at`: earliest snapshot date, or null, so the UI can show the "history begins" note and empty state.

`FinanceDashboardResource` adds `range.label` (human-readable), echoes the normalised picker selection, adds the bucket `key`, includes `subscriptions.as_of` and `subscriptions.history_starts_at`, and keeps `period` as the enum value string.

### 6. Exports

`AdminFinanceExportController::range()` keeps `from`/`to`, invalid-date fallback, end-of-day normalisation, and swap. The 366-day truncation is replaced with a 10-year clamp ending at `to` (`from = max(from, to->subYears(10))`), matching the widest picker span. Audit, filename, and formula-safe cells are unchanged. The page's export links already send `range.from`/`range.to`, which are now canonical.

### 7. Picker components

Add under `resources/js/components/finance/`:

- `MonthPicker.vue` — shadcn `Popover` + `Button` trigger showing "December 2026". Content: previous/next year buttons around the year, and a 3×4 grid of month `Button`s. Props: `modelValue` (`YYYY-MM`), `min`, `max`. Options outside bounds are disabled.
- `YearPicker.vue` — same pattern with a year grid and `min`/`max`.
- `FinanceRangePicker.vue` — renders the control for the active period: one `MonthPicker` (Day), two `MonthPicker`s for from/to (Week), two `YearPicker`s for from/to (Month). It computes bounds (past/current only, ordering, max span) and emits the selection.

`Finance.vue` owns the query state: selecting a value calls `router.get(financeIndex.url(), query, { preserveScroll: true })`; changing period navigates with that period's default range. The range caption comes from `range.label`; the trend header uses the period label; the table key uses `bucket.key`. Subscription cards show "As of {as_of}" for point-in-time values and describe flow metrics as within the selected range; when `history_starts_at` is null or the as-of snapshot is missing, show the history note and zeros. No new dependency: month/year formatting uses `Intl.DateTimeFormat`, and keys remain plain strings.

Alternative considered: reusing `RangeCalendar`. It only selects days, so month/year selection would require workarounds; simple popover grids are clearer and accessible with existing primitives.

## Risks / Trade-offs

- [Historical snapshot accuracy depends on current subscription rows when rebuilt] → Snapshots are written once per night and only replaced by an explicit `--date` rebuild; no backfill is expected, and the app is pre-release.
- [Today's snapshot does not exist yet] → Ranges including today use live values labelled "As of today"; past ranges rely solely on stored snapshots.
- [Cumulative trial counters may not map exactly to legacy all-time definitions] → The action reuses today's subscription/trial definitions so the latest snapshot equals the previous live figures at that moment.
- [Wide ranges load more `daily_financials` rows] → Span caps (10 years, 24 months) bound rows to a few thousand at most; grouping stays in PHP for SQLite/MySQL parity.
- [Existing tests and frontend types assume the `period` union and rolling windows] → Update `AdminFinanceReportsTest` expectations, `resources/js/types/finance.ts`, and regenerate Wayfinder helpers as part of the change.

## Migration Plan

1. Add the `daily_subscription_snapshots` table, model, factory, action, and tests; hook the action into the nightly command.
2. Introduce `FinancePeriod`, `FinanceRange`, `FinanceRangeRequest`; switch controller, query, resource, and exports; update PHP tests.
3. Add picker components and update `Finance.vue` and types; regenerate Wayfinder helpers.
4. Run Rector, Pint, PHPStan, Pest, and frontend checks; do a browser pass over each granularity and both exports.

Rollback: drop the new table and revert the controller/query/export/UI changes; no existing tables are altered. Old export URLs with `from`/`to` continue to work.
