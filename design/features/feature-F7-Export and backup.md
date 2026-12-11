# Export and backup

## Summary

Export and backup gives the learner two dependable ways to keep their own data from **Settings**:

1. **Export** — a spreadsheet-readable copy of saved data they can read, filter, and reuse. An export described as **all data** must include both practice sessions and notebooks, together with the shared topics, scoped study state, review history, and custom-review attempt snapshots needed to preserve what the learner saved. A narrower export must name its coverage and must not imply that omitted data is included.
2. **Database backup** — a complete copy of the app's own database, kept on the server and downloadable on demand, so the learner holds a true recovery copy rather than only a readable report. Backups can also run on a schedule the learner switches on.

**Status:** planned. This document defines the intended behaviour and acceptance criteria; it is not evidence that export or backup has been implemented.

**Premium:** as of [Premium mode](feature-F17-Premium.md), the learner's own spreadsheet export is **available to every learner and is not gated**, because gating it would conflict with data-portability rights. The **whole-database backup remains admin-only and is not a paid tier**; it is unaffected by a learner's subscription. The scope, format and safety rules in this document are unchanged.

### Assumptions

- The app is **multi-user**. An **export** belongs to the signed-in learner and contains only their data. A **whole-database backup** belongs to the app as a whole, so it is an **admin-only** capability; regular learners never see it. See [Multi-user authentication and accounts](feature-Multi-user%20authentication%20and%20accounts.md) and [Admin account management](feature-Admin%20account%20management.md).
- Neither path alters learning data. Downloading a backup does not change source content, marks, schedules, review state, or Progress; recording the last successful backup time is export metadata, not a change to learning data.
- The spreadsheet export file uses a common format that opens in a spreadsheet. Steps 1, 2 and 3 settle the layout: one workbook with an info sheet that names the coverage, a `Sessions` sheet, a `Feedback` sheet, and — in the all-data file only — a `Notebooks` sheet, a `Notebook entries` sheet, a `Review history` sheet, a `Custom reviews` sheet, a `Custom review items` sheet and a `Custom attempts` sheet.
- **All data** means the existing backup scope: sessions, notebooks, shared topics, scoped study state, review state and history, custom reviews, and custom-review attempt snapshots. It does not promise unrelated application internals.
- The **database backup has no scope choices**. It is the whole database at the moment it is created, which is why it is offered separately from the selective export.
- Every **database backup** is **written to the app's own storage first**, then offered as a download. A stored copy stays available afterwards, so the learner can download the same file again on another device.
- Spreadsheet **exports are not stored**. They are produced on request and handed to the browser, because the learner can regenerate them at any time. A stored history belongs to database backups only.
- Backups run **both ways**: the learner can start one from Settings at any time, and can switch on **automatic daily copies** so backups keep being made without them remembering. When the schedule is on, one copy is made each day; the exact time is settled when F7 is built.
- Stored backups are **retained up to a stated limit** and older ones are removed automatically, so the store cannot grow without end. **Confirmed:** keep the **5 most recent** copies, whichever run is older, on-demand or scheduled.
- Scheduled copies stay **on the app's own storage**. Nothing is pushed to a third-party service, and no copy leaves the server unless the learner downloads it.
- Only the **database** is stored. Uploaded or generated files on storage are not promised by this version, because the app does not store learner files today.
- Each learner sees **their own last successful export date**. Admins see the system's **last successful database-backup date**, shared by manual and scheduled runs. The two are never mixed across accounts: a learner's export cannot move the system backup date, and a backup cannot appear as another learner's export.
- The dump is produced with a maintained Laravel database-backup package that supports the current driver, rather than a hand-written shell command. **Confirmed:** `spatie/laravel-backup` is installed, which covers dumping, the stored copy, retention, and the schedule. The package calls the driver's own dump tool, so the environment needs `sqlite3`, `mysqldump` or `pg_dump` reachable on `PATH`, or the folder holding it named in `DB_SQLITE_DUMP_BINARY_PATH`. A run whose dump tool is missing stores nothing.
- **Restore is not part of F7.** The learner gets real backup files and a stored history; rebuilding the app from them is a separate decision with its own risks.
- Offline use remains an open question in the product spec. This feature does not promise offline backup creation.

