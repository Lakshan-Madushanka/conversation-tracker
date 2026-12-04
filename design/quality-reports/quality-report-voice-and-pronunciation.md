# Voice and Pronunciation — Step 6 Quality Report

| Item             | Detail                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Feature          | F8 Voice and pronunciation (read saved text aloud with word highlighting; record, replay and compare an answer; voice and speed preferences; honest availability states)                                                                                                                                                                                                                                                                                                                                      |
| Date             | 4 December 2026                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| Environment      | Windows, local Laravel app; PHP 8.5, Laravel 13.36, Inertia 3.0, Vue 3.5, Tailwind 4.1, Vite 8, Node 24.15, npm 12.0, SQLite                                                                                                                                                                                                                                                                                                                                                                                 |
| Sources of truth | `design/spec.md`, `design/features.md`, `design/features/feature-F8-Voice and pronunciation.md` (Step 6 tests)                                                                                                                                                                                                                                                                                                                                                                                                |
| Scope            | Steps 1–5 were already merged. This pass adds no product behaviour, dependency or redesign; it fixes the polish, accessibility and consistency gaps found while auditing those steps, then runs the required checks.                                                                                                                                                                                                                                                                                          |
| Result           | Step 6 found and fixed six concrete issues: blanks spoken as underscores, hints appearing on pages with nothing to read, focus lost when a playback or recording control changed, playback announced as a finished recording, recordings surviving a page leave, and touch targets below the mobile goal. Two small live-announcement and preference-round-trip gaps were also closed. All required automated checks pass. No real browser, device, screen-reader, offline or network-inspection pass was run, so those parts of Step 6 remain unverified and are listed below. |
| Repository       | Branch `voice/step6-qa`. Step 6 fixes are `1231d4b`, `28b303f`, `65482c6`; the preference round-trip test is `fec0137`; this report is committed on its own. Step 5 is `6803e64` and merged as `9101321`.                                                                                                                                                                                                                                                                                                  |

**Verdict in one paragraph:** Voice behaves as the F8 document describes: read-aloud is attached to specific saved text, starts only from a play button, highlights the spoken word without touching the saved text, reads long passages in stoppable parts, and pauses and resumes with the highlight kept. Recording stays on the device for the current visit, asks before replacing an existing take, stops at a visible time limit, and never writes to the session. This pass made the edges honest — a blank is spoken as "blank", a hint only appears where a play button exists, focus moves to the control that replaced the one just used, playback stopping is no longer announced as recording stopping, and leaving a session drops its takes. Automated coverage is strong for the behaviour and the DOM structure, but the largest evidence gap remains unchanged: no real browser, phone, screen reader, offline mode or network capture was exercised in this round.

---

## 1. Summary

### 1.1 What was in scope

- Read-aloud on every surface where saved text is read: session questions, answers and natural versions; Collections headings, meanings, examples and notes; notebook descriptions and entries; review exercises and results; custom-review attempts.
- The speech behaviour behind it: plain-text projection, the word-boundary highlight, scrolling the word into view, long-text chunking, pause/resume/stop, and the provider-agnostic speech contract.
- Recording and replay beside an answer, the "Your recording" / "Natural answer" comparison, replacement, time limit, interruption and page-leave discard.
- The voice and speed preferences, International English fallback, the compact speed popup, and the unavailable notices.
- Accessibility, focus, touch targets, announcements, reduced motion, light/dark mode, reliability, privacy and the non-effects on learning data.

### 1.2 What was out of scope

- Adding a new speech provider, a hosted service, recorded audio files, pronunciation scoring, or any new voice feature.
- Redesigning the screens or changing the review, session or Progress rules.
- Multi-user accounts and authorisation: the app is for one learner and has no `user_id`.
- Import/export (F6/F7).

### 1.3 What was verified, and how

The Step 6 journeys are exercised through the components and routes the learner uses, not only through helper classes:

