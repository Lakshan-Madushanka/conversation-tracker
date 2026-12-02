# Export and Backup — F7 Quality Report

| Item             | Detail                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Feature          | F7 Export and backup (spreadsheet export of saved data, plus on-demand and scheduled database backup with stored history and retention)                                                                                                                                                                                                                                                                                                                                                                                  |
| Date             | 2 December 2026                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| Environment      | Windows, local Laravel app; PHP 8.5.6, Laravel 13.36.0, Inertia 3, Vue 3.5, Tailwind 4.1, shadcn-vue, SQLite; `spatie/laravel-backup` 10.5.1, `openspout/openspout` 5.15.4                                                                                                                                                                                                                                                                                                                                               |
| Sources of truth | `design/spec.md`, `design/features.md`, `design/features/feature-F7-Export and backup.md` (primary)                                                                                                                                                                                                                                                                                                                                                                                                                      |
| Dataset          | Seeded showcase from `ExportShowcaseSeeder` (sessions, notebooks, topics, entries, marks, review history, custom reviews and attempts), plus archived sessions and a remembered preference; the real-dump tests move the connection to a file-backed SQLite database and restore each archive into a fresh one                                                                                                                                                                                                           |
| Result           | All 44 feature requirements are covered. Four learner-visible defects were fixed: a server-side export failure returned a framework 500 instead of a calm retry, the coverage summary did not visually separate "included" from "omitted", a flashed database-backup error was not reflected after navigation, and two backup runs close together could share the package's temporary folder and corrupt each other. Re-checked: 1,207 PHP tests, 1,141 JavaScript tests, Rector, Pint, PHPStan and `vp check` all pass. |
| Repository       | Branch `export/qa`, HEAD `7ce43e9`. This pass is **uncommitted**: 11 modified files and one new exception class (listed in section 6.4). No dependency, feature or product document was changed.                                                                                                                                                                                                                                                                                                                         |

**Verdict in one paragraph:** F7 does what the feature document describes. The spreadsheet export produces a real `.xlsx` through the learner's own route, names its scope in the file name and in an `Export info` sheet, keeps session and notebook identity separate, continues long text onto following rows instead of cutting it, writes learner text as literal cells, and never stores the workbook on the server. The database backup produces a genuine dump that restores every row, stores it privately, lists it with date and size, downloads it again through a UUID route, keeps five copies and runs daily when switched on; a failed dump stores nothing and leaves the shared last-backup date alone. The four fixes above close the honesty and safety gaps found in this pass, including the one real corruption risk: `spatie/laravel-backup` empties one shared temporary folder at the start of each run, so overlapping runs could delete each other's files. What remains is evidence (no live browser, device or screen-reader pass), the deliberate single-learner scope with no authentication, and the shared date moving when the download response starts rather than when the browser finishes receiving it.

---

## 1. Summary

### 1.1 What was in scope

- The Settings Export screen (`/settings/export`): both panels, all six export scopes, the two session-state options, the coverage summary, progress, success and failure feedback.
- The spreadsheet download (`POST /settings/export/download`): workbook layout, scope handling, long-text continuation, passive text, empty-account behaviour, and the shared last-backup date.
- The database backup (`POST /settings/backup`): one real dump, the private stored copy, the download, the shared date, and the "nothing was saved" path.
- Stored-copy history, re-download, confirmed removal, five-copy retention and the missing-file state.
- The daily schedule: switch, expected date, current/missed/failed states, and the scheduled run itself.
- Consistency, accessibility, responsiveness, light/dark mode, reliability and data safety for those screens and endpoints.

### 1.2 What was out of scope

- Restore and import. The feature document puts both outside F7.
- Multi-user accounts: the app has one learner and no `user_id` anywhere. "Signed-in learner" currently means "whoever can reach the app".
- Changing the export contract, the five-copy limit, or the workbook layout. This pass fixes defects and gaps in what is already built.
- Files on storage, background uploads and offline backup creation, which the document excludes.

### 1.3 What was verified, and how

`Tested` means executed by an automated test through the route the learner uses. `Reviewed` means read and reasoned about; it is called out wherever it stands in for a test.

