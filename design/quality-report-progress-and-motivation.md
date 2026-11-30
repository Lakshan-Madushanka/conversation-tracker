# Progress and motivation — F5 Quality Report

| Item             | Detail                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| ---------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Feature          | F5 Progress and motivation (session-derived progress; mistakes over time; weekly summary; review-activity reporting; Home daily activity; experience, performance and regression checks)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| Date             | 30 November 2026                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| Environment      | Windows, local Laravel app; PHP 8.5.6, Laravel 13.36.0, Inertia 3.5.1 (`@inertiajs/vue3` 3.0), Vue 3.5.13, Tailwind 4.1.1, shadcn-vue, SQLite                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| Sources of truth | `design/spec.md`, `design/features.md`, `design/feature-F5-Progress and motivation.md`; dependency rules in the Collections, Review, Notebooks and Custom reviews feature documents                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| Dataset          | Purpose-built SQLite fixtures created by the tests. No separate seeded scale fixture, timed browser dataset, or production-build measurement was added for this report. Query-flatness tests add sessions to a small history; month, review and deletion tests create their own sittings and boundary moments.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| Result           | Steps 1–5 are implemented and have substantial route-level PHP and component/JS coverage. The full PHP suite passes with **1,088 tests / 10,209 assertions** and the JS suite with **88 files / 1,096 tests**. Step 5 added heading/region semantics, long-value layout, read-only and lifecycle regression tests, flat-query assertions, and a retryable 500/503 error page. Three material gaps remain: same-sitting re-rating keeps the first rating rather than replacing it, some Progress reads still reduce rows in PHP rather than aggregating entirely in SQL, and there is no live browser, device, screen-reader or production-timing pass. |
| Repository       | Steps 1–4 are merged to `main` through PRs #49–#52 (`352f988`, `9190ab1`, `09ea929`, `fec9ee7`, `84cb7ce`, `f852468`, `97c0880`, `4c0a2b4`, `b94078c`, `7e3d599`, `99eebd4`, `9462f35`, `64c0a9a`). Step 5 is on `progress-motivation/step5-experience-performance-and-regression-checks` in `c1f45da`, `22184a4` and `d1529b3`. This report is committed on its own. Nothing has been pushed.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |

**Verdict in one paragraph:** F5 is functionally complete across its five steps. Progress reads real session-derived measures from one shared calculator, records a conversation's completion moment once, reuses Collections' mistake identity, keeps ordinary review activity separate from session totals, and Home shows a month of daily activity that changes nothing else. The final step tightened heading order, named regions, text alternatives, long values, internal chart scrolling, and failure handling, then pinned the boundaries with feature and component tests. The remaining work is not a missing screen: it is two real differences from the document (latest-rating replacement and where aggregation happens) plus evidence gaps. No live browser/device/screen-reader pass, production timing, or absolute query budget was recorded, so those parts are tested structurally rather than observed.

---

## 1. Summary

### 1.1 What was in scope

- Step 1: the real `/progress` page, shared streak/practice-day calculation, finished-session and session-content totals, Home parity, notebook exclusion, read-only rendering, and Library deletion-warning parity.
- Step 2: session-only mistakes over time using the shared mistake identity and local session-date weeks; weekly summary; honest highlight; empty and one-week states; accessible text/table alternatives.
- Step 3: all-time review activity for daily, Review a bit more and Quick sittings from session and notebook scopes, excluding saved custom attempts and never changing session-derived measures.
- Step 4: Home's month-scoped Daily activity card, with conversations completed and reviews finished, month controls, zero-filled days, plain-text summary, accessible table, and no writes.
- Step 5: heading order, named regions, keyboard-visible controls, long-value layout, internal scrolling, loading and failure states, flat query growth, and regression across session, notebook, review and custom-review boundaries.

### 1.2 What was out of scope

- New features or redesigns: F6/F7 import/export, week views, date ranges, multi-month comparisons, learning goals, AI, scores, grades, rankings, reminders and sharing.
- Multi-user accounts and authorisation. The app remains single-learner with no `user_id`.
- Real-time cross-tab updates. The document promises correct numbers on the next load, not a subscription.
- Editing the feature documents. This report records differences instead; `design/features.md` still marks F5 implementation pending and is listed in section 3.
- A live browser, real device, screen reader, production build or wall-clock scale pass in this round.

### 1.3 What was verified, and how

The steps are exercised through the routes the learner uses, with unit tests for pure date/calculation logic and component tests for the UI contracts:

| Step / behaviour                                                               | Covered by                                                                                                                                                                                                             |
| ------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Session totals, streak, practice days, Home parity, read-only Progress          | `ProgressTest` (20 PHP tests), `ProgressCalculatorTest` (16 unit tests), `Progress.test.ts` (28 tests), `Home.test.ts` (9 tests)                                                                                          |
| Completion moments, deletion parity, midnight/DST boundaries                   | `ProgressTest`, `SessionDeleteTest` (11 tests), `LearnerDay`/`LearnerWeek` unit tests                                                                                                                                  |
| Mistake identity, local-week buckets, weekly summary, highlight                | `ProgressMistakesTest` (25 tests), `LearnerWeekTest` (7 tests), `Progress.test.ts`                                                                                                                                     |
| Review activity, scoped sources, custom-attempt exclusion, undo and deletion   | `ProgressReviewActivityTest` (12 tests), `Progress.test.ts`                                                                                                                                                           |
| Daily activity month reads, controls, table, zero-filled days, no writes       | `HomeDailyActivityTest` (15 tests / 19 cases), `DailyActivityCard.test.ts` (11 tests), `Home.test.ts`                                                                                                                 |
| Step 5 semantics, long values, failures, flat queries, lifecycle regressions   | `ProgressStepFiveTest` (4 tests), `UnavailableErrorPageTest` (1 test / 2 cases), `page-errors.test.ts`, `Unavailable.test.ts`, plus the structural assertions in `Progress.test.ts`, `Home.test.ts` and `DailyActivityCard.test.ts` |

**Tested** means executed by an automated test. **Reviewed** means read and reasoned about. **Not verified** means there is no evidence; those gaps are listed in section 3.

### 1.4 Method and confidence

| Area                    | Method                                                                  | Confidence                                                        |
| ----------------------- | ----------------------------------------------------------------------- | ----------------------------------------------------------------- |
| Behaviour               | Pest feature tests through HTTP routes; PHP unit tests; Vitest components | High for the covered journeys                                     |
| Date and week rules     | Unit tests around `LearnerDay`, `LearnerWeek`, DST and midnight cases     | High                                                              |
| Accessibility structure | DOM assertions for headings, regions, names and text alternatives        | Medium-high; no real assistive technology                         |
| Keyboard and focus      | Source review of focus-visible classes and named controls                 | Medium; no live Tab traversal                                     |
| Responsive layout       | DOM class checks and shared Tailwind patterns                             | Medium; no device or screenshot pass                              |
| Light/dark              | Shared tokens and components, source review                               | Medium-high; no computed-colour check                             |
| Speed                   | Query-flatness tests; no timed scale fixture                              | High for query growth; no wall-clock confidence                   |
| Data safety             | Read-only route assertions, lifecycle tests, deletion-parity tests        | High for this local database                                      |

---

## 2. Implementation by step

### 2.1 Step 1 — the session-derived dashboard (PR #49)

- `practice_questions.completed_at` is written once by `app/Actions/PracticeQuestions/SavePracticeQuestion.php` when an answer and a non-empty natural version are both saved. Later edits do not move it. An index was added for the read path.
- `app/Queries/ProgressSessions.php` loads finished sessions, including archived ones, and the completion moments of every session, finished or not. `app/Support/ProgressCalculator.php` turns those entries into practice days, current and longest streak, finished-session count, and session content totals.
- `app/Queries/LearnerProgress.php`, `app/Queries/ProgressOverview.php`, `ProgressNumbersResource` and `ProgressOverviewResource` shape the payloads. `ProgressController` and `HomeController` both use the shared calculation so Home and Progress cannot disagree.
- Collections marks and notebook entries are excluded by construction. Opening or refreshing Progress performs no writes, asserted in `ProgressTest`.
- The Library delete preview reuses the same `ProgressSessions` mechanism with `exceptIds`, so the warning's before/after numbers match what Progress shows after deletion. That parity is asserted in `SessionDeleteTest` and again in Step 5.

### 2.2 Step 2 — mistakes over time and the weekly summary (PR #50)

- `app/Queries/ProgressMistakes.php` reads finished sessions (archived included, notebooks excluded), reuses Collections' stored `collection_key` identity via `MistakeIdentity`, counts repeated rows in one question box once with `COUNT(DISTINCT practice_question_id)`, and buckets appearances into six learner-local Monday weeks. It returns at most five series.
- `app/Support/LearnerWeek.php` owns local week boundaries; `ProgressOverview` builds weekly content from the same session entries used for the headline numbers, then chooses the current week when it has a finished session or the most recent week that does.
- The highlight is selected in a fixed order — measured mistake easing, longest streak, then a strictly busiest week — and is omitted when no claim is supported. Wording avoids “learned”, “mastered” and unsupported “fixed”.
- `MistakesChart.vue` and `WeeklySummaryCard.vue` provide a plain-text summary and a table/list of the same values. Empty, one-week and low-data states explain that a trend needs more weeks instead of inventing one.