| Journey / behaviour                                                                   | Covered by                                                                                                         |
| ------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| Read-aloud starts only on a press; play, pause/resume and stop keep their state        | `SpeechPlayButton.test.ts`, `speech.test.ts`                                                                       |
| Focus follows play → pause → stop, and returns to play when a reading ends on its own   | `SpeechPlayButton.test.ts`                                                                                         |
| A blank in a fill-in-the-blank sentence is spoken as "blank"                           | `speech.test.ts`                                                                                                   |
| The hint appears only where there is saved text, and explains unavailable playback      | `SpeechHint.test.ts`                                                                                               |
| Record → stop → play → stop playback, with focus staying on the new control             | `AnswerRecorder.test.ts`                                                                                           |
| Playback stopping is announced as "Playback stopped.", not as a finished recording      | `AnswerRecorder.test.ts`                                                                                           |
| Recordings are dropped when a session page is left                                     | Page `onBeforeUnmount` handlers; `recording.test.ts` for the shared store                                          |
| The voice and speed preference round-trips, and a failed save puts the old choice back | `useVoicePreference.test.ts`, `Preferences.test.ts`, `ReadAloudPreferenceTest.php`                                 |
| The provider contract can be replaced by a test double with no screen change           | Speech component tests install a fake provider through `setSpeech()`                                               |
| No recording is uploaded and no learning data changes                                  | Source review of `browser-recorder.ts`, `useAnswerRecording.ts`, the actions and the routes                        |
| Existing text-only practice, review, Progress and export behaviour                     | The full Pest and JavaScript suites                                                                                 |

**Tested** means executed by an automated test. **Reviewed** means read and reasoned about. **Not verified** means there is no evidence; the gaps are listed in section 3 and section 6.

### 1.4 Method and confidence

| Area                    | Method                                                              | Confidence                                                    |
| ----------------------- | ------------------------------------------------------------------- | ------------------------------------------------------------- |
| Behaviour               | Vitest component and helper tests through learner-facing components | High for the covered journeys                                 |
| Accessibility structure | DOM assertions: accessible names, live regions, focus targets       | Medium-high; no real assistive technology                     |
| Keyboard and focus      | Focus assertions and the focus helpers' source                      | Medium; no live Tab traversal this round                      |
| Responsive layout       | Tailwind breakpoints, mobile-first classes, source review           | Medium; no device or iframe pass this round                   |
| Light/dark              | Shared tokens and components, source review                         | Medium-high; no live computed-colour check this round         |
| Reduced motion          | `motion-safe:` indicator class, `prefers-reduced-motion` scroll     | Medium; no live OS-level check                                |
| Privacy                 | Source review: in-memory blob, object URL, no upload call           | Medium-high; no network capture                               |
| Performance             | Code limits and the full suites' durations                          | Low for the feature itself; no timed route benchmark this round |

---

## 2. Fixes made (by area)

### 2.1 A blank is spoken as a word (`1231d4b`)

- **Problem:** a fill-in-the-blank gap is written as `_` inside a `[data-blank]` span. The voice either skipped the underscore or read it oddly, while the written text still had to stay an underscore.
- **Change:** `projectText()` in `resources/js/lib/speech/dom.ts` now emits the word "blank" for a `[data-blank]` element, while `rangeFor()` still maps those characters back to the literal `_` so the highlight stays on the visible gap.
- **Result:** the sentence is spoken as "... blank ..." and the page's text and formatting are untouched. A unit test pins both halves: the spoken text and the highlight range.

### 2.2 Focus stays on the control in hand (`1231d4b`, `28b303f`)

