# Operations

This file documents the app's custom Artisan commands and scheduled tasks: what each one does, when it runs, and how to run it by hand.

For external-service credentials and dashboard setup, see [SETUP.md](SETUP.md).

## Scheduler setup

The scheduled tasks below are registered in `routes/console.php`. They only run when Laravel's scheduler runs.

Queued work also needs a queue worker. Plan price changes move subscribers through the database queue, so keep `php artisan queue:work` running alongside the scheduler; without both the move stays pending and the Plans screen shows the remaining subscribers. Locally, run the worker in its own terminal. Failed moves retry with backoff and then wait for an admin's **Retry sync** on the Plans screen.

Billing notifications join that queued work: each one is pushed after the transaction it describes commits, so a stalled worker delays the email and the inbox row together and never shows a change that did not happen. The two notices that must not wait — the day-5 trial warning from `billing:notify-trials-ending` and the admin plan-price-sync failure alert — are sent during the run that produces them.

On a server, add one cron entry that runs every minute:

```bash
* * * * * cd /path-to-the-app && php artisan schedule:run >> /dev/null 2>&1
```

On a local Windows/Laragon machine, run the scheduler in a terminal while you work:

```bash
php artisan schedule:work
```

You can confirm what is registered and when it is due next with:

```bash
php artisan schedule:list
```

## Scheduled tasks

| When (app time) | Command                        | Purpose                                                                                                                                                                                                                                                       |
| --------------- | ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Daily 00:20     | `finance:aggregate`            | Rebuilds yesterday's daily finance report rows from the money ledger, AI usage and credit grants. Re-running a date replaces that date's rows; it does not edit history.                                                                                      |
| Daily 02:00     | `backup:database-daily`        | Creates the automatic daily database backup when the learner's backup schedule is switched on. A switched-off schedule is a no-op. Uses `App\Support\BackupSchedule` (keeps 5 copies).                                                                        |
| Daily 03:17     | `accounts:purge`               | Permanently removes accounts whose 7-day deletion window has passed. Accounts still inside the window are never touched.                                                                                                                                      |
| Daily 04:10     | `ai:sync-pricing`              | Compares active AI model rates with the versioned `pricing/ai-models.json` file. Applies only real rate changes; large jumps (over `billing.pricing_sync.jump_threshold`, default 50%) or a rise from zero are held for admin review and admins are notified. |
| Daily 05:10     | `finance:reconcile`            | Reads the day's Stripe balance transactions, records Stripe fees, and compares Stripe's view with the local ledger. A mismatch or failure alerts admins; it never rewrites history.                                                                           |
| Daily 09:00     | `billing:notify-trials-ending` | Sends the "trial ending soon" notice to learners whose card-free trial ends within the reminder window (`billing.trial.reminder_days`, default 2 days left) and who have no subscription and have not already been notified.                                  |
| Every 5 minutes | `plans:sync-pending-prices`    | Re-queues the subscriber price move for plans that still have pending superseded prices and no failure marker. Failed plans are skipped and wait for an admin's manual Retry sync.                                                                            |

All scheduled tasks use `withoutOverlapping()`, so a slow run does not start a second copy.

## Command reference

### `accounts:make-admin`

Promotes an existing account to the administrator role. This is the out-of-band way to create the first admin.

```bash
php artisan accounts:make-admin someone@example.com
```

- The account must already exist; the command never creates an account.
- The email is matched case-insensitively (accounts are stored lower-cased).
- Running it for an account that is already an admin is safe and changes nothing.

### `accounts:purge`

Permanently removes accounts whose deletion window has passed (7 days, `App\Support\AccountDeletionRules::GRACE_DAYS`). Scheduled daily at 03:17.

```bash
php artisan accounts:purge
```

- This is the only place that permanently deletes an account.
- Safe to run manually; it only touches accounts whose window has already passed.

### `ai:sync-pricing`