### 2.3 Step 3 — review-activity reporting (PR #51)

- `app/Queries/ProgressReviewActivity.php` reads ordinary `reviews` and `ratings` only. Saved custom attempts keep their ratings on attempt rows and are structurally excluded. A Quick sitting is counted despite the Review feature's historical `custom` flag.
- Items practised are rating rows; one per sitting, again in another sitting, removed on undo. Review days are the learner-local days of each rating's first moment. Finished reviews use `Review::finishedWithRatings()`, so a part-way sitting counts its items and day but not a finished review, and undoing every rating removes it.
- Scoped identities from `NotebookIdentity` and `EntrySearch` keep a notebook word and a same-spelling session word separate. Typo-following moves the rating record with its item, so counts and days do not change.
- Deleting a source session or notebook leaves the three all-time numbers unchanged; completing a review changes no session-derived measure. `ReviewActivity.vue` keeps the area visually separate and describes it as practice, never mastery.

### 2.4 Step 4 — Home daily activity (PR #52)

- `app/Queries/HomeDailyActivity.php` aggregates the selected month in SQL: conversations completed from `completed_at`, and reviews finished from ordinary sittings that reached the finish screen and still hold a rating. Saved custom attempts never enter either series.
- `app/Support/LearnerMonth.php` defaults to the learner's current local month, moves one month at a time, sets `next_month` to `null` at the current month, and falls back to the current month for an unreadable or future value.
- Every day of the month is returned, including quiet days. `HomeDailyActivityResource` carries month totals, a plain-text summary and per-day values; `DailyActivityCard.vue` renders two named series, a values table, an empty-month message, and horizontally scrollable day columns inside the card.
- Opening Home or changing the month is an Inertia visit that writes nothing. The card changes no streak, practice-day, session-total or review-activity value.

### 2.5 Step 5 — experience, performance and regressions

- `progress/Index.vue`, `Home.vue`, `StatTile.vue`, `MistakesChart.vue`, `ReviewActivity.vue`, `WeeklySummaryCard.vue` and `DailyActivityCard.vue` now use a clear h1 → h2 → region order, visible names for cards and controls, `aria-hidden` on decorative bars, and text/table alternatives for both charts.
- `CardTitle.vue` gained an optional `as` prop, defaulting to `div`, so callers can render the right heading level without a second component. Long streak numbers, large totals, long words, long mistake text and a busy month of columns are laid out without page-level sideways scroll; day columns scroll inside their own card.
- Loading uses the configured Inertia progress bar. Full 500/503 failures render `errors/Unavailable.vue` with a friendly retry; network failures raise a `page-errors.ts` toast with **Try again**. Neither path shows sample or invented numbers.
- `ProgressStepFiveTest.php` pins flat query counts as sessions grow, deletion-warning parity, values after a finish/edit/archive/restore/delete lifecycle, and the notebook/review/custom-review boundaries. `UnavailableErrorPageTest.php` covers both 500 and 503 rendering.

---

## 3. Issues not fixed

