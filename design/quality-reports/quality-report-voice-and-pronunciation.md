# Voice and Pronunciation — Step 6 Quality Report

| Item             | Detail                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| ---------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Feature          | F8 Voice and pronunciation (read saved text aloud with word highlighting; record, replay and compare an answer; voice and speed preferences; honest availability states)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| Date             | 4 December 2026                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| Environment      | Windows, local Laravel app; PHP 8.5, Laravel 13.36, Inertia 3.0, Vue 3.5, Tailwind 4.1, Vite 8, Node 24.15, npm 12.0, SQLite                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| Sources of truth | `design/spec.md`, `design/features.md`, `design/features/feature-F8-Voice and pronunciation.md` (Step 6 tests)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| Scope            | Steps 1–5 were already merged. This pass adds no product behaviour, dependency or redesign; it fixes the polish, accessibility and consistency gaps found while auditing those steps, then runs the required checks.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| Result           | Step 6 found and fixed seven concrete issues: blanks spoken as underscores, hints appearing on pages with nothing to read, focus lost when a playback or recording control changed, playback announced as a finished recording, recordings surviving a page leave, touch targets below the mobile goal, and — found in the live browser pass — focus falling to the page after a refused microphone prompt. Two small live-announcement and preference-round-trip gaps were also closed. All required automated checks pass, and a live Chromium pass on Windows now verifies real read-aloud with installed voices, word highlighting, pause/resume/stop, focus and announcements, the voice and speed preferences round trip, the unavailable state, permission refusal, keyboard operation, dark/light contrast, no autoplay, and read-aloud with the app servers stopped. Still unverified: a phone/touch viewport, a real screen reader, Firefox/Safari and real-microphone recording. Simultaneous tabs are a recorded browser limit: starting a second reading stops the first. |
| Repository       | Branch `voice/step6-qa`. Step 6 fixes are `1231d4b`, `28b303f`, `65482c6`, `af38ed5`; the preference round-trip test is `fec0137`; this report is committed on its own. Step 5 is `6803e64` and merged as `9101321`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |

**Verdict in one paragraph:** Voice behaves as the F8 document describes: read-aloud is attached to specific saved text, starts only from a play button, highlights the spoken word without touching the saved text, reads long passages in stoppable parts, and pauses and resumes with the highlight kept. Recording stays on the device for the current visit, asks before replacing an existing take, stops at a visible time limit, and never writes to the session. This pass made the edges honest — a blank is spoken as "blank", a hint only appears where there is saved text to read, focus moves to the control that replaced the one just used, playback stopping is no longer announced as recording stopping, leaving a session drops its takes, and a refused microphone prompt now returns focus to Record. A live Chromium pass on Windows exercised the real browser path: six installed English voices, word-by-word highlighting, pause/resume/stop, the speed and voice preferences round trip through the server, the unavailable notice with no voices, permission refusal, keyboard operation, dark and light contrast, no autoplay and no audio upload, and read-aloud while the app servers were stopped. The remaining evidence gaps are narrower and named: a phone/touch viewport, a real screen reader, Firefox/Safari, recording with a real microphone, and simultaneous tabs — where the browser itself stops the first tab when a second starts speaking.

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

| Journey / behaviour                                                                    | Covered by                                                                                                                   |
| -------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| Read-aloud starts only on a press; play, pause/resume and stop keep their state        | `SpeechPlayButton.test.ts`, `speech.test.ts`                                                                                 |
| Focus follows play → pause → stop, and returns to play when a reading ends on its own  | `SpeechPlayButton.test.ts`                                                                                                   |
| A blank in a fill-in-the-blank sentence is spoken as "blank"                           | `speech.test.ts`                                                                                                             |
| The hint appears only where there is saved text, and explains unavailable playback     | `SpeechHint.test.ts`                                                                                                         |
| Record → stop → play → stop playback, with focus staying on the new control            | `AnswerRecorder.test.ts`                                                                                                     |
| Playback stopping is announced as "Playback stopped.", not as a finished recording     | `AnswerRecorder.test.ts`                                                                                                     |
| Focus returns to Record after a refused microphone prompt                              | `AnswerRecorder.test.ts`; live Chromium pass (1.5)                                                                           |
| Recordings are dropped when a session page is left                                     | Page `onBeforeUnmount` handlers; `recording.test.ts` for the shared store                                                    |
| The voice and speed preference round-trips, and a failed save puts the old choice back | `useVoicePreference.test.ts`, `Preferences.test.ts`, `ReadAloudPreferenceTest.php`                                           |
| The provider contract can be replaced by a test double with no screen change           | Speech component tests install a fake provider through `setSpeech()`                                                         |
| Real installed voices speak, highlight each word and pause/resume/stop                 | Live Chromium pass on Windows (1.5)                                                                                          |
| No recording is uploaded and no learning data changes                                  | Source review of `browser-recorder.ts`, `useAnswerRecording.ts`, the actions and the routes; live network log for read-aloud |
| Read-aloud works with no server reachable                                              | Live Chromium pass with PHP and Vite stopped (1.5)                                                                           |
| Existing text-only practice, review, Progress and export behaviour                     | The full Pest and JavaScript suites                                                                                          |