- **Problem:** pressing play replaced the play button with pause and stop, so keyboard focus fell back to the page. A reading that ended on its own did the same. Recording had the same defect when record became stop and stop became play.
- **Change:** `SpeechPlayButton` and `AnswerRecorder` now mark their controls with `data-speech-control` / `data-recorder-control`, move focus after `nextTick()` to the control that replaces the one used, and only do so when focus was already inside that item's controls or when the permission flow took it away. A reading that ends naturally returns focus to the play button.
- **Result:** a keyboard user is never dropped at the top of the page when a state change swaps the control. Tests assert focus for play → pause, stop → play, natural end, record → stop → play, and the permission flow.

### 2.3 Playback stopping sounds like playback stopping (`28b303f`)

- **Problem:** stopping a recording's playback moved the phase back to `recorded`, whose announcement said "Recording stopped. Ready to play back." A screen-reader user was told a recording had stopped when they had only stopped listening.
- **Change:** the announcement now depends on where the state came from: leaving `playing` for `recorded` says "Playback stopped."; stopping an actual recording still says "Recording stopped. Ready to play back."
- **Result:** the live region matches what happened. A test presses play, then stop playback, and asserts the exact wording.

### 2.4 The hint follows the play buttons (`65482c6`)

- **Problem:** `SpeechHint` rendered its first-use hint, its International-English fallback notice, or its unavailable notice on pages with no readable saved content, such as an empty notebook board or an empty review result.
- **Change:** the component takes a `has-content` prop (default `true`) and renders nothing when it is false. Every call site supplies an explicit, page-specific value: session cards present, Collections `total > 0`, notebook description or feedback present, review results with items, custom attempts present, and a review exercise step with a current or completed item.
- **Result:** no page promises a control that is not there, and an unavailable notice is only shown where read-aloud would otherwise be offered. A component test covers both the empty and non-empty cases. The `SpeechHint` contract is documented in the component.

### 2.5 Leaving a session drops its takes (`65482c6`)

- **Problem:** `ReviewExerciseShell` already dropped ephemeral takes on unmount, but the session reading and editor pages did not. A take could survive a page leave in the in-memory store for the rest of the visit.
- **Change:** `pages/sessions/Create.vue` and `pages/sessions/Show.vue` call `clearEphemeralTakes()` in `onBeforeUnmount`. The editor still flushes its best-effort save, unless the session is being discarded.
- **Result:** navigating away, refreshing or finishing a session leaves no recording behind, while the existing "a take survives a step change" test for `AnswerRecorder` still passes.

### 2.6 Duplicate announcements removed (`1231d4b`)

- **Problem:** a playback that could not highlight, and a playback error, were announced by a toast and could also be announced by the item's live region, so a screen reader might hear the same event twice.
- **Change:** `SpeechPlayButton`'s live region now covers only reading, paused, resumed and stopped. Highlight-unavailable and error messages use the toast region only.
- **Result:** one event, one announcement.

### 2.7 Touch targets are easier to hit on a phone (`1231d4b`, `28b303f`)

- **Problem:** the speech and recorder controls inherited small icon/small-button sizes, below the project's 44 px mobile goal.
- **Change:** speech icon controls use `min-h-11 min-w-11` on small screens and `md:min-h-7 md:min-w-7` from the medium breakpoint; recorder text buttons use `min-h-11 md:min-h-7`; the speed trigger uses `min-h-11 min-w-11 md:min-h-6`; the hint dismiss uses `min-h-11 min-w-11 md:min-h-6 md:min-w-6`.
- **Result:** the phone target is 44 px while the denser desktop layout keeps its previous size. As with the Collections report, the desktop size remains above WCAG 2.2 AA's 24 px minimum but below the project's 44 px goal (3.4).

### 2.8 Placement audit (reviewed, no code change)

Every `SpeechPlayButton` call site was reviewed against the "one control, one piece of saved text" rule:

- Session questions, answers and natural versions are addressed by their own text elements.
- Collections headings, notes, meanings and examples have one control each; the item panel does not read the row or the panel as a whole.
- Notebook descriptions are read on the notebook page; notebook entries read only their own text, and detail values have their own controls.
- Review exercises and results address the item's own shown text; the card, section and page are not read.
- Custom-review attempt items address the item text, not the surrounding badges and status.

