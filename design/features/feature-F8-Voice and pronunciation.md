# Voice and pronunciation

## Summary

Voice and pronunciation gives the learner two optional aids while practising spoken English:

1. **Speak and listen back** — record a spoken answer, play it back, and compare it with the natural answer read aloud.
2. **Hear saved language** — press the play button on a word or a piece of saved text to hear it in a clear, natural-sounding English voice while each word is highlighted in step with the speech, on every screen that shows saved text: sessions, Collections, notebooks, and review.

The text already saved in sessions, notebooks, and reviews remains the record of practice. Voice adds a listening and speaking aid; it does not replace, edit, or grade that text. This feature uses no AI: playback uses only the browser's built-in speech synthesis, starts only when the learner chooses to play, and never scores pronunciation. Premium's AI Mode ([Premium mode](feature-F17-Premium.md)) uses the same browser speech synthesis and in-browser speech-to-text separately.

**Status:** implemented in stages through Step 6 (polish, accessibility and quality checks). Read-aloud, recording and replay, comparison, Review voice, and the voice and speed preferences are merged. Automated tests pass, and a live Chromium pass on Windows now verifies real read-aloud with installed voices, word highlighting, pause/resume/stop, focus and announcements, the voice and speed preferences round trip, the unavailable state, permission refusal, keyboard operation, dark/light contrast, no autoplay, and read-aloud with the app servers stopped. Still outstanding in the [Step 6 quality report](../quality-reports/quality-report-voice-and-pronunciation.md): a phone/touch viewport, a real screen reader, Firefox/Safari, real-microphone recording, and simultaneous tabs (the pass showed the browser stopping the first tab when a second starts speaking). Its scope and priority remain open in the product spec.

### Assumptions

- The app is **multi-user**: each signed-in learner owns the data this document describes and sees only their own. The single-learner wording below describes one learner's experience; see [Multi-user authentication and accounts](feature-Multi-user%20authentication%20and%20accounts.md).
- Voice is **optional**. Every task stays complete by typing and reading, and no screen becomes voice-only.
- **Read-aloud is independent of recording.** It needs no microphone, asks for no microphone permission, and stays available when recording is refused or unsupported.
- **Read-aloud is not a content reader.** It is offered only beside the learner's saved learning content, one control per piece of text. A table row, card, box, or whole page is never read, and labels, dates, topics, counts, statuses, and controls are never spoken.
- **Recordings are captured and played back on the device for the current visit only.** In this version nothing is uploaded, stored, synced, or exported, and leaving the page discards the recording. Keeping recordings across visits would make them learner files and is a separate decision.
- The **saved text is the source of truth**. Recording an answer, playing a word aloud, or comparing speech never edits saved content or changes what the learner wrote.
- In this version, this feature has **no AI, no recorded audio, and no hosted speech service**. Read-aloud playback uses only the speech synthesis built into the learner's browser and operating system; the app ships no audio files, calls no external speech API, and never grades pronunciation or claims mastery. Premium's AI Mode is a separate, opt-in path.
- Speech quality, accent, and availability vary by device, operating system, and browser. The app defaults to an International English voice when the browser offers one and falls back to another English voice otherwise; the learner can change the voice and the playback speed in Settings. The speed is passed to the browser's speech synthesis for each utterance, so it applies to the voice the browser and device provide; the app cannot change the browser's or operating system's speech settings for anything outside the app. It cannot guarantee a native-sounding accent or a correctness verdict. Adding a higher-quality recorded or hosted voice later is a provider change behind the same playback contract, not a screen redesign.
- **Playback is never automatic.** The learner chooses when to listen on every screen, including review exercises; silence is the default.
- **The speech source is swappable behind one boundary.** Screens depend on a single speech-playback contract, not on the browser API directly, so a recorded or hosted provider can be added later as another adapter. This version still ships only the browser's built-in synthesis and calls no hosted service.
- Word-by-word highlighting depends on the browser reporting where each word begins and ends in the spoken text. Where it does not, playback still works and the app does not pretend to be in sync.
- The highlight is a visual reading aid. It does not replace the text, alter it, or cause every word to be announced separately to a screen reader.
- Microphone capture requires the learner's permission and a secure context (HTTPS or localhost). Browsers enforce this; the app cannot bypass it.
- Speech synthesis is provided by the browser and operating system. The app ships no audio files and calls no speech API of its own; whether a particular voice is generated locally or by the platform vendor is outside the app's control. Read-aloud is expected to work offline wherever the installed voices do, because the app adds no network dependency of its own.
- Playback and recording are available only where the device supports them. Elsewhere the controls are hidden or clearly disabled rather than failing silently.
- Voice use produces **no Progress, streak, or review-activity effect**. It is not a review sitting and does not finish a session.

### Dependencies