Syncs AI model pricing from the versioned price file (`billing.pricing_sync.source`, default `pricing/ai-models.json`). Scheduled daily at 04:10.

```bash
php artisan ai:sync-pricing
```

- Inserts a new `ai_models` rate row only when a rate actually changed; identical prices are a no-op.
- A change larger than the jump threshold, or a rise from zero, is blocked and reported to admins instead of being applied.
- An unreadable/invalid price file fails the run, leaves current rates unchanged, and notifies admins.
- To apply a new price deliberately: update `pricing/ai-models.json`, bump `version`, then run the command (or apply the rate on Admin → AI settings).

### `backup:database-daily`

Creates the automatic daily database backup when automatic backups are switched on. Scheduled daily at 02:00.

```bash
php artisan backup:database-daily
```

- The learner's switch decides whether it runs; when off, it exits successfully with a no-op message.
- A failed backup reports failure and stores nothing.
- The schedule keeps the most recent 5 copies (`App\Support\BackupSchedule::RETAINED_COPIES`).

This command is the app's scheduled wrapper around the Spatie backup package. The package also provides `backup:run`, `backup:list`, `backup:clean`, and `backup:monitor` for manual/operational use.

### `billing:notify-trials-ending`

Sends the day-5 "trial ending soon" notice — by email and as an inbox notice — during the run rather than on the queue. Scheduled daily at 09:00.

```bash
php artisan billing:notify-trials-ending
```

- Notifies only learners still on the generic trial, with no subscription, whose trial ends within the reminder window, and who have not already been notified.
- The notification stamp is saved after the notification is sent, so a failed send is retried on the next run.

### `finance:aggregate`

Aggregates one date of financial transactions, usage and credits into the daily finance report. Scheduled daily at 00:20 (yesterday).

```bash
php artisan finance:aggregate
php artisan finance:aggregate --date=2026-12-01
```

- `--date` accepts a `Y-m-d` date; defaults to yesterday.
- Re-running a date rebuilds that date's rows (useful after a late webhook or rate correction).

### `finance:reconcile`

Reconciles one date of the local money ledger with Stripe balance transactions. Scheduled daily at 05:10 (yesterday).

```bash
php artisan finance:reconcile
php artisan finance:reconcile --date=2026-12-01
```

- `--date` accepts a `Y-m-d` date; defaults to yesterday.
- Records Stripe fees and compares income, fees and refunds against the ledger.
- A mismatch or Stripe/read failure alerts admins and exits with failure; it never edits history to make totals agree.
- Requires valid Stripe credentials (see [SETUP.md](SETUP.md#stripe)).

### `plans:sync-pending-prices`

Re-queues pending plan subscriber price moves. Scheduled every 5 minutes.

```bash
php artisan plans:sync-pending-prices
```

- Dispatches `App\Jobs\MovePlanSubscribersToCurrentPrice` for each plan with an unarchived superseded price row and no failure marker.
- Plans marked failed are skipped until an admin chooses **Retry sync** on the Plans screen, so a stuck subscriber does not retry forever.
- A working queue worker and scheduler are required for queued moves to run.

### `practice:split-legacy-feedback`

One-off maintenance command that splits feedback saved before feedback entries existed into one entry per line.

```bash
php artisan practice:split-legacy-feedback
```

- Safe to run again; already-converted sessions are left alone.
- Not scheduled.

### `review:rebuild-schedules`

Recomputes every stored review schedule from the rating history.

```bash
php artisan review:rebuild-schedules
```

- Safe to run at any time. It only writes rows that disagree with the rating history, removes stale rows with no ratings behind them, and changes nothing when everything already matches.
- Not scheduled.

### `search:backfill`

Fills the normalised searchable text for topics, questions and feedback entries that were saved before search existed.

```bash
php artisan search:backfill
```

- Safe to run again; rows already up to date are left alone.
- Not scheduled. Run it after deploying the search feature to an existing database, or whenever older rows are missing search text.