No control targets a table row, card, box, section, listing or page, and no control targets a label, date, topic, count, status, badge, help text or empty placeholder. The blank case (2.1) is the one deliberate projection.

### 2.9 Preference round trip (`fec0137`)

- **Problem:** the shared read-aloud preference had screen tests but no focused test of its own contract: adopting the server value, sending both fields together, falling back on an invalid rate, and restoring the previous choice on a failed save.
- **Change:** `useVoicePreference.test.ts` covers those four behaviours with the real composable and a mocked router.
- **Result:** the Settings and compact-popup choices are pinned as one global preference, and a failed save is recoverable.

---

## 3. Issues not fixed

| #   | Severity | Issue                                                                                                                                                                                                                                                                  | Recommendation                                                                                                                                                              |
| --- | -------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 3.1 | High     | No real browser, phone, tablet, Firefox/Safari, screen-reader, offline or network-inspection pass was run. Focus, announcements, touch targets, reduced motion, offline read-aloud and "nothing is uploaded" are covered by tests and source review only.               | Run one manual pass: Chrome at 375 px, one phone, one desktop browser, NVDA or VoiceOver, DevTools offline, and the Network tab while recording. This closes the largest gap. |
| 3.2 | Medium   | Actual speech quality, accent and word-boundary reporting are properties of the device's installed voices. The tests use a fake provider, so they prove the app's handling, not what a given browser says.                                                             | Try at least one Chromium and one WebKit/Firefox device before calling the read-along verified. Record which voice and OS were used.                                       |
| 3.3 | Medium   | The `::highlight(speech-word)` rule triggers a CSS optimizer warning in `npm run build` ("'highlight' is not recognized as a valid pseudo-element"). It appears pre-existing and does not fail the build; the runtime uses the CSS Custom Highlight API.                  | Leave it unless the optimizer starts dropping the rule. If it does, exclude it from optimization or move it to a stylesheet the optimizer leaves alone.                    |
| 3.4 | Low      | Desktop speech and recorder controls are smaller than the 44 px mobile goal (`md:min-h-6`/`md:min-h-7`), though above WCAG 2.2 AA's 24 px minimum.                                                                                                                      | Fix once across the app with shared `Button` sizes, not only on voice controls.                                                                                             |
| 3.5 | Low      | The speed popup's focus handling relies on the shared Popover primitive. Escape, outside click and choosing a speed are covered by the primitive's tests; a live focus trap and focus-return check was not run this round.                                              | Add one DOM focus test around the trigger and popup, and confirm in a real browser.                                                                                         |
| 3.6 | Low      | Repeated record-and-discard memory growth and long-text start-up were not measured. The implementation revokes object URLs and keeps only one blob, but there is no number.                                                                                             | Measure heap before and after 20 record/discard cycles on one answer, and time a 2,000-word passage from press to first word.                                                |
| 3.7 | Low      | Two tabs using voice at once are prevented from mixing by an in-page active-reading/take guard, but no live two-tab test was run.                                                                                                                                      | Open two tabs, record in both and play in both; confirm each stays independent and no take leaks across.                                                                     |
| 3.8 | Low      | Voice availability varies by platform, so "works offline" depends entirely on the installed voices. The app makes no speech request of its own, which is verifiable in source but not in a live capture this round.                                                    | Confirm with the Network tab and DevTools offline mode on a device whose voices are installed.                                                                               |
| 3.9 | Low      | The feature's product status is staged. `features.md` still lists F8 as planned (🔜), and the F8 document's status line is updated in this pass to say the implementation is staged and the report records the limits. Neither document claims verified accessibility. | Decide whether F8 moves to ✅ only after 3.1 and 3.2 are done. Keep the report as the evidence record until then.                                                           |

---

## 4. Differences from the documents (including decisions to verify)