**Tested** means executed by an automated test. **Exercised** means run in a real browser (1.5). **Reviewed** means read and reasoned about. **Not verified** means there is no evidence; the gaps are listed in section 3 and section 6.

### 1.4 Method and confidence

| Area                    | Method                                                                       | Confidence                                                      |
| ----------------------- | ---------------------------------------------------------------------------- | --------------------------------------------------------------- |
| Behaviour               | Vitest component and helper tests; live Chromium pass with real voices       | High for the covered journeys                                   |
| Accessibility structure | DOM assertions: accessible names, live regions, focus targets                | Medium-high; still no real assistive technology                 |
| Keyboard and focus      | Focus assertions plus a live Enter/Tab traversal and a refused-prompt re-run | High for the tested paths                                       |
| Responsive layout       | Live 800×574 viewport; Tailwind breakpoints and mobile-first classes         | Medium for desktop; no sub-768 px viewport or phone             |
| Light/dark              | Live computed contrast in both themes; shared tokens                         | High for the sampled controls                                   |
| Reduced motion          | `motion-safe:` indicator class, `prefers-reduced-motion` scroll              | Medium; no live OS-level check                                  |
| Privacy                 | Source review plus a live network log while reading                          | High for read-aloud; recording still source-only                |
| Offline                 | Live run with PHP and Vite stopped on a loaded page                          | Medium-high; not an offline app load                            |
| Performance             | Code limits and the full suites' durations                                   | Low for the feature itself; no timed route benchmark this round |

### 1.5 Live browser pass (4 December 2026)

The app was run with `php artisan serve` and `npm run dev` and exercised in the OpenCode browser: Chromium 152 (Electron 44) on Windows, 800×574 CSS pixels, timezone Asia/Colombo. Six Microsoft English voices were installed; the default was `Microsoft George - English (United Kingdom)` (`en-GB`, local). The session used was `/sessions/42` ("Travel plans", 7 questions, 32 play controls after "Expand all").