- **[Practice sessions](<feature-Practice%20sessions%20(copy%20and%20paste%20entry).md>):** the answer and natural-version boxes, the rich-text editors, the reading page, and the per-question card layout that places a microphone beside each answer.
- **[Review and re-practice](feature-F4-Review%20and%20re-practice.md):** the say-it-again, flashcard, and other exercises, their reveal steps, manual Easy/Okay/Hard rating, and the daily, Quick, and saved-custom practice flows.
- **[Collections](feature-F3-Personal%20collections.md) and [Notebooks](feature-Notebooks.md):** saved vocabulary, phrases, grammar notes, meanings, examples, personal notes, notebook descriptions (read on the notebook page, not in the listing), and notebook entries, shown with their source. These are the main material for read-aloud playback.
- **The shared plain-text projection** used for search, so formatted content is spoken as readable text without its markup.
- **Existing interface patterns:** accessible buttons and toggles, visible focus, live announcements, notices, dark mode, and mobile-first layouts, including the shadcn-vue primitives used for popups and menus.
- **Browser capabilities:** microphone capture and speech synthesis, including the word-boundary information needed for read-along highlighting and the per-utterance rate, plus the secure-context and permission rules that come with them.
- **Settings and stored preferences:** the place where the learner chooses the preferred English voice and the global playback speed, with International English and 1× as the defaults; only those preferences are stored.
- **The [export and backup boundary](feature-F7-Export%20and%20backup.md):** the app does not store learner files today, so audio is outside every export and backup.

### Edge cases

- **Microphone permission is refused, revoked, or blocked by policy.** The learner gets a calm explanation and a way to allow it, and every text task continues to work.
- **No microphone, or capture unsupported.** The record control is absent or disabled with a plain reason; playback still works when it can.
- **No installed English voice, or speech synthesis unsupported.** Read-aloud controls are absent or disabled with a plain reason; recording still works when it can.
- **An insecure page (plain HTTP on a non-local address).** The app says why microphone capture is unavailable instead of showing a control that always fails.
- **Playback needs a learner action.** A browser that blocks automatic speech still works because playback starts only from a press or key.
- **The browser does not report word boundaries.** Playback still works, the app says highlighting is unavailable for that voice or device, and it does not guess the highlight position.
- **Punctuation, contractions, numbers, and abbreviations** may be spoken differently from how they are written. The highlight follows the written word being spoken rather than splitting it incorrectly.
- **The highlighted word must not break the text.** The highlight is inline, keeps the saved text readable and selectable, and does not shift the layout as it moves.
- **A long passage** scrolls the highlighted word into view as it is read, and the learner can still copy or select text while it plays.
- **No network connection.** Read-aloud still works where the browser's installed voices work offline; it never waits on a server.
- **Screen readers** are not fed one announcement per word. The highlight stays visual, and the page announces only when playback starts, stops, or fails.
- **An answer has no natural version, or a natural version has no recording.** Each side is offered on its own; comparison never requires both.
- **An interrupted recording** — an incoming call, a locked screen, a backgrounded tab, or a page navigation — ends safely and is discarded, never presented as saved.
- **Leaving while audio plays** stops the audio; nothing keeps speaking after the learner has moved on.
- **A very long answer or description.** Reading is split into natural pauses with a stop control, so the learner never waits through a whole passage to stop.
- **A reading is paused.** The word already spoken stays highlighted, the pause control becomes resume, and starting another reading stops the paused one rather than leaving it waiting.
- **An accidental long recording** is stopped by a visible time limit with the remaining time shown.
- **Two tabs or two answers at once.** Only one recording is captured and only one item plays at a time; visits do not mix their audio.
- **A saved table cell holds nothing.** No control appears for it, and the empty placeholder or em dash is never spoken.
- **A table is shown on a phone**, where column labels sit above each cell. The labels stay visible for reading, but a cell's control speaks only that cell.
- **A notebook listing card shows a description preview.** The card offers no read-aloud control or hint; the description is read on the notebook page.
- **An entry with details is opened.** The header control reads only the entry's own text, each detail value has its own control, and the detail labels are not spoken.
- **A page shows only interface text**, such as a listing or an empty state. No play control, hint, or unavailable notice invites reading it.
- **A chosen voice disappears** when the device changes. Playback falls back to another available English voice with a plain notice rather than going silent without explanation.
- **A browser ignores the chosen speed.** Playback continues at the speed the device can actually manage, the control still shows the learner's choice, and the highlight stays in step with the audible words rather than the requested rate.
- **The speed popup opens near the edge of a small screen.** It stays within the viewport, does not cover the text being read, and closes without leaving the page scrolled or the layout shifted.
- **Recorded audio is sensitive personal data.** It never leaves the device in this version, is never analysed, and leaves no copy in sessions, notebooks, review history, exports, or backups.
- **Restarting a recording** replaces the previous attempt only after a clearly labelled replace action, so an accidental second press does not silently destroy an attempt the learner wanted to keep.
- **Screen-reader and keyboard use.** Every recording and playback state is reachable and announced, and the visual indicator is never the only signal.
- **Reduced motion.** The recording indicator stays clear without animation.