| Journey / behaviour                                           | Evidence                                                                                      |
| ------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| Settings opens one screen offering both download paths        | `SessionExportTest`, `PagesTest`, `BackupHistoryTest`, source review of `settings/Export.vue` |
| A sessions-only export is a real, complete, safe workbook     | `SessionExportTest`                                                                           |
| An all-data export carries sessions, notebooks and history    | `AllDataExportTest`, `ReviewHistoryExportTest`                                                |
| A one-collection export mirrors Collections and keeps scopes  | `CollectionExportTest`                                                                        |
| Long text continues instead of being cut; formulas stay inert | `SessionExportTest`, `AllDataExportTest`, `CollectionExportTest`                              |
| Empty account gets a valid file, never a false success        | `SessionExportTest`, `AllDataExportTest`                                                      |
| A failed export is calm, retryable and moves no date          | `SessionExportTest` (failure path, updated in this pass)                                      |
| Exporting writes no learning data                             | `SessionExportTest`, `AllDataExportTest`, `ReviewHistoryExportTest`                           |
| A database backup is one real dump that restores every row    | `DatabaseBackupTest` (dump unpacked and replayed into a fresh database)                       |
| A failed dump stores nothing and moves no date                | `DatabaseBackupTest`                                                                          |
| Two backups close together never share a file or folder       | `DatabaseBackupTest` (separate names), new lock test (busy message)                           |
| Stored history, re-download, removal, retention, missing file | `BackupHistoryTest`                                                                           |
| Schedule switch, daily run, missed and failed runs            | `BackupHistoryTest`, `DatabaseBackupTest`                                                     |
| Both panels' copy, states, marker flow and props              | `ExportPanel.test.ts`, `DatabaseBackupPanel.test.ts`                                          |
| Mobile-first layout, labels, names, focus and live regions    | Component tests plus source review (no live device or screen-reader pass; see 4.4)            |

### 1.4 Method and confidence

| Area                    | Method                                                                   | Confidence                                       |
| ----------------------- | ------------------------------------------------------------------------ | ------------------------------------------------ |
| Behaviour               | Pest feature tests through the HTTP routes; Vitest component tests       | High for the covered journeys                    |
| Real dump and restore   | Dump downloaded through the controller, unpacked, replayed into SQLite   | High for the SQLite driver on this machine       |
| Workbook contents       | Downloaded through the route, unpacked with the same reader the app uses | High                                             |
| Accessibility structure | DOM assertions, attributes and source review                             | Medium-high; no real assistive technology        |
| Keyboard and focus      | Focus styles, dialog autofocus and source review                         | Medium; no live Tab traversal                    |
| Responsive layout       | Tailwind breakpoints and shared card patterns, source review             | Medium; no device pass                           |
| Light/dark              | Shared tokens and components, source review                              | Medium-high; no computed-colour check            |
| Data safety             | Transaction-rolled-back timing, real restore, no-write tests             | High for this local database                     |
| Concurrency             | Cache lock with a blocked second run, asserted through the HTTP route    | High for the lock; not a two-process stress test |

---

## 2. Requirement coverage

Legend: **Test** = pinned by an automated test through the learner's route; **Review** = verified by reading the implemented path and its copy, with no dedicated test.

### 2.1 Access and scope (requirements 1–7)

| #   | Status | Evidence                                                                                                                                                       |
| --- | ------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Test   | `settings/Export.vue` renders `ExportPanel` and `DatabaseBackupPanel`; `SessionExportTest` opens the panel; `PagesTest` smoke-tests the page.                  |
| 2   | Review | Both card descriptions say the data is the learner's (`Your data is yours…`, `kept on this server and downloaded to you`).                                     |
| 3   | Test   | Six scopes are offered, including all data, sessions only and four collections; the database backup is a separate action with no scope.                        |
| 4   | Test   | The panel renders the `included` and `omitted` lines for the chosen scope before submit; `ExportPanel.test.ts` asserts the copy per choice.                    |
| 5   | Test   | `AllDataExportTest` carries sessions, notebooks, shared topics, entries and the history sheets in one file.                                                    |
| 6   | Test   | `SessionExportTest` and `AllDataExportTest` assert the info sheet names the scope and states that notebooks are omitted from a sessions-only file.             |
| 7   | Test   | `CollectionExportTest` keeps a session word and the same spelling in two notebooks as three items; `AllDataExportTest` refuses to merge matching text by kind. |

### 2.2 Included data (requirements 8–18)