| #   | Decision taken                                                                                                          | What the documents say / imply                                                                                                                       | Why                                                                                                                       | Action for the product owner                                                        |
| --- | ----------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| 4.1 | A fill-in-the-blank gap is spoken as "blank" while the visible character stays `_`.                                     | Requirement 139 and the Step 1 test ask for "blank", not underscores or placeholder characters.                                                      | The voice needs a word; the learner still needs the original sentence.                                                    | None.                                                                               |
| 4.2 | The first-use hint and unavailable notice render only when the page passes `has-content`.                                | Requirement 3 and 138 say the hint appears only where a play button exists and pages with nothing to read show neither the hint nor a notice.        | The previous component could not know whether any readable text was on the page.                                          | Confirm each page's `has-content` definition matches what it considers readable.     |
| 4.3 | Focus moves to the control that replaced the one just used, and only in that item.                                      | Requirement 47 asks for a full keyboard path and Step 6 asks that focus stay sensible after the permission prompt and after recording stops.          | A disappearing button otherwise drops focus to the page.                                                                  | None.                                                                               |
| 4.4 | Stopping playback is announced as "Playback stopped."; stopping a recording keeps the recording wording.                | Requirement 48 and Step 6 ask that each state be announced without relying on colour or animation.                                                   | The old wording conflated listening with capturing.                                                                       | None.                                                                               |
| 4.5 | Touch targets are 44 px on small screens and smaller from the `md` breakpoint.                                          | Requirement 46 asks for controls that are easy to hit on a phone; the project's goal is 44 px.                                                       | Dense desktop layouts keep their previous size; the phone layout gets the bigger target.                                  | Confirm the split is acceptable, or schedule an app-wide sizing pass (3.4).         |
| 4.6 | The speech and recording contracts stay the only boundary the screens use.                                              | Requirements 59–60 and Technical steps 2–4 require a provider-agnostic port and a single selection point.                                            | The Step 6 changes touched components and composables only, never `speechSynthesis` or `getUserMedia` directly.            | None.                                                                               |
| 4.7 | The F8 status line now describes a staged implementation rather than a future idea.                                     | The document was written as a future idea and said it was not evidence that any voice behaviour existed.                                             | Steps 1–5 are merged and Step 6 is complete; leaving the line unchanged would be false.                                    | Keep the feature as staged until the manual evidence in 3.1 and 3.2 exists.          |
| 4.8 | No new dependency, screen redesign or product behaviour was added in Step 6.                                            | The Step 6 prompt asks for polish, accessibility and quality checks only.                                                                            | The pass fixes correctness, focus, wording, targets and cleanup.                                                          | None.                                                                               |

---

## 5. Test results

| Check                    | Command                                                    | Result                                                                 |
| ------------------------ | ---------------------------------------------------------- | ---------------------------------------------------------------------- |
| Rector                   | `composer rector`                                          | Passed, 0 files changed, 0 errors                                      |
| Pint                     | `vendor/bin/pint --dirty --format agent`                   | Passed                                                                 |
| PHPStan                  | `composer types:check`                                     | Passed, 0 errors                                                       |
| PHP test suite           | `php artisan test --compact`                               | **1,217 passed, 11,136 assertions**, ~149 s                            |
| Read-aloud preference    | `php artisan test --compact tests/Feature/ReadAloudPreferenceTest.php` | Covered inside the full suite; 6 cases                                |
| Frontend format and lint | `npm run check`                                            | Passed, 332 files formatted, 300 linted, no warnings                   |
| TypeScript               | `npm run types:check`                                      | Passed                                                                 |
| JavaScript test suite    | `npm run test`                                             | **1,235 passed, 99 files**, ~101 s                                     |
| Speech component tests   | `npx vp test` on the four speech/recording files           | **56 passed, 4 files**                                                 |
| Preference round trip    | `npx vp test` on `useVoicePreference.test.ts`              | **3 passed**                                                           |
| Production build         | `npm run build`                                            | Succeeded; one pre-existing CSS optimizer warning on `::highlight` (3.3) |