| Check                              | What was done                                                                                                  | Result                                                                                                                                                                                                                        |
| ---------------------------------- | -------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Real read-aloud and word highlight | Pressed "Read the tutor's question aloud"; sampled `speechSynthesis` and the CSS Custom Highlight every 100 ms | PASS — `speaking` true; `speech-word` moved through "Could", "you", "tell", "me", "how", "to", "get", "station" in step                                                                                                       |
| Play, pause, resume, stop          | Pressed pause at "Could", resumed, then stopped                                                                | PASS — pause kept the "Could" highlight and announced "Reading paused."; resume announced "Reading resumed."; stop cleared the highlight, returned focus to play and announced "Reading stopped."                             |
| Focus and keyboard                 | Started with Enter from the focused play button, then Tabbed to Stop and pressed it                            | PASS — focus moved play → pause → stop → play; a natural end also returned focus to play                                                                                                                                      |
| One reading at a time              | Started a second control while the first was reading                                                           | PASS — the first stopped, only one pause control remained, live region said "Reading stopped." then "Reading aloud."                                                                                                          |
| Speed popup                        | Opened it, checked options, used Escape and an outside pointer-down, chose 1.25×, reloaded, played again       | PASS — options 0.75×/1×/1.25× with the current one pressed; Escape and outside click closed it; 1.25× updated all 32 triggers, sent `PATCH /settings/read-aloud` (303) and survived reload; the next utterance used rate 1.25 |
| Voice preference                   | Chose Microsoft Hazel in Settings, returned to the session and played                                          | PASS — the saved choice showed in Settings, all play controls used it, and the utterance ran with Microsoft Hazel (`en-GB`). Restored to George and 1× afterwards.                                                            |
| Unavailable playback               | Forced `getVoices()` to return `[]` and mounted a fresh session page through Inertia                           | PASS — after the 1.2 s settle the note "No English voice is installed on this device." appeared, with 0 play controls, 0 speed controls and no hint                                                                           |
| No autoplay                        | Loaded the session with the hint visible and did not press anything                                            | PASS — `speechSynthesis.speaking` false and no highlight until play was pressed                                                                                                                                               |
| Permission refused                 | Chrome's microphone permission was `denied`; pressed Record and watched the state, live region and focus       | PASS — "Microphone access was blocked…" was announced, the text answer stayed usable and Record returned; focus initially fell to the page, which is the 2.10 fix                                                             |
| Hint dismissal                     | Pressed the hint's dismiss button and reloaded                                                                 | PASS — hint disappeared, `speech-hint-seen=1` was stored and the hint stayed hidden after reload                                                                                                                              |
| Dark and light contrast            | Computed WCAG contrast from resolved colours in both themes                                                    | PASS — hint 6.81 (dark) / 4.59 (light), play control 17.18 / 19.80, speed control 6.94 / 5.04; all above 4.5 for normal text                                                                                                  |
| Network and console                | Read the console and network log during playback and preference changes                                        | PASS — no console errors or warnings beyond the logger's info line; no non-GET request except the preference PATCH; no audio, media, blob or upload request; only Vite module fetches                                         |
| Server offline                     | Stopped PHP and Vite, confirmed `fetch('/up')` failed, then played and let the reading finish                  | PASS — speech and highlighting worked with no server, and a natural end returned focus to play                                                                                                                                |
| Two tabs                           | Played in tab A, then started a different reading in tab B                                                     | OBSERVED — tab B spoke; tab A's speech stopped, its pause control disappeared and it announced "Reading stopped." See 3.7                                                                                                     |
| Screenshots                        | Asked the browser tool for a viewport screenshot                                                               | NOT CAPTURED — the tool reported no visible tab/window; visual checks used DOM geometry and computed styles instead                                                                                                           |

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

### 2.10 Focus returns after a refused prompt (`af38ed5`)

- **Problem:** found in the live browser pass. When Chrome refuses the microphone, disabling the "Requesting…" button drops focus to the page; the app restored the Record button but not focus, so a keyboard user was left at the top of the document.
- **Change:** `AnswerRecorder` now remembers that the request began from the record control before its button disables. If `requesting` falls back to `idle` while focus is on the document body, it focuses Record again. Focus is not stolen from another control the learner has moved to.
- **Result:** the live re-run left focus on Record after the blocked message, and a new test focuses Record, moves focus to the body (as Chrome does), refuses permission and asserts the return. The existing granted-permission focus test still passes.

---

## 3. Issues not fixed