| #   | Severity | Issue                                                                                                                                                                                                                                                                                                                                           | Recommendation                                                                                                                                                                                                                     |
| --- | -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 3.1 | Medium   | `RecordRating` uses `firstOrCreate` and documents “first rating wins”. F5 requirement 36 says rating the same item again in the same sitting replaces its rating. The count stays correct, but the stored value and schedule can reflect the first choice. `ProgressReviewActivityTest` checks count, not value.                             | Update the existing rating in place in `RecordRating`, keep the double-tap uniqueness guard, and add a test that re-rates in one sitting and asserts the latest value and day remain one row.                                     |
| 3.2 | Medium   | Requirement 48 asks for aggregation in the database with fixed queries. `ProgressMistakes` and `HomeDailyActivity` do that, but `ProgressSessions`, `ProgressCalculator` and `ProgressReviewActivity` load rows and reduce them in PHP. Query counts are fixed; memory grows with history.                                                      | Decide whether bounded memory is needed. If so, move session-count and rating aggregation into SQL while preserving the shared calculator rules; otherwise record the trade-off and add a scale fixture.                           |
| 3.3 | Medium   | The `mistake_easing` highlight compares the summary week's total appearances across all mistakes with the previous week's total, not one recurring series. The UI comments this, but requirement 29 gives “a recurring mistake appearing less often” as the example.                                                                            | Either compare a specific series from `ProgressMistakes` or rename the highlight to describe the whole-week total honestly. Add a test that distinguishes the two interpretations.                                                |
| 3.4 | Medium   | No live browser, real device, Firefox/Safari, keyboard Tab traversal, screen reader, dark-mode visual check or Lighthouse/axe run was recorded. Heading order, names, regions and scrolling are asserted structurally only.                                                                                                                    | Run one manual pass at desktop and 375 px, plus NVDA or VoiceOver, before calling accessibility verified.                                                                                                                        |
| 3.5 | Low      | Query flatness is asserted before and after 20 added sessions, but no absolute query budget is asserted and no wall-clock timing was taken with a large history. The document's “stays fast” claim is therefore supported structurally, not measured.                                                                                             | Add explicit upper bounds to the flatness tests and time `/progress` and `/?month=…` against a seeded large history, on a production build.                                                                                    |
| 3.6 | Low      | `app/Queries/LearnerProgress.php` says Home and Progress both read it there, but Progress is composed through `ProgressOverview`. Values stay consistent because both use the shared calculator; the comment is stale.                                                                                                                          | Correct the docblock or route both callers through the same named reader. No behaviour change is needed.                                                                                                                         |
| 3.7 | Low      | `design/features.md:19` still marks F5 implementation as pending. The feature documents were deliberately not edited while writing this report.                                                                                                                                                                                                | Update the status line once this report is accepted.                                                                                                                                                                           |
| 3.8 | Low      | A session's `sessionDate()` currently falls back to `created_at`; there is no separate persisted session-date column for imported older sessions. Import is out of F5, so this is not currently reachable through the app.                                                                                                                       | If F6 import is built, persist the imported session date rather than relying on `created_at`, then re-run the week-bucket tests with an older imported date.                                                                   |

---

## 4. Differences from the documents (including decisions to verify)

| #   | Decision taken                                                                                                                    | What the documents say / imply                                                                                              | Why                                                                                                                              | Action for the product owner                                                     |
| --- | --------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| 4.1 | Loading uses the app's configured Inertia progress bar, not a Progress-specific skeleton component.                                | Requirement 49 allows “a calm skeleton or progress state”.                                                                   | The existing bar is the app's shared progress state; adding a second one would duplicate behaviour.                                | None.                                                                            |
| 4.2 | A failed Inertia visit shows a friendly 500/503 page with retry; a network failure shows a toast with **Try again**.                | Requirement 49 asks for a friendly message and a way to try again, never invented numbers.                                  | Covers both full-page server failure and a client-side network failure without writing a second error system.                      | None.                                                                            |
| 4.3 | `CardTitle.vue` accepts an optional `as` prop and defaults to `div`.                                                              | Requirements 46–47 ask for meaningful headings and screen-reader values.                                                   | Lets Progress and Home choose the correct heading level without forking the card component.                                       | None.                                                                            |
| 4.4 | Saved custom attempts are excluded by reading only ordinary `reviews` and `ratings`, not by filtering on a `custom` flag.          | Requirements 34 and 41; the Review feature's historical custom flag predates Quick review's rename.                        | Reading the actual tables removes the chance of confusing a Quick sitting with a saved F13 review.                                 | None.                                                                            |
| 4.5 | Two tabs see fresh numbers on their next load; there is no live subscription.                                                     | Edge case: “each shows correct numbers after its next load; no real-time subscription is promised.”                         | Matches the document.                                                                                                            | None.                                                                            |
| 4.6 | All data belongs to one learner; no authentication or `user_id` was added.                                                         | Assumptions state a single learner for this version.                                                                        | Accounts would be a feature, not part of F5.                                                                                      | Confirm single-learner scope before hosting or sharing the app.                  |
| 4.7 | Highlight `mistake_easing` uses total mistake appearances for the week, not one named series.                                     | Requirement 29 gives a recurring mistake appearing less often as one example.                                              | It is still a real measured change, but it is not the example as written. See 3.3.                                                | Decide whether to change the comparison or the wording.                          |
| 4.8 | Re-rating an item in one sitting keeps the first rating value.                                                                    | Requirement 36 says the later rating replaces the earlier one.                                                             | Existing Review deduplication predates F5 and was left unchanged in this pass. See 3.1.                                           | Fix in Review and re-run the F5 review-activity boundary tests.                  |
| 4.9 | Some reads aggregate in PHP after bounded queries rather than entirely in SQL.                                                    | Requirement 48 says totals, buckets, days and review activity are aggregated in the database with fixed query counts.       | Query counts are fixed, and the shared calculator is the single source of truth; moving it wholesale was out of the Step 5 pass. | Decide whether bounded memory is required. See 3.2.                              |