### Related notes

- The product spec records **"How important is recording and replaying the learner's own voice in the first version?"** as an open question, so this feature is deliberately staged rather than assumed for launch ([spec.md](../spec.md#11-open-questions)).
- The **no-AI decision** in the product spec applies here: content is written or pasted by the learner, and the app does not generate meanings or grade answers. Read-aloud is a device reading aid, not a tutor ([spec.md](../spec.md#10-decisions-made)).
- Read-aloud relies on the **browser's built-in speech synthesis** in this version. The feature ships no recorded audio and calls no hosted speech service; the voices the browser exposes are the only source.
- **The playback source is provider-agnostic.** One speech-playback contract (a port) with interchangeable adapters keeps a future recorded or hosted provider out of the screens. The no-autoplay rule, highlighting, stopping, and learner-facing failures belong to the app, not to the provider.
- Read-along is not pronunciation assessment. The app highlights the words it is speaking and never judges the learner's own pronunciation; the original "correct pronunciation" intent is met by a clear spoken model, not a score.
- **Confirmed 2 December 2026:** read-aloud is offered beside saved learning content in sessions, Collections, notebooks, and review, and does not depend on the recording feature or microphone permission.
- **Confirmed 2 December 2026:** recording and replay are in scope, and recordings stay ephemeral for the current visit.
- **Confirmed 2 December 2026:** International English is the default voice and the learner can change it in Settings. Read-aloud is advertised by a brief hint, started only by an explicit play button, and scrolls the highlighted word into view.
- **Confirmed 2 December 2026:** offline read-aloud is expected wherever the browser's installed voices work offline. A different speech provider remains a future decision behind the same contract.
- **Confirmed 2 December 2026:** read-aloud offers a **0.75×, 1×, or 1.25×** speed choice, defaulting to 1×, set in Settings and also editable from a compact shadcn-vue popup beside a play button. The rate is passed to the browser's speech synthesis, so it applies to the browser or system voice the app uses; the app cannot change speech settings for other apps or the operating system. Speed applies to spoken text, never to the learner's own recording.
- **Confirmed 2 December 2026:** read-aloud is attached to saved learning content only, one control per word, phrase, sentence, table cell, or entry detail value. Cards, rows, listings, and pages are never read whole, and interface text is never spoken.
- **Confirmed 2 December 2026:** a reading can be paused and resumed from the same word beside the stop control. Pausing keeps the highlight on the last spoken word, and only one reading may be playing or paused at a time.
- Review's say-it-again exercise already asks the learner to answer out loud and then compare with the natural answer; the Review specification explicitly leaves room for voice recording there rather than promising it ([F4](feature-F4-Review%20and%20re-practice.md)).
- Voice does not change the **Progress rules**: practice days and streaks come from complete conversations, and review activity counts daily/Quick sittings. Recording speech adds no count and finishes nothing ([F5](feature-F5-Progress%20and%20motivation.md)).
- The **export and backup** specification states the app does not store learner files today. Recordings therefore stay outside all exports, and any future stored audio would need its own data, privacy, and export decisions ([F7](feature-F7-Export%20and%20backup.md)).
- The experience principles still apply: calm, distraction-free, quick on any device, accessible, and supportive rather than judgemental ([spec.md](../spec.md#7-experience-principles)).
- The feature-list entry remains in [features.md](../features.md#future-ideas).

## Goals

- Let the learner hear their own spoken attempt and compare it with the natural answer without leaving the practice screen.
- Let the learner hear a saved word, phrase, or sentence in a clear English voice when they choose to play it, beside that saved text wherever it is read or practised, using the browser's built-in speech synthesis rather than recorded audio or a hosted service.
- Read only the learner's saved learning content, one control per piece of text, and never turn the app into a content reader that speaks cards, rows, labels, dates, counts, statuses, or page chrome.
- Start with an International English voice and let the learner change the voice and playback speed in Settings.
- Make the spoken text easy to follow by highlighting each word in step with the voice and scrolling the current word into view.
- Keep voice fast and optional, so typing and reading are never blocked or slowed by audio controls.
- Keep recorded speech private: on the device, for the current visit, ungraded, and outside Progress and exports.
- Make every voice action work on phone, tablet, and computer with keyboard, screen reader, dark mode, and honest failure states.

## Requirements

### Listening to saved language

1. The learner can hear a saved **word, phrase, or sentence** read aloud from where it is shown, in session content, Collections items, notebook descriptions and entries, and review exercises. Read-aloud requires no microphone permission and stays available when recording is refused or unsupported.
2. The learner can hear **longer saved text** read aloud on request, including a question, an answer, a natural version, a notebook description, a meaning, an example, an entry detail, a grammar note, a personal note, or a mistake correction.
3. The learner starts playback from a visible play button beside the saved text. A brief, dismissible first-use hint makes the option discoverable without starting any audio, and is shown only on a page that actually offers a play button.
4. A play button is the only trigger: tapping words inside a sentence selects text or follows a link and never starts audio by accident.
5. In this version, playback uses a clear English voice from the browser's built-in speech synthesis, defaulting to an International English voice where available, so the learner hears a reliable pronunciation model without recorded audio or a hosted service.
6. Playback starts only when the learner asks. It is never automatic: nothing speaks on page load, when an answer is revealed, when an exercise changes item, or on navigation.
7. While speaking, the **word currently being pronounced is highlighted**, the highlight advances word by word in step with the voice, and the passage scrolls the current word into view when it leaves the visible area.
8. Only one word is highlighted at a time. The highlight stays on the last spoken word while playback is paused and clears when playback stops or finishes.
9. Highlighting follows the written words actually spoken. Formatting markup, punctuation, and controls are not highlighted, and the saved text and its formatting are untouched.
10. Where the device or voice does not report word boundaries, playback still works, the app does not fake the highlight position, and it says that synchronized highlighting is unavailable.
11. Long text is read in natural parts so the learner can stop part-way instead of waiting for the whole passage, and the highlight continues correctly across those parts.
12. The learner can **pause** a reading and **resume** it from the same word, with the highlight kept in place while paused. Finishing or stopping playback leaves the item, its marks, its schedule, and the learner's place unchanged.
13. The learner can replay the same item as often as they like.

### Where read-aloud is attached

Read-aloud serves learning, not general reading. It is attached to the learner's own saved learning content, one control per piece of text. These rules decide what each control reads and where a control may appear.

- **One control, one piece of saved text.** A control reads only the word, phrase, sentence, meaning, example, note, correction, or description it sits beside, never a larger container that mixes that text with the interface.
- **Never a row, card, section, or page reader.** A table row, notebook card, feedback box, question card, results section, and page are never read whole. Reading a whole view is a screen reader's job, not this feature's.
- **Tables read by cell.** In a table of saved entries — such as mistake entries with what was said, the correction, and the example — every non-empty cell has its own control placed with that cell. A control reads that cell only; column headers, the other cells, empty placeholders, badges, and action controls are not included.
- **Entry details read by value.** An entry that opens to show extra detail values offers one control for the entry's own text and one beside each detail value when it is shown; the detail's hard-coded label is not read.
- **Listings stay navigation.** Notebook and session listing cards offer no read-aloud control, even when a description preview appears on the card. A notebook description is read on the notebook page, beside the description itself.
- **Learning content only.** Read-aloud is offered for saved questions, answers, natural versions, feedback the learner saved, vocabulary, phrases, grammar notes, mistakes and corrections, notebook descriptions and entries, review items, and custom-attempt items. It is not offered for navigation, page headers, dates, topics, counts, statuses, ratings, badges, suggestions, confirmations, help text, hints, form labels, or empty states.
- **Nothing invented or empty is spoken.** A control appears only when the text it reads is non-empty. Empty cells, missing values, placeholders such as an em dash, and "not saved" messages are not read.
- **The saved words, not the markup or hidden chrome.** Formatting is not spoken, and text hidden from the learner at the current screen size — such as column labels shown only on small screens — is never spoken.
- **The hint follows the controls.** The first-use hint appears only where read-aloud controls exist; a page without saved learning content shows neither the hint nor an unavailable notice.
- **Exercise blanks.** In a fill-in-the-blank sentence, the missing word is spoken as "blank" rather than as underscores or placeholder characters.

### Recording and replaying an answer

14. Beside each answer, the learner can **record** their spoken attempt with one clear action.
15. The first use explains that the browser will ask for microphone permission. Refusing leaves the text answer and every other feature working normally.
16. While recording, a visible indicator shows that the microphone is live, and one action stops the recording.
17. After stopping, the learner can **play back** the recording, start over, or discard it.
18. Starting a new recording replaces the previous attempt only through a clearly labelled replace action.
19. A recording belongs to the current visit only. Leaving the page, closing the tab, or finishing the session discards it. It is never saved as session content and never triggers autosave.
20. Only one recording is captured at a time and only one item plays at a time.
21. Recording has a visible time limit with the remaining time shown, so an accidental long recording ends safely.
22. The app does not upload, analyse, or score the recording. The learner only hears their own voice played back locally.
23. The answer text remains the saved record. Recording neither edits nor replaces it and does not finish the session or change any count.

### Comparing with the natural answer

24. Where a natural version exists, the learner can play it aloud next to their own recording.
25. The two controls are clearly labelled, **Your recording** and **Natural answer**, so they cannot be confused.
26. The learner can play either side first, replay either side, and stop either side. Nothing advances automatically.
27. Comparison is the learner's own judgement. The app never declares the attempt correct or incorrect and never sets a rating by itself.

### Review practice

28. In a say-it-again exercise, the learner can optionally record their spoken answer, play it back, and then hear the natural answer, with the same read-along highlight, alongside the existing reveal of the natural answer.
29. In flashcards and other exercises, the learner can hear the shown word, phrase, or sentence aloud, with its highlight, without revealing the answer or interrupting the exercise.
30. Voice use in daily, Quick, or saved custom practice changes no rating, schedule, mark, streak, Progress total, or review-activity count. The learner still rates manually.
31. A saved custom attempt's recording is never part of its snapshot or history.

### Privacy, boundaries, and data

32. Recorded audio stays on the learner's device for the current visit. It is not sent to the app's server, a third party, or a hosted speech service.
33. The app stores no audio file, so recordings do not appear in sessions, Collections, notebooks, review history, exports, or backups.
34. The app never records in the background. Capture starts only from the learner's action and stops when they stop, leave, or the visit ends.
35. Recordings are never analysed, used for training, or used to infer anything about the learner.
36. In this version, read-aloud uses only the browser's built-in speech synthesis: the app ships no recorded audio files and calls no hosted speech service, so it works offline wherever the installed voices do. It does not generate language, grade pronunciation, or claim mastery; it only speaks the learner's saved text.
37. Voice use adds no item to any progress measure and finishes no session or review by itself.

### Failure, fallback, and availability

38. If microphone permission is refused or revoked, the app explains how to allow it and lets the learner carry on by typing. Read-aloud and every other feature still work; nothing else is blocked.
39. If there is no microphone or no supported capture, the record control is hidden or disabled with a plain explanation, and the text task remains complete.
40. If there is no installed English voice or no supported playback, the read-aloud control is hidden or disabled with a plain explanation, and the text task remains complete.
41. A secure-context or unsupported-browser limitation is stated in plain language rather than shown as a control that always fails.
42. An interrupted recording ends safely and is discarded without pretending it was saved.
43. A playback that cannot start tells the learner plainly and offers a retry when possible, without blocking the page.
44. Starting a recording in another tab does not mix or corrupt recordings. Each visit's audio stays independent.
45. Leaving a page while audio plays stops it. No audio continues after the learner has moved on.

### Experience and accessibility

46. Controls work on phone, tablet, and desktop in light and dark mode without sideways scrolling, with the microphone within thumb reach beside the answer.
47. Every control has a visible label or an accessible name, visible keyboard focus, and a full keyboard path to record, stop, play, and replay.
48. Recording and playback states are announced to assistive technology, not shown by colour or animation alone.
49. The recording indicator stays clear with reduced motion and does not depend on animation.
50. The moving word highlight is clear in light and dark mode, has enough contrast to follow, and does not rely on colour alone. It does not animate when reduced motion is requested.
51. Text remains complete and primary. Every voice action has an equivalent way to read or type the same content, the highlight is an aid rather than a replacement, and no exercise becomes voice-only.
52. Screen readers can reach the controls in a sensible order and understand which answer or item each belongs to, and the highlight does not interrupt them with one announcement per word.

### Voice preference

53. The learner can change the preferred English voice in Settings, choosing from the voices the playback provider offers.
54. International English is the default when the provider offers it. If it is not available, the app falls back to another English voice and says so plainly.
55. The chosen voice is remembered and applies wherever read-aloud is offered, without changing any learning data.
56. The learner can choose a playback speed of **0.75×, 1×, or 1.25×** in Settings, with **1×** as the default. This is one global preference for spoken text.
57. The learner can also change the speed from a compact control beside a play button, opened in a popup so the page layout is not disturbed. It edits the same global preference rather than a per-item setting.
58. The chosen speed is remembered and applies wherever spoken text is read aloud, including the natural answer, without changing any learning data. It does not change the playback of the learner's own recording.

### Extensibility

59. The learner-visible experience depends on one speech-playback contract, not on a particular speech source. Adding a different provider later must not change the controls, labels, no-autoplay rule, highlight behaviour, stopping, speed handling, or failure messages.
60. A different speech provider is switched on deliberately and never by default. This version ships only the browser's built-in speech synthesis and calls no hosted service.

## Technical

This is a high-level implementation sequence, not a final component, API, or schema design. Settle the open questions and confirm platform support before building.

1. **Settle the boundary first.** Confirm that this version records and plays audio only on the device, stores nothing, grades nothing, and leaves every Progress and export rule unchanged. Read-aloud uses only the browser's built-in speech synthesis: no recorded audio pack and no hosted speech service. Keep the speech source behind one provider-agnostic boundary, chosen in one place, so a later recorded or hosted adapter cannot reach into the screens. Decide which screens offer recording and which offer read-aloud, so the feature does not spread into unrelated surfaces.
2. **Define one speech-playback contract and implement the browser adapter.** Give the app a single interface (a port) covering availability, the voice list and selection, the playback rate, speaking, pause and resume, stop, word-boundary events, and failure states. Implement it first with the browser's speech synthesis. Detect built-in synthesis, available voices, boundary support, and browser support as capabilities with a text-only fallback; recording capability (microphone, permission, secure context) is detected separately for the record control. Screens, the highlight, the comparison, and Review depend only on this contract; optional capabilities are declared by the adapter rather than assumed. A future recorded or hosted adapter implements the same contract and is selected in the same one place, so no screen changes and the no-autoplay rule stays in the app.
3. **Build read-aloud on the shared plain-text projection, attached to exact saved text.** Speak only the readable text of saved content, ignore formatting markup, choose the clearest available English voice, and provide start, pause/resume, stop, and replay through an explicit play button with a brief, dismissible first-use hint — never by tapping words inside the text. Attach each control to the exact saved-text element it reads: a question, answer, or natural version; a Collections word, meaning, example, or note; a notebook description on the notebook page or one notebook entry; one feedback table cell; one entry detail value; a review exercise item; a results item; or a custom-attempt item. Never attach a control to a row, card, box, section, listing, or page, because those containers mix saved text with labels, dates, topics, counts, statuses, badges, and controls. Give a table cell and an entry detail value their own control so nothing else is read with them, and show no control for empty content. Map the browser's word-boundary information back to the written words so the highlight advances with the voice and scrolls the current word into view, and split long text into natural parts that stop cleanly on navigation. Where boundaries are unavailable, play without a synchronized highlight and say so. Because the default provider uses installed voices and makes no network request, it works offline wherever those voices do.
4. **Add per-answer recording.** Put the control beside the answer in the existing question layout. Model the states plainly — idle, requesting permission, recording, recorded, playing — and keep the audio in memory only. Discard it on stop, replace, navigation, tab close, or session finish, and never connect it to autosave or session writes.
5. **Add the comparison flow.** Place the learner's recording and the spoken natural answer side by side under distinct labels. Allow either side to play first, replay, or stop, with no automatic reveal, advance, or rating.
6. **Extend voice into Review.** Offer recording and comparison in say-it-again and read-aloud in flashcards and other exercises. Keep the existing manual rating and all review, schedule, streak, Progress, and snapshot behaviour unchanged.
7. **Add the voice and speed preferences, plus honest availability states.** Default to an International English voice when the provider offers one, fall back plainly to another English voice when it does not, and let the learner change the preferred voice in Settings. Offer 0.75×, 1×, and 1.25× playback speed with 1× as the default, applying it to spoken text but not to the learner's own recording. Make speed one global preference, set in Settings and also editable from a compact control beside each play button that opens in a shadcn-vue popup, so the same choice can be changed at the point of listening without adding clutter to the page. Remember only those preferences. The voice list and speed support come from the playback contract, so a future provider can offer its own voices without changing the screen. When capture or playback is unavailable, hide or disable the affected control with a plain explanation rather than a dead button.
8. **Verify privacy and non-effects.** Confirm through the learner's own routes that recorded audio never leaves the device, no audio is stored, no network request carries the recording, and no learning data, Progress value, or export changes because of voice use. Confirm the default browser provider makes no external speech request and that swapping providers stays confined to its adapter and the single selection point.
9. **Polish and qualify the result.** Check performance with long text and repeated recordings, highlight accuracy, scrolling, and contrast in light and dark mode, the first-use hint and explicit play controls, offline behaviour where the installed voices allow it, keyboard and screen-reader use, reduced motion, mobile and desktop layouts, and simultaneous tabs. Record what was actually tested rather than repeating this document's acceptance criteria.

## Implementation Steps

These are ordered, reviewable stages. Each stage leaves a usable, learner-visible improvement. The tests are acceptance requirements, not evidence that anything is already implemented.

### Step 1: Text-to-speech for saved text with word-by-word highlighting

**What it delivers:** The learner can press a play button beside a saved piece of learning content and hear it through the browser's built-in speech synthesis, while the word being spoken is highlighted in step with the audio, with clear pause/resume and stop actions and no change to saved content. Each control is attached to one saved piece of text — per table cell and per entry detail value — and never to a row, card, listing, or page. The read-aloud runs behind one speech-playback contract whose first adapter is the browser.

#### Tests

- The learner can play saved text on the surfaces where it is read and practised: session questions, answers, and natural versions; Collections items with meanings, examples, and notes; notebook descriptions on the notebook page and notebook entries; and review exercises.
- The learner can play a vocabulary word, a phrase, a natural version, and a long answer from their usual screens.
- Read-aloud works with microphone permission refused or unavailable, and on a device with no microphone; it never asks for microphone permission.
- A surface with no saved readable text does not show a play control or a read-aloud hint.
- No control reads a whole table row, notebook card, feedback box, question card, results section, or page.
- In a feedback table, every non-empty cell has its own play control and reads only that cell; column headers, other cells, empty placeholders, and badges are never spoken.
- A notebook listing card offers no read-aloud control or hint, even when a description preview appears on it; the description is read on the notebook page.
- An opened entry's header control reads only the entry's own text; each detail value has its own control, and the detail labels are not spoken.
- Text hidden by screen size, such as column labels shown only on small screens, is never spoken on any layout.
- A fill-in-the-blank sentence speaks the missing word as "blank", not as underscores or placeholder characters.
- A visible play button starts reading, and a brief, dismissible first-use hint makes it discoverable without starting audio.
- The word being pronounced is highlighted as it is spoken, and the highlight advances word by word in step with the voice.
- The current word scrolls into view when the highlight moves beyond the visible area.
- Only one word is highlighted at a time. It stays on the last spoken word while paused, clears when playback stops or finishes, and restarts correctly on replay.
- Highlighting follows the written words being spoken and does not highlight formatting markup; the saved text and its formatting stay unchanged.
- Punctuation, contractions, numbers, and hyphenated words are highlighted as whole spoken words rather than split incorrectly.
- Tapping words inside the text selects text or follows links and never starts playback.
- On a device or voice that does not report word boundaries, playback still works, no false highlight is shown, and the limitation is stated plainly.
- Long text is read in parts and can be stopped part-way, with the highlight continuing correctly across the parts.
- A reading can be paused and resumed from the same word, and pausing keeps its highlight rather than clearing it.
- Starting another reading stops a paused one, so no reading waits to resume later.
- The play, pause/resume, and stop controls are keyboard operable, have accessible names, and announce their state.
- No item speaks on page load, when an answer is revealed, when an exercise changes item, or on navigation; playback starts only from a learner action.
- Playback uses the browser's built-in speech synthesis: the feature ships no recorded audio files and makes no request to a hosted speech service.
- Read-aloud works with no network connection where the browser's installed voices work offline.
- The screens and highlight depend only on the speech-playback contract: replacing the browser adapter with a test double changes no learner-visible behaviour.
- An adapter that cannot report word boundaries still gets the declared no-highlight fallback without a screen change.
- The default build selects the browser adapter; a different provider is never enabled by accident.
- Playing, stopping, and replaying leave the item, its marks, its schedule, and the page position unchanged.
- Text that looks like markup or a command is spoken as plain text and cannot affect the page.
- A device without an English voice shows a plain explanation and leaves the rest of the page working.
- The highlight is visible in light and dark mode without relying on colour alone, and the text stays selectable while it plays.
- A screen reader is not given one live announcement per highlighted word.

### Step 2: Record and replay an answer

**What it delivers:** The learner can record a spoken answer beside any answer, stop it, and play it back during the same visit, with permission, interruption, and discard behaviour handled calmly.

#### Tests

- Each answer offers a clearly labelled record action in the existing question layout.
- With permission granted, the learner can record, see a live indicator, stop, and play the recording back.
- With permission refused or revoked, the app explains how to allow it and the text answer and all other features still work.
- Starting a new recording asks the learner to replace the previous attempt, and cancelling leaves it untouched.
- The recording time limit is visible, and an overlong recording stops safely.
- Only one recording is captured at a time, and only one item plays at a time.
- Leaving the page, refreshing, closing the tab, or finishing the session discards the recording.
- Recording and discarding cause no session save, no autosave, and no change to questions, answers, feedback, statuses, or counts.
- An interrupted recording ends and is discarded instead of being shown as saved.
- Recording and playback states are usable by keyboard and announced to assistive technology.
- No network request carries the recorded audio.

### Step 3: Compare an answer with the natural answer

**What it delivers:** The learner can hear their own recording and the natural answer side by side under distinct labels, judge the comparison themselves, and never trigger an automatic verdict or rating.

#### Tests

- The comparison offers **Your recording** and **Natural answer** as separately labelled controls.
- Either side can be played first, replayed, and stopped, and neither advances the screen automatically.
- The natural answer is spoken from its plain text even when it is formatted.
- An answer with no natural version still offers the recording; a natural version with no recording still plays aloud.
- The app never labels the attempt correct or incorrect and never sets a rating by itself.
- Using the comparison changes no saved content, marks, schedule, streak, Progress value, or review activity.

### Step 4: Voice in Review practice

**What it delivers:** Say-it-again, flashcards, and other exercises can use recording, playback, and read-aloud without changing the review flow, the manual rating, or any reporting.

#### Tests

- In say-it-again, the learner can record, replay, and hear the natural answer, then rate the attempt manually as before.
- In a flashcard, the learner can hear the shown word, phrase, or sentence without revealing the answer, and revealing still works normally.
- Daily, Quick, and saved custom practice keep their existing ratings, schedules, marks, streaks, Progress totals, and review-activity counts when voice is used.
- A saved custom attempt's snapshot and history contain no audio.
- Exiting or finishing a review discards any recording and stops any playback.
- The review's existing navigation, exit, and finish behaviour still works with the voice controls present.

### Step 5: Settings voice and speed choices, International English default, and honest availability states

**What it delivers:** The learner can change their preferred English voice and playback speed in Settings, and speed from a compact popup beside any play button; International English and 1× are used by default where offered; the choices are remembered as global preferences; and unsupported or unavailable voice equipment is explained instead of shown as a broken control.

#### Tests

- Settings offers the English voices the playback provider exposes, with International English preselected when available.
- The learner can change the voice in Settings; the choice survives a reload and applies on every surface where read-aloud is offered.
- Settings offers 0.75×, 1×, and 1.25× speed choices with 1× selected by default; the choice survives a reload and applies wherever spoken text is read aloud.
- A compact control beside a play button opens a popup with the same three speeds, changes the same global preference, and updates Settings and every other surface without disturbing the layout.
- The speed popup is keyboard operable, has useful accessible names, closes on Escape or outside click, does not start playback when opened, and shows the currently chosen speed.
- At 0.75× the speech is clearly slower and at 1.25× clearly faster, the highlight stays in step with the audible words, and the learner's own recording still plays at its natural speed.
- When International English is unavailable, the app falls back to another English voice and says so plainly.
- When only one usable English voice exists, no unnecessary choice is shown.
- A chosen voice that disappears falls back to another available English voice with a plain notice.
- When capture is unavailable, the record control is hidden or disabled with a plain explanation, and text and playback still work.
- When playback is unavailable, the read-aloud control is hidden or disabled with a plain explanation, and text and recording still work.
- An insecure page explains why capture is unavailable and does not show a control that always fails.
- The voice list and chosen voice come from the playback contract, so a future provider can offer its own voices without changing the screen.
- Changing the voice or speed preference writes only that preference and changes no learning data.

### Step 6: Polish, accessibility, and quality checks

**What it delivers:** Voice is fast, private, accessible, and consistent across devices, dark mode, and assistive technology, with the checks actually run recorded before the feature is called complete.

#### Tests

- A keyboard-only learner can reach and operate every record, stop, play, replay, voice-choice, and speed control in a sensible order, including the speed popup.
- The speed popup opens and closes without shifting the surrounding layout, starting playback, or trapping focus.
- A screen reader announces idle, permission requested, recording, recorded, playing, stopped, and error states without relying on colour or animation.
- Focus stays sensible after the permission prompt and after recording stops; no control traps focus or disappears underneath it.
- The layout works on phone, tablet, and desktop in light and dark mode, with no sideways scrolling and touch targets that are easy to hit.
- The recording indicator remains clear with reduced motion enabled.
- Long text starts playback promptly, repeated record-and-discard cycles do not grow memory, and the page stays responsive while audio plays.
- The first-use hint appears once, can be dismissed, and never starts audio by itself.
- A long passage scrolls the highlighted word into view without breaking text selection or copy.
- Every surface was audited against the placement rules: no row, card, section, listing, or page is read whole, and no label, date, topic, count, status, badge, help text, or empty placeholder is spoken.
- Each speed choice (0.75×, 1×, 1.25×) keeps the highlight in step with the audible words and stays clear in light and dark mode.
- Read-aloud works with the network disabled where the installed voices are available offline.
- Recorded audio never leaves the device: inspecting network activity shows no upload, and no session, notebook, review, export, or Progress value changes because of voice use.
- Navigating away, refreshing, or closing the tab mid-recording leaves no stored audio and no unfinished state behind.
- Two tabs using voice at the same time do not interfere with each other.
- Existing text-only practice, review, Progress, and export behaviour and their tests still pass.
- The feature's status, open questions, and any limits discovered during the build are recorded honestly.

## Open Questions

1. If a recorded or hosted speech provider is added later, which provider, and what notice or consent is needed before saved text leaves the device? This remains a future decision behind the playback contract.