| #   | Severity | Issue                                                                                                                                                                                                                                                       | Recommendation                                                                                                                                          |
| --- | -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 3.1 | Medium   | The live pass used one Chromium build at 800×574; no phone or sub-768 px viewport, real screen reader, Firefox/Safari or second operating system was exercised. The 44 px mobile targets and screen-reader announcement timing therefore remain unverified. | Run a 375 px viewport and a real phone, NVDA or VoiceOver, and Firefox/Safari; record the device, voice and OS.                                         |
| 3.2 | Medium   | Speech quality, accent and word-boundary reporting are properties of the installed voice. The live pass verifies Microsoft George and Hazel on Windows only; no other speech engine or platform is covered.                                                 | Test one WebKit/Firefox device and a second OS before calling cross-platform read-along verified.                                                       |
| 3.3 | Medium   | The `::highlight(speech-word)` rule triggers a CSS optimizer warning in `npm run build` ("'highlight' is not recognized as a valid pseudo-element"). It appears pre-existing and does not fail the build; the runtime uses the CSS Custom Highlight API.    | Leave it unless the optimizer starts dropping the rule. If it does, exclude it from optimization or move it to a stylesheet the optimizer leaves alone. |
| 3.4 | Low      | Measured live at 800 px: play controls 28×28 px and the speed trigger 48×24 px — above WCAG 2.2 AA's 24 px minimum but below the project's 44 px goal. The 44 px small-screen classes were not measured without a narrow viewport.                          | Fix once across the app with shared `Button` sizes, not only on voice controls, and measure at 375 px.                                                  |
| 3.5 | Low      | The speed popup was live-checked for opening, option state, Escape, outside pointer-down, choice and focus return on Escape/choice. Outside pointer use leaves focus where the pointer landed, and no real screen reader was used.                          | Confirm the popup with NVDA or VoiceOver; keep the primitive's focus tests if it changes.                                                               |
| 3.6 | Low      | Repeated record-and-discard memory growth and long-text start-up were not measured. The implementation revokes object URLs and keeps only one blob, but there is no number.                                                                                 | Measure heap before and after 20 record/discard cycles on one answer, and time a 2,000-word passage from press to first word.                           |
| 3.7 | Low      | Live two-tab test: starting a reading in the second tab stopped the first tab's speech; its pause control disappeared and it announced "Reading stopped." Windows Chromium shares the speech service, and the in-page guard cannot coordinate across tabs.  | Decide whether cross-tab coordination is wanted (for example BroadcastChannel) or document that one tab speaks at a time on Windows.                    |
| 3.8 | Low      | Read-aloud worked with PHP and Vite stopped on a loaded page, so it does not wait on a server. Offline app loading and recording are not verified; the app has no service worker and makes no such claim.                                                   | If offline loading is wanted, treat it as a separate PWA decision, not a speech fix.                                                                    |
| 3.9 | Low      | The feature's product status is staged. `features.md` still lists F8 as planned (🔜), and the F8 document's status line records the staged implementation. A Chromium pass now exists, but the phone, screen-reader and Firefox/Safari gaps above remain.   | Decide whether F8 moves to ✅ after 3.1 and 3.2 are done. Keep the report as the evidence record until then.                                            |

---

## 4. Differences from the documents (including decisions to verify)

| #    | Decision taken                                                                                             | What the documents say / imply                                                                                                                | Why                                                                                                                     | Action for the product owner                                                                 |
| ---- | ---------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| 4.1  | A fill-in-the-blank gap is spoken as "blank" while the visible character stays `_`.                        | Requirement 139 and the Step 1 test ask for "blank", not underscores or placeholder characters.                                               | The voice needs a word; the learner still needs the original sentence.                                                  | None.                                                                                        |
| 4.2  | The first-use hint and unavailable notice render only when the page passes `has-content`.                  | Requirement 3 and 138 say the hint appears only where a play button exists and pages with nothing to read show neither the hint nor a notice. | The previous component could not know whether any readable text was on the page.                                        | Confirm each page's `has-content` definition matches what it considers readable.             |
| 4.3  | Focus moves to the control that replaced the one just used, and only in that item.                         | Requirement 47 asks for a full keyboard path and Step 6 asks that focus stay sensible after the permission prompt and after recording stops.  | A disappearing button otherwise drops focus to the page.                                                                | None.                                                                                        |
| 4.4  | Stopping playback is announced as "Playback stopped."; stopping a recording keeps the recording wording.   | Requirement 48 and Step 6 ask that each state be announced without relying on colour or animation.                                            | The old wording conflated listening with capturing.                                                                     | None.                                                                                        |
| 4.5  | Touch targets are 44 px on small screens and smaller from the `md` breakpoint.                             | Requirement 46 asks for controls that are easy to hit on a phone; the project's goal is 44 px.                                                | Dense desktop layouts keep their previous size; the phone layout gets the bigger target.                                | Confirm the split is acceptable, or schedule an app-wide sizing pass (3.4).                  |
| 4.6  | The speech and recording contracts stay the only boundary the screens use.                                 | Requirements 59–60 and Technical steps 2–4 require a provider-agnostic port and a single selection point.                                     | The Step 6 changes touched components and composables only, never `speechSynthesis` or `getUserMedia` directly.         | None.                                                                                        |
| 4.7  | The F8 status line describes a staged implementation with a recorded browser pass, not a finished feature. | The document was written as a future idea and said it was not evidence that any voice behaviour existed.                                      | Steps 1–5 are merged, Step 6 is complete and a Chromium pass now exists, but phone and screen-reader evidence does not. | Keep the feature as staged until the remaining manual evidence in 3.1 and 3.2 exists.        |
| 4.8  | No new dependency, screen redesign or product behaviour was added in Step 6.                               | The Step 6 prompt asks for polish, accessibility and quality checks only.                                                                     | The pass fixes correctness, focus, wording, targets and cleanup.                                                        | None.                                                                                        |
| 4.9  | The hint follows saved content, not the rows a search or filter leaves visible.                            | Requirement 3 says the hint appears only on a page that actually offers a play button.                                                        | The Collections page keeps its saved content behind filters; the hint advertises the item panels, not a filtered row.   | Decide whether the hint should follow the filtered count or move into the item panel.        |
| 4.10 | Read-aloud is guarded within a page, not across tabs.                                                      | Step 6 asks for simultaneous tabs to be checked; it does not require both to speak at once.                                                   | A page cannot see another tab's speech queue, and Windows Chromium stops one tab when another starts.                   | Decide whether cross-tab coordination is wanted or document the one-tab-at-a-time behaviour. |