---

## 5. Test results

| Check                    | Command                                  | Result                                              |
| ------------------------ | ---------------------------------------- | ---------------------------------------------------- |
| Rector                   | `composer rector`                        | Passed, 0 files changed                              |
| Pint                     | `vendor/bin/pint --dirty --format agent` | Passed                                               |
| PHPStan                  | `composer types:check`                   | Passed, 0 errors                                     |
| PHP test suite           | `php artisan test --compact`             | **1,088 passed, 10,209 assertions**                  |
| Frontend format and lint | `npm run check`                          | Passed                                               |
| TypeScript               | `npm run types:check`                    | Passed                                               |
| JavaScript test suite    | `npm run test`                           | **88 files, 1,096 tests passed**                     |
| Production build         | `npm run build`                          | Not run in this round                                |

Regression coverage that matters for this feature:

- Home and Progress show the same streak and practice days, including at zero and after every lifecycle change.
- A complete conversation records `completed_at` once; missing answers/natural versions add no practice day; several conversations on one day count once; DST and midnight use the learner's local day.
- Deleting a finished or unfinished session produces exactly the totals and streak the Library warning promised.
- Mistake identity, repeated-row counting, archived inclusion, unfinished exclusion and notebook exclusion are pinned in `ProgressMistakesTest`.
- Review activity keeps same-spelling scoped items separate, counts Quick sittings, excludes saved custom attempts, and survives source deletion.
- Daily activity includes unfinished and archived conversations, excludes notebooks and saved custom attempts, zero-fills quiet days, and never writes on a month change.
- Step 5 pins flat query growth, refreshed values through a session lifecycle, notebook/review/custom boundaries, and both failure-page statuses.

---

## 6. Measurements

No ad-hoc timed requests or production-build measurements were taken for this report. The performance evidence is structural and automated:

| Area                       | Evidence                                                                                                                                    |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| Query growth               | `ProgressStepFiveTest` compares Progress and Home query counts before and after adding 20 sessions and asserts they do not grow.             |
| Bounded chart reads        | `ProgressMistakes` selects five series across six weeks in SQL; `HomeDailyActivity` aggregates one month in SQL and zero-fills in the resource. |
| Bounded but in-memory reads | `ProgressSessions` loads countable sessions and completion moments in bulk; `ProgressReviewActivity` reads ratings in one lean query plus a finished count. |
| Payload shape              | `ProgressOverviewResource` and `HomeDailyActivityResource` define the payload; no raw model collections are returned.                        |
| Browser/network            | Not measured. Inertia's configured progress bar is the only loading state evidence.                                                          |

---

## 7. Open questions

1. Should `RecordRating` be changed now so a same-sitting re-rating uses the latest value (3.1)?
2. Is fixed query count enough for “stays fast with a large history”, or must aggregation also be bounded in memory (3.2)?
3. Should the mistake highlight describe one recurring series or the whole week's total (3.3)?
4. When should the manual keyboard/screen-reader/device pass happen, and will it include dark mode (3.4)?
5. Should an absolute query budget be asserted for `/progress` and each Daily activity month (3.5)?
6. Is single-learner scope final, or will user scoping be needed before hosting (4.6)?

---

## 8. Suggested next steps

1. Fix the latest-rating rule in `RecordRating` with a regression test that checks the stored value, not only the rating count (3.1).
2. Decide the aggregation boundary: either keep the shared PHP calculator and document the memory trade-off, or move the remaining aggregates into SQL and re-run every boundary test (3.2).
3. Align the mistake highlight with requirement 29 by changing either the comparison or the wording (3.3).
4. Run one manual accessibility pass — desktop, 375 px, dark mode, Tab/Shift+Tab, and NVDA or VoiceOver — before marking F5 interaction verified (3.4).
5. Add query upper bounds and a seeded large-history timing run against a production build (3.5).
6. Update `design/features.md` status once this report is accepted (3.7), and keep this report as the single F5 evidence record.

---

_No product documents were edited while writing this report. The implementation is split across the four merged step branches and the three Step 5 commits listed above; this report is its own commit._