### Multi-user amendment (6 December 2026)

[Multi-user authentication and accounts](feature-Multi-user%20authentication%20and%20accounts.md) changes who may use the whole-database path; it does not change what a backup is.

- **Spreadsheet exports are per learner.** The signed-in learner's file contains only their sessions, notebooks, topics, study state, review history and custom attempts. Another learner's identical text never appears.
- **Whole-database backups are admin-only.** Starting a copy, listing or downloading stored copies, and changing the daily schedule are admin capabilities. A non-admin receives 404/403 and sees no backup entry in navigation.
- **The schedule, retention and last backup date are system-level.** They are not learner preferences and are never changed by a normal learner's request.
- In the requirements below, "the learner" in the whole-database backup section is read as "the admin"; in the export section it remains the signed-in learner.
- The backup remains unfiltered, as F7 requires. It is never presented as a per-learner export.

### Admin backup screen amendment (8 December 2026)

Step 9 of the multi-user build separates the two paths on screen, so the wording above reads as follows.

- **Each path has its own Settings screen.** The whole-database backup lives on _Backup_; the spreadsheet download lives on _Export_ and shows none of the backup interface, its stored list, its schedule control or its props. "the panel" below means the admin's Backup screen.
- **Navigation follows the role.** _Backup_ appears only for an admin, and the mobile bottom bar stays uncrowded for a learner.
- **"One shared last-backup date" is one system date**, recorded for every successful whole-database copy regardless of path, and shown only to an admin. A learner's export never moves it.
- **The export has its own date per learner.** _Export_ reports when that learner last really received a workbook, and nothing about another account.
- **A stored copy names who asked for it.** A manual run records the admin behind it, a scheduled run records nobody, and the name is audit only: it grants no rights and is never shown in the history.
- **The first admin arrives outside the app.** No screen, form or import can grant the role, so an installation promotes its administrator with `php artisan accounts:make-admin`, which needs an account that already registered.

### Dependencies

- **[Practice sessions](<features/feature-Practice%20sessions%20(copy%20and%20paste%20entry).md>) and [Library](features/feature-F2%20Library%20of%20saved%20sessions.md):** session metadata, topics, dates, statuses, questions, answers, feedback entries, and archived state.
- **[Notebooks](features/feature-Notebooks.md):** notebook metadata, shared-topic references, rich descriptions, entries, scoped identities, marks, review schedules, and suggestion declines.
- **[Collections](features/feature-F3-Personal%20collections.md):** the learner's stars, statuses, and personal notes for each scoped item.
- **[Review and re-practice](features/feature-F4-Review%20and%20re-practice.md):** review history and schedules.
- **[Custom reviews](features/feature-Custom%20reviews.md):** saved reviews, their statuses and membership, and their attempt snapshots and history.
- **Settings and shared interface patterns:** the existing Settings area, buttons, notices, accessible controls, dark mode, and mobile layouts.
- **The application database and its driver:** the database backup depends on the connection in use (SQLite locally, whatever the deployment uses) and on a package that can dump it.
- **Server storage and the task scheduler:** stored backups need a private location no non-admin can reach by guessing a link, and scheduled runs need the deployment's scheduler to be running. When it is not, the panel says the last scheduled backup did not happen rather than pretending otherwise.

### Edge cases