| #   | Status | Evidence                                                                                                                            |
| --- | ------ | ----------------------------------------------------------------------------------------------------------------------------------- |
| 8   | Test   | `SessionExportTest` covers topics, dates, finished/unfinished status, questions, answers, every feedback kind and overall feedback. |
| 9   | Test   | Archived sessions are exported with `Archived = Yes`; unfinished sessions keep `Unfinished`.                                        |
| 10  | Test   | `AllDataExportTest` covers notebook names, topics, rich descriptions, entries and scoped identities.                                |
| 11  | Test   | Stars, statuses and personal notes land on the correct scoped item; unmarked items stay empty.                                      |
| 12  | Test   | Schedules (`Due on`, `Last rating`, `Times rated`) and declined suggestions attach to the correct scope.                            |
| 13  | Test   | `ReviewHistoryExportTest` keeps rating history in `Review history`, named by review and item, and out of the attempt sheet.         |
| 14  | Test   | Custom reviews, membership and attempt snapshots are exported on their own sheets.                                                  |
| 15  | Test   | A snapshot whose source was deleted keeps the `Deleted` indication; the Deleted row is not relinked to matching text elsewhere.     |
| 16  | Test   | Session and notebook scopes stay separate across identical spellings, kinds and meanings.                                           |
| 17  | Test   | Long descriptions, meanings, examples, notes and snapshots continue on following rows with a `Part` column; nothing is truncated.   |
| 18  | Test   | A long collection exports across more than one 100-row page; repeated notebook rows and duplicate grammar notes remain distinct.    |

### 2.3 Download and confirmation (requirements 19–26)

| #   | Status | Evidence                                                                                                                                                     |
| --- | ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 19  | Test   | One clearly labelled `Download` submit; scope is a required choice, and a GET to the download route is refused.                                              |
| 20  | Test   | The response is a real `.xlsx` opened and inspected by the workbook reader.                                                                                  |
| 21  | Test   | The file is sent as an attachment with the scope's file name; the panel confirms only after its marker cookie appears, never on submit.                      |
| 22  | Test   | The success line and toast name the real file; the date below the button is reloaded from the server after confirmation.                                     |
| 23  | Test   | `SessionExportTest` records the shared date only once the file is ready; `DatabaseBackupTest` and the daily-run test prove the same date covers both paths.  |
| 24  | Test   | An unbacked-up account shows `No backup yet.`; no sample date anywhere.                                                                                      |
| 25  | Test   | A part-way export failure redirects with `export_error`, stores no workbook, moves no date and offers the Download button as the retry (fixed in this pass). |
| 26  | Test   | Export, all-data and review-history tests assert source content, marks, schedules and review rows are unchanged; only the metadata setting is written.       |

### 2.4 Database backup and schedule (requirements 27–40)

| #   | Status | Evidence                                                                                                                                                                         |
| --- | ------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 27  | Test   | The database action is a separate form with its own label, description and icon, below the export panel.                                                                         |
| 28  | Review | The panel states the copy is the whole database, names what it holds, and says it is not limited to the chosen export scope.                                                     |
| 29  | Test   | One post stores one verified file and downloads that same file; the stored row and the download name match.                                                                      |
| 30  | Test   | The whole database is dumped; the restore matches every table's row count and keeps the archived session and saved words readable.                                               |
| 31  | Test   | Comparing learning tables before and after a backup shows no change; only backup metadata rows are written.                                                                      |
| 32  | Test   | The switch writes the learner's choice and the panel shows it straight away.                                                                                                     |
| 33  | Test   | The daily command stores the same kind of copy, with `source = scheduled`, in the same list, and moves the shared date.                                                          |
| 34  | Test   | Missed and failed runs show the expected date and leave the shared date on the last real success.                                                                                |
| 35  | Test   | Copies are listed newest first with date, size label and source; each available copy downloads again through its UUID route.                                                     |
| 36  | Test   | Five copies are kept, the limit is stated, and the oldest file and row are removed when a sixth arrives. A missing file does not consume a slot.                                 |
| 37  | Test   | Removal opens a confirmation that names the copy, then deletes only that copy; cancelling changes nothing.                                                                       |
| 38  | Test   | The file lives on the private disk and is served only by `{backup:public_id}`; an unknown UUID is 404 and a guessed storage path is 403/404. No authentication exists — see 4.1. |
| 39  | Test   | Success shows the real name and date; a failed dump shows a calm reason with a retry and leaves the date unchanged.                                                              |
| 40  | Test   | Switching off stops new runs, deletes nothing and leaves stored copies listed.                                                                                                   |

### 2.5 Experience (requirements 41–44)

