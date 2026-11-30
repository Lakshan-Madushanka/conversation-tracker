# Export and backup

## Summary

Export and backup lets the learner download a real, spreadsheet-readable copy of their saved data from **Settings** at any time and keep it as a personal backup. An export described as **all data** must include both practice sessions and notebooks, together with the shared topics, scoped study state, review history, and custom-review attempt snapshots needed to preserve what the learner saved. A narrower export must name its coverage and must not imply that omitted data is included.

**Status:** planned. This document defines the intended behaviour and acceptance criteria; it is not evidence that export has been implemented.

### Assumptions

- The app is for **one learner**. Everything in an export belongs to that learner.
- Export does not alter learning data. Downloading a backup does not change source content, marks, schedules, review state, or Progress; recording the last successful backup time is export metadata, not a change to learning data.
- The downloaded file uses a common format that opens in a spreadsheet. The exact file layout is settled when F7 is built.
- **All data** means the existing backup scope: sessions, notebooks, shared topics, scoped study state, review state and history, custom reviews, and custom-review attempt snapshots. It does not promise unrelated application internals.
- Offline use remains an open question in the product spec. This feature does not promise offline backup creation.

### Dependencies

- **[Practice sessions](<features/feature-Practice%20sessions%20(copy%20and%20paste%20entry).md>) and [Library](features/feature-F2%20Library%20of%20saved%20sessions.md):** session metadata, topics, dates, statuses, questions, answers, feedback entries, and archived state.
- **[Notebooks](features/feature-Notebooks.md):** notebook metadata, shared-topic references, rich descriptions, entries, scoped identities, marks, review schedules, and suggestion declines.
- **[Collections](features/feature-F3-Personal%20collections.md):** the learner's stars, statuses, and personal notes for each scoped item.
- **[Review and re-practice](features/feature-F4-Review%20and%20re-practice.md):** review history and schedules.
- **[Custom reviews](features/feature-Custom%20reviews.md):** saved reviews, their statuses and membership, and their attempt snapshots and history.
- **Settings and shared interface patterns:** the existing Settings area, buttons, notices, accessible controls, dark mode, and mobile layouts.

### Edge cases

- **Archived sessions** are included in an all-data or session export, with their archived status preserved, even though they are hidden from the main Library.
- **Unfinished sessions** are part of the learner's saved session data and are not silently treated as finished.
- **The same spelling in different scopes** remains separate: a session word, a notebook word, and another notebook's word never merge in the file.
- **Notebook duplicates and meanings** retain their saved identity. Comma-separated meanings are not split into new items, repeated rows are not silently collapsed, and individual grammar notes remain distinct.
- **Deleted sources** do not erase existing custom-attempt snapshots. Those snapshots keep their Deleted indication and are never relinked to matching text in another source.
- **Long or formatted content** is not silently truncated merely to fit a spreadsheet cell.
- **A large history** is exported completely rather than producing a partial file that claims to be all data.
- **An empty account** receives an honest result: either a valid empty export or a clear explanation, never a false backup confirmation.
- **A failed generation or download** does not show a success message or update the last-backup date.
- **Learner-entered text** must be safe to open in a spreadsheet and must not become an active spreadsheet command.

### Related notes

- **Confirmed 18 November 2026:** notebooks are part of F7's all-data backup. The backup carries notebook metadata, shared-topic references, rich descriptions, entries with scoped identities, marks, review schedules, and suggestion declines.
- **Scoped identity is part of the backup contract.** Same-spelling session and notebook items stay separate, and rating history travels with the review that holds it.
- **Partial exports must be honest.** A session-only export says what it contains and explicitly makes clear that notebooks and their study state are not included.
- **Spreadsheet-to-notebook import is not introduced by F7.** Export does not imply a matching restore or import path.
- **This is a personal download, not sharing or publishing.** Automatic cloud backups, restore, and cross-user access are not promised here.
- **The last-backup date must be real.** It reflects a successful download, never sample data such as a hardcoded date.
- The product-level decision is recorded in [spec.md](spec.md#10-decisions-made), and the feature-list summary remains in [features.md](features.md#f7-export-and-backup-).

## Goals

- Give the learner a dependable, portable copy of everything the app says an all-data backup includes.
- Preserve source, scope, status, and history so the exported file remains truthful and useful.
- Make the coverage of every export unmistakable, especially when the learner chooses less than all data.
- Let the learner complete the download calmly on a phone, tablet, or computer, with accessible controls and honest success or failure feedback.

## Requirements

### Access and scope

1. The learner can open **Export** from **Settings**.
2. The screen explains plainly that the download is a personal backup and that the learner's data is theirs to keep.
3. The learner can choose **all data** or a narrower export, such as sessions only or selected collections.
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

19. The learner starts the download with one clearly labelled **Download** action.
20. The result is a real file in a common format that opens in a spreadsheet.
21. The file saves to the learner's device, and the app confirms that it is ready to open.
22. After a successful download, the app shows the file name and the date of that backup.
23. Before any successful download, the app does not show an invented or sample last-backup date.
24. If generation or download fails, the app shows a calm error and a way to retry without claiming that a backup was created.
25. Opening the export screen and downloading a file perform no writes to the learner's source data or study state. Only export metadata, such as the last successful backup time, may be recorded.

### Experience

26. The export panel works on phone, tablet, and desktop, in light and dark mode, without sideways page scrolling.
27. Controls have visible labels, useful accessible names, and visible keyboard focus.
28. Scope changes, download progress, success, and failure are announced clearly without requiring the learner to interpret a chart or colour alone.
29. The coverage summary and confirmation remain readable with long file names, large totals, and assistive technology.

## Technical

This is a high-level implementation sequence, not a final file or schema design.

1. **Settle the export contract.** Define the spreadsheet-readable file layout, the meaning of all data, the narrower export choices, and how source scope and relationships are represented before building the screen.
2. **Build a read-only export read path.** Gather the selected session, notebook, topic, scoped-state, review, and custom-review data without changing it. Include archived sessions and surviving attempt snapshots, and keep every source scope explicit.
3. **Produce a complete, safe file.** Preserve saved content and history without silent truncation, merging, or relinking. Handle learner-entered text safely for spreadsheet use and make failures explicit rather than returning a partial file as a successful backup.
4. **Add the Settings export experience.** Present the scope choices, a plain-language coverage summary, one Download action, and accurate progress, success, and failure feedback using the existing accessible interface patterns.
5. **Verify the learner-visible result.** Test the downloaded file through the same route the learner uses, inspect its contents and scope, and verify the panel on mobile and desktop with keyboard and assistive-technology-friendly output.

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
- The panel states that the export contains sessions only and does not include notebooks.
- A successful download shows the real file name and backup date.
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
- A failed download leaves the last successful backup date unchanged and offers a clear retry.