- **Archived sessions** are included in an all-data or session export, with their archived status preserved, even though they are hidden from the main Library.
- **Unfinished sessions** are part of the learner's saved session data and are not silently treated as finished.
- **The same spelling in different scopes** remains separate: a session word, a notebook word, and another notebook's word never merge in the file.
- **Notebook duplicates and meanings** retain their saved identity. Comma-separated meanings are not split into new items, repeated rows are not silently collapsed, and individual grammar notes remain distinct.
- **Deleted sources** do not erase existing custom-attempt snapshots. Those snapshots keep their Deleted indication and are never relinked to matching text in another source.
- **Long or formatted content** is not silently truncated merely to fit a spreadsheet cell. Text longer than one cell can hold continues on the rows below it, marked in a **Part** column, so nobody has to shorten saved words in order to get their file.
- **A large history** is exported completely rather than producing a partial file that claims to be all data.
- **An empty account** receives an honest result: either a valid empty export or a clear explanation, never a false backup confirmation.
- **A failed generation or download** does not show a success message or move a date: a failed export leaves the learner's last-export date where it was, and a failed backup leaves the system's last-backup date where it was. The rule applies to both paths, and one path never reports success through the other's date.
- **Learner-entered text** must be safe to open in a spreadsheet and must not become an active spreadsheet command.
- **Data saved while a backup is running** is not required to appear in it. The file is a copy of one moment, so a session finished a second later may be missing; that is expected rather than corruption.
- **A database the server cannot dump** — a missing dump tool, an unsupported driver, or a timed-out job — produces a calm failure with a retry, never a partial file presented as a backup.
- **Storage is full or nearly full.** The backup fails honestly, tells the learner nothing was saved, and does not delete a good older copy to make room for a new one that never completed.
- **Retention never leaves the learner with nothing.** Making room removes the oldest stored copies only after the newest good backup exists, and a file being downloaded is not removed underneath the request.
- **A scheduled run that did not happen** — the scheduler was off, the app was down, or the dump failed — is shown as a missed backup with its date, never replaced by a success message or a newer-looking date.
- **A stored file that has gone missing** on the server is listed as unavailable rather than offered as a download that fails halfway.
- **Backups requested close together** produce separate real files, or the second waits and says so. One run never overwrites or corrupts another.
- **Turning the schedule off** stops future runs and leaves already stored backups available until retention removes them; it deletes nothing immediately.
- **A backup file contains everything**, including rows the export deliberately omits and anything a deletion keeps. Because copies are stored on the server as well as downloaded, they are reachable only by an admin and never by a guessed link.
- **A backup that is still being prepared** never looks finished. The action shows it is working and confirms only once the completed file is handed to the browser.

### Related notes

