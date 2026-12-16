# Proposal

## Why

The admin finance dashboard can only show rolling windows (last 14 days, 8 weeks, or 12 months) tied to the trend granularity. An admin who wants to review a specific month, a stretch of months, or several years has no way to ask for it, and the CSV downloads silently truncate ranges longer than 366 days. The subscription cards also ignore the range entirely because no historical subscription figures exist.

## What Changes

- Replace the fixed rolling windows with explicit calendar ranges matched to the trend granularity:
    - **By day** → month picker (daily trend for the chosen month)
    - **By week** → month range picker (weekly trend across the chosen months, up to 24 months)
    - **By month** → year range picker (monthly trend across the chosen years, up to 10 years)
- Defaults are natural calendar defaults (current month, current month, current year); future months/years are not selectable and reversed ranges are normalised by swapping.
- Totals and the trend series cover the selected range; the range is part of the URL so a view can be reloaded and shared.
- **BREAKING**: the CSV exports stop truncating ranges at 366 days and cover exactly the selected range. A 10-year safety clamp replaces the old cap.
- Add nightly subscription snapshots so MRR, active subscribers, trial counts, and trial conversion can be reported for the selected range instead of only "as of today". No backfill of past dates is included; history begins with the first nightly snapshot.
- Add shadcn-vue based month and year picker controls to the finance page.

Out of scope: the margin, credit health, and risk sub-pages keep their existing `days`-based windows; no subscription CSV export is added; no backfill of historical subscription snapshots.

## Capabilities

### New Capabilities

- `admin-finance-reporting`: range selection, trend, totals, subscription metrics, and CSV exports for the admin finance dashboard.

### Modified Capabilities

None. No existing capability spec covers admin finance reporting.

## Impact

- Admin finance dashboard (`app/Http/Controllers/AdminFinanceController.php`, `app/Queries/FinanceOverview.php`, `app/Http/Resources/FinanceDashboardResource.php`) and the CSV export controller.
- New database table `daily_subscription_snapshots`, model, factory, migration, and a snapshot action invoked from the nightly `finance:aggregate` run.
- Frontend finance page, new picker components, shared finance types, and Wayfinder route helpers.
- Finance feature tests and new unit tests for range resolution and snapshot capture.
