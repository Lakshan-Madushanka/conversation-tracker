# Tasks

## 1. Subscription snapshots

- [x] 1.1 Add the `daily_subscription_snapshots` migration (unique `date`, `mrr_cents`, `active_subscribers`, `on_trial`, `trials_started`, `trials_converted`), `DailySubscriptionSnapshot` model with casts, and factory; verify with `php artisan migrate:fresh` and a factory-backed model test.
- [x] 1.2 Implement `SnapshotSubscriptionMetrics` to compute end-of-day MRR, active subscribers, on-trial, and cumulative trials started/converted and replace the row for a date in a transaction; verify with feature tests covering first write, re-run replacement, and the computed figures.
- [x] 1.3 Call `SnapshotSubscriptionMetrics` from `AggregateDailyFinancialsCommand` after aggregation for the same date; verify a command test confirms the snapshot exists for the aggregated date and for a `--date` rebuild.

## 2. Range resolution

- [x] 2.1 Add the `FinancePeriod` enum (Day/Week/Month) with query-parameter names, default range, maximum span (24 months, 10 years), and trend label; verify with unit tests for each case.
- [x] 2.2 Implement the `FinanceRange` support object: resolve defaults, invalid fallback, future clamping, reversal swap, span clamping, calendar-aligned `from`/`to`, buckets (day/week/month with clipping and labels), and readable range label; verify with unit tests covering every scenario in the spec's range requirements.
- [x] 2.3 Add `FinanceRangeRequest` to parse and validate `period`, `month`, `from_month`, `to_month`, `from_year`, `to_year` and return a `FinanceRange`; verify malformed and missing parameters fall back to defaults.

## 3. Dashboard, exports, and subscription metrics

- [x] 3.1 Replace `FinanceOverview::series()` with range buckets (stable bucket key, omit buckets starting after today) and replace `subscriptions()` with snapshot-backed as-of and flow figures including live today fallback, zero baseline, and `history_starts_at`; verify with query/feature tests for past, current, and before-history ranges.
- [x] 3.2 Update `FinanceDashboardResource` to expose canonical range, range label, echoed picker selection, bucket keys, `subscriptions.as_of`, and `history_starts_at`; verify via an Inertia assertion test.
- [x] 3.3 Wire `AdminFinanceController` to `FinanceRangeRequest`, pass the range through, and record canonical from/to in the view audit; verify feature tests for defaults per period, selected ranges, clamping, swapping, and unauthorized access.
- [x] 3.4 Update `AdminFinanceExportController::range()` to remove the 366-day truncation and clamp at 10 years ending at `to`; verify feature tests for a multi-year daily export, extreme-range clamping, and audit entries.
- [x] 3.5 Update `AdminFinanceReportsTest` expectations for the new payload and add range/export/snapshot coverage; verify the finance feature tests pass.

## 4. Picker UI and finance page

- [x] 4.1 Build `MonthPicker.vue` and `YearPicker.vue` from shadcn `Popover` and `Button` with bounded options (min/max, disabled future/out-of-range) and accessible labels; verify with `npm run types:check` and a keyboard/browser pass.
- [x] 4.2 Build `FinanceRangePicker.vue` rendering one month picker (By day), two month pickers (By week), or two year pickers (By month) with ordering and span bounds; verify each mode renders the right control and disables invalid options in the browser.
- [x] 4.3 Update `resources/js/types/finance.ts` and `Finance.vue`: navigate via Inertia with range query params, reset range on granularity change, show the range label and period-aware trend header using bucket keys, and add as-of/range captions plus the history note on subscription cards; verify with `npm run check`, `npm run types:check`, and a browser pass over all three modes.
- [x] 4.4 Confirm both CSV links track the selected range after changing period and picker values; verify each downloaded file matches the displayed range, including a multi-year By month selection.

## 5. Integration checks

- [x] 5.1 Run `composer rector`, `vendor/bin/pint --dirty --format agent`, `composer types:check`, and `php artisan test --compact`; verify all pass.
- [x] 5.2 Run `npm run check` and `npm run types:check`; verify both pass.

## Workflow follow-up

- Archive the change after review and sign-off.