- **Confirmed 18 November 2026:** notebooks are part of F7's all-data backup. The backup carries notebook metadata, shared-topic references, rich descriptions, entries with scoped identities, marks, review schedules, and suggestion declines.
- **Scoped identity is part of the backup contract.** Same-spelling session and notebook items stay separate, and rating history travels with the review that holds it.
- **Partial exports must be honest.** A session-only export says what it contains and explicitly makes clear that notebooks, their study state, and the practice history are not included.
- **Spreadsheet-to-notebook import is not introduced by F7.** Export does not imply a matching restore or import path.
- **This is a personal download, not sharing or publishing.** Restore and cross-user access stay outside F7. Stored copies exist only so an admin can download them again and keep a recent history; they are never a hosted off-site backup.
- **The last-backup date must be real.** It reflects a successful backup, never sample data such as a hardcoded date. So does a learner's last-export date, which reflects a workbook they really received.
- **Confirmed 1 December 2026:** F7 covers a **database backup** as well as the spreadsheet export. Copies are stored on the server's own storage, both **on-demand and automatic daily** runs are supported, **five** copies are retained, and the panel shows **one shared last-backup date** for every successful backup regardless of path.
- **The two files answer different questions.** The spreadsheet export is for reading and reusing study data; the database backup is for recovery and holds everything, including state the export filters out. Neither replaces the other, so both are offered.
- **The database backup is deliberately unfiltered.** Scope choices belong to the export. Offering "part of the database" would quietly produce a backup that cannot restore the app.
- **A shared date is reassurance, not a record.** It answers "has anything been saved recently?". The stored backup list answers "which copies exist, and when?". Both must stay truthful independently, so a failed run never moves the date.
- **Confirmed 1 December 2026:** the export offers its coverage as a choice beside one **Download** action — _All my data_ or _Sessions only_ — and the coverage copy changes with the choice. The scope travels with the download, so the file says the same thing the learner read. Narrower collection choices stay with Step 4.
- **Study state rides on the row it describes.** The all-data file puts the star, status, personal note, next due day, rating summary and declined suggestion on the notebook entry row and on the session feedback row, beside a **Study item id** column naming the saved item. A separate marks sheet would make the learner line up two sheets to read one word.
- **Same spelling, different kinds stays two rows.** A word and a phrase with identical text in one notebook carry one **Study item id**, because a notebook item's saved identity covers its spellings rather than each kind. The **Kind** column, and the marks read per kind, are what keep the rows apart.
- **Confirmed 1 December 2026:** the all-data file carries the practice history on sheets of its own. `Review history` is one row per saved rating, named by its **Review id** and **Study item id**, because the study-state columns on an item row hold one value where a rating history is a list. `Custom reviews`, `Custom review items` and `Custom attempts` hold the saved sets, their membership, and the snapshot each attempt started from.
- **A sitting is named by what it was.** The history labels a review a _Daily review_ or a _Quick review_ from the review itself, and never writes those ratings onto an attempt row — an attempt's rating belongs to the attempt it was given in.
- **A snapshot keeps the words it showed.** An attempt row carries the item's text and its saved answer as they were when the attempt started, so a deleted source stays readable, keeps its **Deleted** indication, and is never relinked to matching text in another session or notebook.
- **The file name says what it holds:** `spoken-english-sessions-{date}.xlsx` for a session export, `spoken-english-all-data-{date}.xlsx` for the whole thing.
- **Open questions to settle when F7 is built:** the exact time of day the daily run uses, whether the learner can change the five-copy limit, and whether a restore path becomes its own feature.
- The product-level decision is recorded in [spec.md](spec.md#10-decisions-made), and the feature-list summary remains in [features.md](features.md#f7-export-and-backup-).

## Goals

- Give the learner a dependable, portable copy of everything the app says an all-data backup includes.
- Give the learner a genuine recovery copy of the database itself, not only a readable report.
- Preserve source, scope, status, and history so the exported file remains truthful and useful.
- Make the coverage of every export unmistakable, especially when the learner chooses less than all data.
- Let the learner complete either download calmly on a phone, tablet, or computer, with accessible controls and honest success or failure feedback.

## Requirements

### Access and scope

1. The learner can open **Export** from **Settings** and reaches both download paths from one place.
2. The screen explains plainly that a download is a personal backup and that the learner's data is theirs to keep.
3. The learner can choose **all data** or a narrower export, such as sessions only or selected collections. The database backup is offered as its own choice and has no scope selection.
4. The screen names the sources and data included in the current choice before the learner downloads it.
5. An export labelled **all data** includes both sessions and notebooks and every related category listed below.
6. A session-only or otherwise partial export states what it includes and names important omissions, including notebooks when they are excluded.
7. Filtering vocabulary, phrases, or other collections preserves each item's source scope and never merges same-spelling items from different sources.

### Included data

8. Session exports include the learner's saved sessions with their topics, dates, finished or unfinished status, questions, answers, and feedback entries for mistakes, vocabulary, phrases, grammar notes, and natural versions.
9. Session exports include archived sessions and preserve their archived status.
10. All-data exports include shared topics and their references, notebook names, rich descriptions, and saved entries with their scoped identities.
11. All-data exports include the learner's stars, statuses, and personal notes for the correct scoped items.
12. All-data exports include review schedules and suggestion declines under their correct scopes.
13. All-data exports include review state and history, with rating history attached to the review that holds it.
14. All-data exports include saved custom reviews, their statuses and membership, and their attempt snapshots and history within the existing backup scope.
15. Existing custom-attempt snapshots remain included after their source session, notebook, or item is deleted, with the Deleted indication preserved.
16. Exported data keeps session and notebook scopes separate even when text, spelling, kind, or meaning matches.
17. Exported data does not silently discard long descriptions, meanings, examples, grammar notes, or other saved content.
18. Exported data does not silently omit rows because a history is large or a source contains duplicates.

### Download and confirmation

19. The learner starts a spreadsheet export with one clearly labelled **Download** action.
20. The result is a real file in a common format that opens in a spreadsheet.
21. The file saves to the learner's device, and the app confirms that it is ready to open.
22. After a successful download, the app shows the file name and the date that file was made.
23. Each learner keeps their own last successful export date. Admins keep the system's last successful database-backup date. Every successful backup updates the date for its own scope, and nowhere else.
24. Before any successful backup, the app does not show an invented or sample last-backup date.
25. If generation or download fails, the app shows a calm error and a way to retry without claiming that a backup was created.
26. Opening the export screen and downloading a file perform no writes to the learner's source data or study state. Only export metadata, such as this learner's last successful export time, may be recorded.

### Database backup and schedule

27. The admin starts a **database backup** from its own **Backup** screen in Settings, with a clearly labelled action that cannot be confused with the spreadsheet export. A learner's Export screen offers only the export.
28. The screen explains, in plain language, that this file is a complete copy of the app's whole database, covering every account, and that it contains everything rather than the collections chosen for an export.
29. One action produces a single real backup file that is stored on the server and downloaded to the admin's device.
30. The backup covers the whole database at the moment it is created, including sessions, notebooks, topics, marks, review state and history, custom reviews and attempts, settings, and archived or hidden data.
31. Preparing and storing a backup changes nothing in anyone's study data. Only backup metadata may be written.
32. The admin can switch **automatic daily backups** on or off. When it is on, one copy is made each day.
33. Scheduled copies are stored the same way as manual ones, appear in the same list, and update the system last-backup date when they succeed.
34. A scheduled run that fails or does not happen is shown honestly with the date it was expected, and leaves the last-backup date on the last real success.
35. Stored copies are listed with the date each was made and its size, and each can be downloaded again.
36. Only the **5 most recent** stored copies are kept and the limit is stated plainly. When it is reached the oldest stored copy is removed and the newest good copy survives.
37. The admin can remove a stored copy from the list, and the app confirms that choice before anything is deleted.
38. A stored backup is reachable only by an admin. No public or guessable link exposes the file.
39. A successful backup shows its real file name and the date it was made; a failed one shows a calm error and a way to retry, and leaves the last-backup date unchanged.
40. Switching the schedule off stops future runs and leaves already stored copies available until retention removes them; it deletes nothing immediately.

### Experience

41. The export and backup panel works on phone, tablet, and desktop, in light and dark mode, without sideways page scrolling.
42. Controls have visible labels, useful accessible names, and visible keyboard focus.
43. Scope changes, the backup schedule choice, download progress, success, and failure are announced clearly without requiring the learner to interpret a chart or colour alone.
44. The coverage summary, stored backup list, and confirmations remain readable with long file names, large totals, and assistive technology.

## Technical

This is a high-level implementation sequence, not a final file or schema design.

1. **Settle the export contract.** Define the spreadsheet-readable file layout, the meaning of all data, the narrower export choices, and how source scope and relationships are represented before building the screen.
2. **Build a read-only export read path.** Gather the selected session, notebook, topic, scoped-state, review, and custom-review data without changing it. Include archived sessions and surviving attempt snapshots, and keep every source scope explicit.
3. **Produce a complete, safe file.** Preserve saved content and history without silent truncation, merging, or relinking. Handle learner-entered text safely for spreadsheet use and make failures explicit rather than returning a partial file as a successful backup.
4. **Add the Settings export experience.** Present the scope choices, a plain-language coverage summary, one Download action, and accurate progress, success, and failure feedback using the existing accessible interface patterns.
5. **Verify the learner-visible result.** Test the downloaded file through the same route the learner uses, inspect its contents and scope, and verify the panel on mobile and desktop with keyboard and assistive-technology-friendly output.
6. **Settle the database backup approach.** Confirm the driver used in each environment and choose a maintained Laravel backup package that supports it. `spatie/laravel-backup` covers dumping, the stored copy, retention, and scheduling, which matches what this feature asks for. Confirm the dependency before installing it, and confirm the deployment runs Laravel's scheduler.
7. **Decide the storage contract.** Choose the private disk location for stored copies, confirm the 5-copy retention limit, decide the metadata the app keeps about each copy, and record the system last-backup date. Serve downloads through an admin-only route rather than a public path.
8. **Add the backup path.** Produce one complete dump per run, write it to the store, then hand it to the admin. Record only backup metadata. Treat a failed or partial dump as no backup at all: no stored entry, no date change, no success message.
9. **Add the on-demand and daily runs.** One action in Settings starts a backup immediately; a single on/off switch makes the app run the same path once a day and report a missed or failed run honestly.
10. **Give the backup its own screen.** Place the action on a Settings **Backup** page an admin reaches and a learner does not, describe honestly that it is the whole database rather than the chosen scope, list stored copies with date and size, offer download and confirmed removal, and reuse the existing progress, success, and failure feedback.
11. **Verify the recovery copy.** Download a stored file through the admin's route, confirm it is a genuine database copy for the current driver, confirm retention removes only the oldest copy, and confirm nothing in the app's data changed while it was produced.

## Implementation Steps

These are ordered, reviewable stages. The tests are acceptance requirements, not evidence that the feature is already implemented.

### Step 1: A real session export and download flow

**What it delivers:** The learner can download a genuine spreadsheet-readable session export from Settings, with archived status preserved and honest confirmation. This replaces any placeholder behaviour without yet claiming to include notebooks.

#### Tests

- Settings opens an Export panel with a clearly labeled Download action.
- A session-only export creates a real file that opens in a spreadsheet.
- The file includes finished, unfinished, and archived sessions with their topics, dates, and statuses.
- Archived sessions remain included and are identifiable as archived.
- Questions, answers, mistakes, vocabulary, phrases, grammar notes, and natural versions are present without silent truncation.
- Saved text longer than one spreadsheet cell can hold arrives as continuing rows in the same sheet instead of a refusal, and the file says so on its info sheet.
- The panel states that the export contains sessions only and does not include notebooks.
- A successful download shows the real file name and the date that export was made.
- A failed generation or download shows an error and no success confirmation.
- Opening and downloading the export performs no writes to learning data and changes no source content, marks, schedules, review state, or Progress.

### Step 2: Notebooks and scoped study state in the all-data export

**What it delivers:** The all-data export includes notebooks and the learner's scoped study state, so the app can honestly describe it as including both sessions and notebooks.

#### Tests

- An all-data export includes notebook names, shared-topic references, rich descriptions, and saved entries.
- A session word, a notebook word, and another notebook's same-spelling word remain three separate exported items.
- Vocabulary and phrases with matching text but different kinds or sources are not merged.
- Comma-separated meanings remain one saved word item rather than becoming several exported items.
- Repeated notebook rows and individual grammar notes remain distinguishable and are not silently collapsed.
- Stars, statuses, and personal notes belong to the correct scoped item.
- Review schedules and suggestion declines remain attached to the correct scope.
- The learner picks _All my data_ or _Sessions only_ beside one Download action, and the coverage copy changes with the choice.
- Each notebook word carries its own study state on its row, named by a **Study item id** the learner can filter on.
- Long descriptions, meanings, examples, and grammar notes are not silently truncated.
- A session-only export continues to state that notebooks and their study state are omitted.

### Step 3: Review and custom-review history

**What it delivers:** The all-data export preserves review state, schedules, rating history, saved custom reviews, and attempt snapshots, including history whose source has since been deleted.

#### Tests

- Review state, history, and schedules appear in the all-data export.
- Rating history remains attached to the review that holds it and is not presented as custom-attempt history.
- Saved custom reviews include their statuses and membership.
- Custom-review attempts include their saved statuses and snapshots within the existing backup scope.
- An attempt whose source was deleted keeps its Deleted indication.
- A deleted source's snapshot is never relinked to matching text in another session or notebook.
- Exporting review and custom-review data changes no ratings, schedules, marks, statuses, or Progress.

### Step 4: Scope choices, coverage summaries, and final experience

**What it delivers:** The learner can confidently choose all data or a narrower export, understand exactly what it contains, and complete the download accessibly across devices and history sizes.

#### Tests

- The all-data choice produces one export containing every category promised by the coverage summary.
- A narrower collection export includes only the chosen category while preserving source scope.
- The coverage summary names included sources and important omissions before download.
- An empty account receives a valid empty export or a clear no-data explanation, never a false success.
- A large history exports completely and does not silently truncate rows.
- Learner-entered text that resembles a spreadsheet formula remains inert data when the file is opened.
- The panel works on phone, tablet, and desktop in light and dark mode without sideways page scrolling.
- Scope controls, Download, confirmation, and errors are usable by keyboard and have useful accessible names and focus behaviour.
- Success and failure are announced without relying on colour alone.
- A failed download leaves this learner's last successful export date unchanged and offers a clear retry.

### Step 5: A real database backup stored and downloaded on demand

**What it delivers:** The admin can start a database backup from its own Settings screen, get one genuine dump written to the app's own storage, and download it. Restore stays out of scope.

#### Tests

- The Backup screen offers a database backup action that is clearly different from the spreadsheet export Download.
- The screen states that this file is a complete copy of the database and is not limited to the export's chosen scope.
- One action creates one real stored copy and offers it as a download.
- The downloaded file is a valid database copy for the driver in use and is not an empty placeholder.
- The backup contains sessions, notebooks, topics, marks, review state and history, custom reviews and attempts, settings, and archived data.
- Preparing and storing the backup writes no learning data and changes no source content, marks, schedules, review state, or Progress.
- A successful backup shows the real file name and the date it was made.
- A failed or unavailable dump creates no stored entry, shows no success message, and leaves the system last-backup date unchanged.
- The system last-backup date updates after a successful database backup, manual or scheduled, and nowhere else. A learner's spreadsheet export never moves it; the export records its own per-learner date instead.
- A learner cannot reach the Backup screen, and the Export screen shares none of its props.
- The backup action is usable by keyboard, has a useful accessible name and visible focus, and works on phone, tablet, and desktop in light and dark mode.

### Step 6: Stored backup history, a schedule the admin controls, and retention

**What it delivers:** Stored copies appear in a list the admin can download again or remove, they can switch a daily backup on so copies keep being made without asking, and five-copy retention keeps the store bounded.

#### Tests

- Stored copies are listed with the date each was made and its size, newest first.
- Each listed copy can be downloaded again through the same Settings route.
- Removing a stored copy asks for confirmation first, and only that copy disappears.
- The retention limit is five stored copies, stated on the screen, and reaching it removes the oldest stored copy while the newest good copy survives.
- A failed run never removes an older good copy to make room.
- The admin can switch automatic daily backups on and off, and the current choice is visible straight away.
- With the schedule on, a daily run produces the same kind of stored copy as a manual one and updates the system last-backup date.
- A missed or failed scheduled run is shown with the date it was expected and leaves the last-backup date on the last real success.
- Switching the schedule off stops new runs and leaves existing stored copies available.
- Two runs close together never overwrite or corrupt each other.
- A signed-out visitor cannot reach a stored file by its path or a guessed link; an admin can, and a learner is refused.
- A stored file that has gone missing on the server is shown as unavailable rather than offered as a download that fails halfway.
- The list, the schedule control, and the removal confirmation are usable by keyboard and work on phone, tablet, and desktop in light and dark mode.