| #   | Status | Evidence                                                                                                                                                                        |
| --- | ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 41  | Review | Panels use wrapping flex rows, fluid cards and `min-w-0`/`break-all`; no fixed widths. No live device pass was run.                                                             |
| 42  | Test   | Inputs are wrapped in labels with visible text; icon-only controls carry `aria-label`; focus-visible rings are present; the removal dialog autofocuses Cancel.                  |
| 43  | Test   | Progress, success and failure use `role="status"`/`role="alert"`; the schedule message is a live region; the coverage section now announces scope changes (fixed in this pass). |
| 44  | Review | Long file names use `break-all`, sizes are formatted with units, and lists use real list/heading structure.                                                                     |

---

## 3. Fixes made (by area)

### 3.1 The export failure is a calm screen, not a framework 500

- **Problem:** if `BuildExportFile` threw (a full temp directory, a writer error), the exception escaped the controller. The learner got Laravel's error page, no retry and no explanation — against requirements 25 and 39 and the "failed generation" edge case.
- **Change:** `ExportController::download` catches `Throwable`, reports it, and redirects to `settings.export` with an `export_error` flash. The screen passes `export_error` through `settings/Export.vue` to `ExportPanel.vue`, which shows a destructive alert; the existing Download button is the retry. `SessionExportTest` now asserts the redirect, the message, that no workbook is left behind and that the last-backup date does not move.
- **Result:** every export failure ends on the screen that can retry it, and no failed run can look like a success.

### 3.2 The coverage summary separates what is in from what is out

- **Problem:** included and omitted lines were one flat list, with omissions at the bottom where they are easy to miss. Requirements 4, 6 and 44 ask the coverage to be unmistakable.
- **Change:** `ExportPanel.vue` now has a "What this file holds" list, then a separate "Not included" heading and list, with the long-text note kept beside the included lines. The section carries `aria-live="polite"`, so changing scope announces the new coverage instead of leaving a screen-reader user to hunt for it.
- **Result:** the screen's promise and the workbook's `Includes`/`Not included` rows still come from the same `ExportScope` copy.

### 3.3 A server-flashed backup error now reaches the panel

- **Problem:** `DatabaseBackupPanel.vue` copied `props.backupError` into a local ref once. After an Inertia navigation that delivered a new error (removing a copy, or the new busy message), the alert could keep the old value or no value at all. The interval handle was also named `watch`, which is confusing in a component that watches props.
- **Change:** the panel watches `props.backupError`, updates the message, and clears the success text when an error arrives. The interval handle is now `timer`.
- **Result:** the panel shows the server's reason, not a stale one, and the marker watcher is clearly separate from the prop watcher.

### 3.4 Two database backups can no longer corrupt each other (this pass)