---

## 5. Test results

| Check                    | Command                                                                | Result                                                                   |
| ------------------------ | ---------------------------------------------------------------------- | ------------------------------------------------------------------------ |
| Rector                   | `composer rector`                                                      | Passed, 0 files changed, 0 errors                                        |
| Pint                     | `vendor/bin/pint --dirty --format agent`                               | Passed                                                                   |
| PHPStan                  | `composer types:check`                                                 | Passed, 0 errors                                                         |
| PHP test suite           | `php artisan test --compact`                                           | **1,217 passed, 11,136 assertions**, ~149 s                              |
| Read-aloud preference    | `php artisan test --compact tests/Feature/ReadAloudPreferenceTest.php` | Covered inside the full suite; 6 cases                                   |
| Frontend format and lint | `npm run check`                                                        | Passed, 333 files formatted, 300 linted, no warnings                     |
| TypeScript               | `npm run types:check`                                                  | Passed                                                                   |
| JavaScript test suite    | `npm run test`                                                         | **1,236 passed, 99 files**, ~123 s                                       |
| Speech component tests   | `npx vp test` on the four speech/recording files                       | **61 passed, 4 files**                                                   |
| Preference round trip    | `npx vp test` on `useVoicePreference.test.ts`                          | **3 passed**                                                             |
| Refused-prompt focus     | `npx vp test` on `AnswerRecorder.test.ts`                              | **19 passed**, including the new return-focus case                       |
| Production build         | `npm run build`                                                        | Succeeded; one pre-existing CSS optimizer warning on `::highlight` (3.3) |

No test was deleted or weakened. The focus tests assert `document.activeElement`; the announcement tests assert the live region's text; the blank test asserts both the spoken projection and the highlight range.

Regression coverage that matters for this step:

- A reading that ends on its own returns focus to play, not only a reading stopped by a button.
- A recording that follows the permission prompt puts focus on stop.
- A refused permission prompt returns focus to Record when the browser has dropped it to the page.
- The editor still flushes unsaved work on leave unless the session is being discarded, and it drops the visit's takes either way.
- Existing `AnswerRecorder` behaviour ("a take survives a step change within the same visit") still passes.
- The full text-only session, review, Progress and export suites are unchanged.

---

## 6. Configuration, limits and evidence

No timed route or payload benchmark was run in this round, unlike the Collections report. The numbers below are design limits and suite durations, not feature performance measurements.