No test was deleted or weakened. The focus tests assert `document.activeElement`; the announcement tests assert the live region's text; the blank test asserts both the spoken projection and the highlight range.

Regression coverage that matters for this step:

- A reading that ends on its own returns focus to play, not only a reading stopped by a button.
- A recording that follows the permission prompt puts focus on stop.
- The editor still flushes unsaved work on leave unless the session is being discarded, and it drops the visit's takes either way.
- Existing `AnswerRecorder` behaviour ("a take survives a step change within the same visit") still passes.
- The full text-only session, review, Progress and export suites are unchanged.

---

## 6. Configuration, limits and evidence

No timed route or payload benchmark was run in this round, unlike the Collections report. The numbers below are design limits and suite durations, not feature performance measurements.

| Item                                | Value / observation                                                                 |
| ----------------------------------- | ----------------------------------------------------------------------------------- |
| Recording time limit                | 120 s, shown as a visible `m:ss` countdown                                          |
| Long-text part size                 | ~180 characters, split at a sentence end, then a comma/colon, then a space          |
| Boundary grace before saying highlighting is unavailable | 1,500 ms                                          |
| Speakable speeds                    | 0.75×, 1×, 1.25×; default 1×                                                        |
| Default voice                       | International English (`en-GB`) when installed, otherwise the first English voice   |
| Highlight mechanism                 | CSS Custom Highlight API; no DOM mutation, selection preserved                      |
| Moved focus selectors               | `data-speech-control`, `data-recorder-control`                                      |
| Full Pest suite duration            | ~149 s                                                                              |
| Full JavaScript suite duration      | ~101 s                                                                              |
| Production build                    | Succeeded; one CSS optimizer warning on `::highlight(speech-word)`                  |
| Browser/device/screen-reader pass   | **Not run**                                                                         |
| Offline and network-inspection pass | **Not run**                                                                         |
| Memory and long-text timing         | **Not measured**                                                                    |

The build warning is about the CSS optimizer not recognising a custom highlight pseudo-element. It is reported honestly rather than "fixed" because the rule is valid at runtime and the build still completes.

---

## 7. Open questions

1. Which browser and device should be the reference for "verified" read-aloud, given that voice quality and boundary reporting differ by platform (3.2)?
2. Should the 44 px touch goal apply on desktop too, or is WCAG's 24 px enough for the dense desktop layout (3.4)?
3. Is the first-use hint's per-browser memory (localStorage) the right lifetime, or should it be per-visit?
4. Should a future hosted or recorded provider change the privacy notice before saved text can leave the device? This remains the F8 open question.
5. Does F8 move to ✅ only after the manual pass, or does "implemented with recorded limits" count as done (3.9)?

---

## 8. Suggested next steps

1. **Run one manual accessibility and device pass** — Chrome at 375 px, one phone, one desktop browser, NVDA or VoiceOver, DevTools offline, and the Network tab while recording. This closes the largest gap (3.1–3.2).
2. **Confirm the two-tab and speed-popup focus cases** in a real browser (3.5, 3.7).
3. **Measure 20 record/discard cycles and a 2,000-word passage** so the performance claims stop being assumptions (3.6).
4. **Decide the touch-target rule** app-wide rather than per feature, so voice and Collections do not diverge (3.4).
5. **Keep the report as the evidence record** and only move F8 to ✅ once 1 and 2 are done; `features.md` can stay at 🔜 until then (3.9).
6. **Review the branch** — `1231d4b`, `28b303f` and `65482c6` hold the Step 6 fixes, `fec0137` the preference test, and this report its own commit.

---

_No new dependency or product behaviour was added. The F8 status line was updated to describe the staged implementation truthfully; no other product document was changed. Automated checks pass; the untested browser, device, screen-reader, offline and network checks are recorded above as limits._