- **Problem:** the package empties one shared temporary folder at the start of every run (`backup-temporary-project` → `storage/app/backup-temp`). Unique file names already gave each run its own archive, but two overlapping runs — manual vs scheduled, or two quick manual clicks — could delete each other's dump files mid-write and produce a corrupt or missing copy. The scheduled command used `withoutOverlapping()`, but the manual route did not share that lock.
- **Change:** `CreateDatabaseBackup` now takes a cache lock (`database-backup-run`, 15-minute TTL) around dump, store and prune. A second run waits up to 3 seconds in real time (measured with `microtime()`, not the framework's Carbon-based `block()`), then throws the new `DatabaseBackupBusyException`. `DatabaseBackupController` turns that into a calm message with a retry; `RunScheduledDatabaseBackup` records a busy scheduled run as a failed attempt rather than pretending it happened.
- **Result:** only one run ever uses the shared folder. Unique names still make `never overwrites one run with another asked for at the same moment` true, and the second run either waits or says so, as edge case 59 allows.

### 3.5 Test coverage added or strengthened

| File                                                    | Added or strengthened                                                                                          |
| ------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| `tests/Feature/DatabaseBackupTest.php`                  | A held lock makes the manual route refuse with the busy message, store nothing and leave the shared date alone |
| `tests/Feature/BackupHistoryTest.php`                   | A scheduled run that finds a backup in progress is recorded as a failed attempt and moves no date              |
| `tests/Feature/SessionExportTest.php`                   | The part-way export failure now expects the redirect, the flashed error and the panel prop, not a 500          |
| `resources/js/components/__tests__/ExportPanel.test.ts` | Mount props carry `exportError: null`, keeping the panel contract explicit                                     |

No test was deleted or weakened.

---

## 4. Issues not fixed

| #   | Severity | Issue                                                                                                                                                                                                                                                                                    | Recommendation                                                                                                                                            |
| --- | -------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 4.1 | Medium   | There is no authentication and no `user_id`. Requirement 38's "signed-in learner" is not enforced: anyone who can reach the server can use both download paths. Stored copies are still private at rest and only reachable through UUIDs.                                                | Acceptable for a single-learner local app. Add authentication and per-learner scoping before hosting or sharing.                                          |
| 4.2 | Low      | The shared last-backup date is written when the file is ready / the response starts, not when the browser finishes receiving it. A connection that dies mid-transfer moves the date although the learner may not hold the file. A native download gives the server no completion signal. | Accept and keep the copy on the server, or record the date only for database backups (which are stored server-side) and label export dates as "prepared". |
| 4.3 | Low      | A second manual backup waits only 3 seconds, then refuses. On a large database with a slow dump, the learner sees "already running" and must retry after the scheduled or manual run finishes.                                                                                           | Raise the wait, or queue the request and show "waiting for the run in progress" if backups ever grow past a few seconds.                                  |
| 4.4 | Medium   | No live browser, real device, Firefox/Safari or screen-reader pass was run. Focus, announcements, contrast and no-sideways-scroll behaviour are covered by tests and source review only.                                                                                                 | Run one manual pass (Chrome at 375 px, one phone, NVDA or VoiceOver) before calling accessibility verified.                                               |
| 4.5 | Low      | A crashed run leaves the backup lock in place for up to 15 minutes. Manual attempts in that window are refused as "already running" even though nothing is running.                                                                                                                      | Accept (a crash mid-dump is rare), or clear the lock from a maintenance command.                                                                          |
| 4.6 | Low      | On Windows, retention cannot delete a file another process holds open; the row is deleted anyway after the failure is reported, which can leave an orphan file. Downloads themselves are safe because they copy to a temp file first.                                                    | Accept for this app, or delete the row only after the file delete succeeds.                                                                               |
| 4.7 | Low      | A process that dies between writing an export and `deleteFileAfterSend()` can leave a workbook in `storage/framework/tmp/exports`. It is outside the served disk but can accumulate.                                                                                                     | Add an occasional prune of that folder, or rely on deployment temp cleanup.                                                                               |
| 4.8 | Low      | The feature document's header still says `Status: planned` and that it is "not evidence that export or backup has been implemented", which is no longer true. It is harmless to the app but misleading to a reader.                                                                      | Update the status line and `design/features.md` when F7 is signed off.                                                                                    |
| 4.9 | Low      | The flashed `backup_notice` (removal or schedule change) is not dismissible and stays visible until the next full visit; a later successful backup does not clear it.                                                                                                                    | Clear the notice when a new backup run starts, or make the alert dismissible.                                                                             |

---

## 5. Differences from the documents (decisions to verify)

| #   | Decision taken                                                                                     | What the documents say / imply                                                                                                                  | Why                                                                                                                                     | Action for the product owner                                                      |
| --- | -------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| 5.1 | A second backup waits 3 seconds, then gets a calm "already running" message instead of a queue.    | Edge case 59 allows "the second waits and says so".                                                                                             | Refusing after a short wait avoids holding a PHP worker indefinitely on a slow dump, while still absorbing a double-click.              | Confirm the 3-second wait, or ask for a queued run (4.3).                         |
| 5.2 | The panel offers four one-collection scopes beside All data and Sessions only.                     | Requirement 3 allows "selected collections"; the 1 December note says narrower collection choices stay with Step 4, which is now delivered.     | Step 4 is complete, and the scopes mirror the Collections tabs.                                                                         | Confirm the six choices are the intended final set.                               |
| 5.3 | The spreadsheet export omits app settings (and says so); the database backup includes them.        | The all-data assumption lists learning data and says it does not promise unrelated internals; requirement 30 says the backup includes settings. | The two files answer different questions, and the export's omission is stated in its coverage copy.                                     | Confirm settings should stay out of the spreadsheet.                              |
| 5.4 | "Signed-in learner" means the one local learner; there is no auth layer.                           | The assumptions state a single-learner app, but requirement 38 says "signed-in learner".                                                        | Adding accounts is a feature, not a fix, and would touch every route.                                                                   | Confirm single-learner scope, or schedule authentication before hosted use (4.1). |
| 5.5 | The shared date is recorded when the file is prepared, not when the browser finishes receiving it. | Requirement 23 says a successful backup updates the date; edge case 50 says a failed download must not.                                         | The server cannot observe a native download's completion; database copies are also stored, so the copy genuinely exists at that moment. | Decide whether the timing is acceptable (4.2).                                    |
| 5.6 | Retention counts only copies whose file still exists; rows for missing files stay in the list.     | Requirement 36 says the five most recent stored copies are kept; the missing-file edge case says an unavailable copy is listed honestly.        | The list is history, not space; a missing file neither consumes a slot nor disappears from the learner's record.                        | Confirm this reading of "five".                                                   |

---

## 6. Test results

### 6.1 Commands and results

| Check                    | Command                                                                                   | Result                                       |
| ------------------------ | ----------------------------------------------------------------------------------------- | -------------------------------------------- |
| Rector                   | `composer rector`                                                                         | Passed, 0 files changed, 0 errors            |
| Pint                     | `vendor/bin/pint --dirty --format agent`                                                  | Passed                                       |
| PHPStan                  | `composer types:check`                                                                    | Passed, 0 errors                             |
| PHP test suite           | `php artisan test --compact`                                                              | **1,207 passed, 11,071 assertions**, 146.7 s |
| F7 feature tests         | `php artisan test --compact` on the seven export/backup files plus `PagesTest`            | **96 passed, 765 assertions**, 56.7 s        |
| Frontend format and lint | `npm run check:fix`                                                                       | Passed, 267 files, no warnings               |
| TypeScript               | `npm run types:check`                                                                     | Passed                                       |
| JavaScript test suite    | `npm run test`                                                                            | **1,141 passed, 91 files**, 101.2 s          |
| Backup panel suites      | `npx vp test resources/js/components/__tests__/{ExportPanel,DatabaseBackupPanel}.test.ts` | **40 passed**, 5.9 s                         |
| Production build         | `npm run build`                                                                           | Not run in this round                        |

### 6.2 Regression coverage that matters for F7

- The downloaded database archive is unpacked and replayed into a fresh database; every table's row count matches the live database, and the seeded words and archived session are readable.
- A missing dump tool stores no row, no file and moves no date; a held lock behaves the same way with the busy message.
- The five-copy limit is asserted both ways: a sixth good copy retires the oldest, and a missing file does not consume a slot.
- The composer step asserts the scope's file name, the `Export info` sheet, the `Part` continuation column, and that a formula-like saved word stays a string cell.
- The export failure path is asserted end to end: redirect, flashed message, panel prop, no workbook left behind, date unchanged.

### 6.3 What changed in the suite

- Full PHP suite: 1,205 → **1,207** passing tests (two new busy-lock tests).
- JavaScript suite: 1,141 passing tests; no test removed. The panel tests now mount with the `exportError` prop.
- F7-focused files: **96 passed, 765 assertions**.

### 6.4 Working tree

Modified: `app/Actions/Backups/CreateDatabaseBackup.php`, `app/Actions/Backups/RunScheduledDatabaseBackup.php`, `app/Http/Controllers/DatabaseBackupController.php`, `app/Http/Controllers/ExportController.php`, `resources/js/components/DatabaseBackupPanel.vue`, `resources/js/components/ExportPanel.vue`, `resources/js/components/__tests__/ExportPanel.test.ts`, `resources/js/pages/settings/Export.vue`, `tests/Feature/BackupHistoryTest.php`, `tests/Feature/DatabaseBackupTest.php`, `tests/Feature/SessionExportTest.php`.
Added: `app/Exceptions/DatabaseBackupBusyException.php`.

---

## 7. Open questions

1. Is the shared date moving at preparation time acceptable, or should the export be labelled "prepared" rather than "backed up" (4.2)?
2. Should a busy backup queue and run later, instead of asking the learner to retry after three seconds (4.3)?
3. Should the six export scopes stay as the final offer, or should F7's panel be limited to All data / Sessions only with collections elsewhere (5.2)?
4. Is the app permanently single-learner, or does authentication need to land before any hosted deployment (4.1)?
5. Should the flashed backup notice be dismissible and clear when a new run starts (4.9)?

---

## 8. Suggested next steps

1. **One manual accessibility and device pass** — Chrome at 375 px, one phone, and NVDA or VoiceOver; this closes the largest evidence gap (4.4).
2. **Commit in logical conventional commits** — (a) export failure path and coverage/a11y copy, (b) backup panel prop sync, (c) backup concurrency lock and its tests, (d) this report.
3. **Decide the shared-date timing** before the feature is signed off (4.2, 5.5).
4. **Update the F7 document status** and the feature-list checkbox once the review is accepted (4.8).
5. **Run the production build** (`npm run build`) before quoting sizes or timings to the learner.

---

_No product documents were edited. No dependency or feature was added. All changes are uncommitted in the working tree listed in 6.4._