| Item                                                     | Value / observation                                                                    |
| -------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| Recording time limit                                     | 120 s, shown as a visible `m:ss` countdown                                             |
| Long-text part size                                      | ~180 characters, split at a sentence end, then a comma/colon, then a space             |
| Boundary grace before saying highlighting is unavailable | 1,500 ms                                                                               |
| Speakable speeds                                         | 0.75×, 1×, 1.25×; default 1×                                                           |
| Default voice                                            | International English (`en-GB`) when installed, otherwise the first English voice      |
| Highlight mechanism                                      | CSS Custom Highlight API; no DOM mutation, selection preserved                         |
| Moved focus selectors                                    | `data-speech-control`, `data-recorder-control`                                         |
| Full Pest suite duration                                 | ~149 s                                                                                 |
| Full JavaScript suite duration                           | ~123 s                                                                                 |
| Production build                                         | Succeeded; one CSS optimizer warning on `::highlight(speech-word)`                     |
| Live browser pass                                        | Chromium 152 (Electron 44) on Windows, 800×574, six Microsoft English voices           |
| Live read-aloud, highlight, pause/resume/stop            | **PASS** — details in 1.5                                                              |
| Live voice and speed preference round trip               | **PASS** — `PATCH /settings/read-aloud` (303), survives reload, next utterance matches |
| Live unavailable state                                   | **PASS** — forced empty voice list shows the note and removes play/speed controls      |
| Live keyboard, dark/light contrast, height               | **PASS** — Enter/Tab path, contrast 4.59–19.80, controls 28×28 and 48×24 at 800 px     |
| Live network and console                                 | **PASS** — no errors; no non-GET except preference PATCH; no audio/media/blob/upload   |
| Read-aloud with servers stopped                          | **PASS** — PHP and Vite stopped, speech and highlight still worked                     |
| Phone/touch viewport, screen reader, Firefox/Safari      | **Not run**                                                                            |
| Real microphone capture                                  | **Not run** — the automation profile has microphone permission `denied`                |
| Simultaneous tabs                                        | **Observed** — starting in a second tab stops the first (3.7)                          |
| Screenshots                                              | **Not captured** — no visible tab/window for the tool; DOM geometry used instead       |
| Offline app load                                         | **Not run** — read-aloud was tested offline, not loading the app offline               |
| Memory and long-text timing                              | **Not measured**                                                                       |

The build warning is about the CSS optimizer not recognising a custom highlight pseudo-element. It is reported honestly rather than "fixed" because the rule is valid at runtime and the build still completes.

---

## 7. Open questions

1. Which browser and device should be the reference for "verified" read-aloud, now that Chromium on Windows is covered but voice quality and boundary reporting still differ by platform (3.2)?
2. Should the 44 px touch goal apply on desktop too, or is WCAG's 24 px enough for the dense desktop layout (3.4)?
3. Is the first-use hint's per-browser memory (localStorage) the right lifetime, or should it be per-visit?
4. Should a future hosted or recorded provider change the privacy notice before saved text can leave the device? This remains the F8 open question.
5. Should simultaneous tabs coordinate, or is one tab speaking at a time on Windows the documented behaviour (3.7)?
6. Does F8 move to ✅ now that a Chromium pass exists, or only after the phone and screen-reader gaps are closed (3.9)?

---

## 8. Suggested next steps

1. **Finish the device matrix** — run the same read-aloud and recording journeys at 375 px, on a phone, with NVDA or VoiceOver, and on Firefox/Safari. This covers 3.1–3.2 and the still-unmeasured 44 px targets.
2. **Exercise recording with a real microphone** — the automation profile blocks it; a granted permission would verify capture, playback, replacement and discard end to end.
3. **Decide the two-tab rule** — either add cross-tab coordination or document that one tab speaks at a time on Windows (3.7).
4. **Measure 20 record/discard cycles and a 2,000-word passage** so the performance claims stop being assumptions (3.6).
5. **Decide the touch-target rule** app-wide rather than per feature, so voice and Collections do not diverge (3.4).
6. **Keep the report as the evidence record** and now decide whether F8 moves to ✅ with the Chromium pass, or waits for step 1; `features.md` can stay at 🔜 until then (3.9).
7. **Review the branch** — `1231d4b`, `28b303f`, `65482c6` and `af38ed5` hold the Step 6 fixes, `fec0137` the preference test, and this report its own commit.

---

_No new dependency or product behaviour was added. The F8 status line was updated to describe the staged implementation truthfully; no other product document was changed. Automated checks pass, and a live Chromium pass on Windows now verifies the core read-aloud, preference, unavailable, keyboard, contrast, privacy and offline behaviours. The remaining phone, screen-reader, Firefox/Safari, real-microphone and cross-tab gaps are recorded above as limits._
