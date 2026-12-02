# Voice and pronunciation

## Summary

Voice and pronunciation gives the learner two optional aids while practising spoken English:

1. **Speak and listen back** — record a spoken answer, play it back, and compare it with the natural answer read aloud.
2. **Hear saved language** — tap a word or a piece of saved text to hear it in a clear, natural-sounding English voice while each word is highlighted in step with the speech, on every screen that shows saved text: sessions, Collections, notebooks, and review.

The text already saved in sessions, notebooks, and reviews remains the record of practice. Voice adds a listening and speaking aid; it does not replace, edit, or grade that text. The app still contains no AI: playback uses only the browser's built-in speech synthesis, starts only when the learner chooses to play, and never scores pronunciation.

**Status:** future idea (⚪). This document is not part of the first version and is not evidence that any voice behaviour has been implemented. Its scope and priority are still open in the product spec.

### Assumptions

- The app is for **one learner** on their own phone, tablet, or computer, using the device's microphone and speakers.
- Voice is **optional**. Every task stays complete by typing and reading, and no screen becomes voice-only.
- **Read-aloud is independent of recording.** It needs no microphone, asks for no microphone permission, and stays available when recording is refused or unsupported.
- **Recordings are captured and played back on the device for the current visit only.** In this version nothing is uploaded, stored, synced, or exported, and leaving the page discards the recording. Keeping recordings across visits would make them learner files and is a separate decision.
- The **saved text is the source of truth**. Recording an answer, playing a word aloud, or comparing speech never edits saved content or changes what the learner wrote.
- In this version, the app has **no AI, no recorded audio, and no hosted speech service**. Read-aloud playback uses only the speech synthesis built into the learner's browser and operating system; the app ships no audio files, calls no external speech API, and never grades pronunciation or claims mastery.
- Speech quality, accent, and availability vary by device, operating system, and browser. The app uses the natural English voice the device offers, but cannot guarantee a native-sounding accent or a correctness verdict. Adding a higher-quality recorded or hosted voice later is a provider change behind the same playback contract, not a screen redesign.
- **Playback is never automatic.** The learner chooses when to listen on every screen, including review exercises; silence is the default.
- **The speech source is swappable behind one boundary.** Screens depend on a single speech-playback contract, not on the browser API directly, so a recorded or hosted provider can be added later as another adapter. This version still ships only the browser's built-in synthesis and calls no hosted service.
- Word-by-word highlighting depends on the browser reporting where each word begins and ends in the spoken text. Where it does not, playback still works and the app does not pretend to be in sync.
- The highlight is a visual reading aid. It does not replace the text, alter it, or cause every word to be announced separately to a screen reader.
- Microphone capture requires the learner's permission and a secure context (HTTPS or localhost). Browsers enforce this; the app cannot bypass it.
- Speech synthesis is provided by the browser and operating system. The app ships no audio files and calls no speech API of its own; whether a particular voice is generated locally or by the platform vendor is outside the app's control, and offline playback is not promised.
- Playback and recording are available only where the device supports them. Elsewhere the controls are hidden or clearly disabled rather than failing silently.
- Voice use produces **no Progress, streak, or review-activity effect**. It is not a review sitting and does not finish a session.

### Dependencies

- **[Practice sessions](<feature-Practice%20sessions%20(copy%20and%20paste%20entry).md>):** the answer and natural-version boxes, the rich-text editors, the reading page, and the per-question card layout that places a microphone beside each answer.
- **[Review and re-practice](feature-F4-Review%20and%20re-practice.md):** the say-it-again, flashcard, and other exercises, their reveal steps, manual Easy/Okay/Hard rating, and the daily, Quick, and saved-custom practice flows.
- **[Collections](feature-F3-Personal%20collections.md) and [Notebooks](feature-Notebooks.md):** saved vocabulary, phrases, grammar notes, meanings, examples, personal notes, notebook descriptions, and listing previews, shown with their source. These are the main material for read-aloud playback.
- **The shared plain-text projection** used for search, so formatted content is spoken as readable text without its markup.
- **Existing interface patterns:** accessible buttons and toggles, visible focus, live announcements, notices, dark mode, and mobile-first layouts.
- **Browser capabilities:** microphone capture and speech synthesis, including the word-boundary information needed for read-along highlighting, plus the secure-context and permission rules that come with them.
- **Settings and stored preferences:** an optional place to remember the learner's preferred available voice, if that choice is adopted.
- **The [export and backup boundary](feature-F7-Export%20and%20backup.md):** the app does not store learner files today, so audio is outside every export and backup.

### Edge cases

- **Microphone permission is refused, revoked, or blocked by policy.** The learner gets a calm explanation and a way to allow it, and every text task continues to work.
- **No microphone, or capture unsupported.** The record control is absent or disabled with a plain reason; playback still works when it can.
- **No installed English voice, or speech synthesis unsupported.** Read-aloud controls are absent or disabled with a plain reason; recording still works when it can.
- **An insecure page (plain HTTP on a non-local address).** The app says why microphone capture is unavailable instead of showing a control that always fails.
- **Playback needs a learner action.** A browser that blocks automatic speech still works because playback starts only from a press or key.
- **The browser does not report word boundaries.** Playback still works, the app says highlighting is unavailable for that voice or device, and it does not guess the highlight position.
- **Punctuation, contractions, numbers, and abbreviations** may be spoken differently from how they are written. The highlight follows the written word being spoken rather than splitting it incorrectly.
- **Tapping another word while speaking** restarts the reading from that word instead of layering two playbacks.
- **The highlighted word must not break the text.** The highlight is inline, keeps the saved text readable and selectable, and does not shift the layout as it moves.
- **A long passage** keeps the highlight in view without stealing the learner's scroll position, and the learner can still copy or select text while it plays.
- **Screen readers** are not fed one announcement per word. The highlight stays visual, and the page announces only when playback starts, stops, or fails.
- **An answer has no natural version, or a natural version has no recording.** Each side is offered on its own; comparison never requires both.
- **An interrupted recording** — an incoming call, a locked screen, a backgrounded tab, or a page navigation — ends safely and is discarded, never presented as saved.
- **Leaving while audio plays** stops the audio; nothing keeps speaking after the learner has moved on.
- **A very long answer or description.** Reading is split into natural pauses with a stop control, so the learner never waits through a whole passage to stop.
- **An accidental long recording** is stopped by a visible time limit with the remaining time shown.
- **Two tabs or two answers at once.** Only one recording is captured and only one item plays at a time; visits do not mix their audio.
- **A chosen voice disappears** when the device changes. Playback falls back to another available English voice with a plain notice rather than going silent without explanation.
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
- **Confirmed 2 December 2026:** read-aloud is offered wherever saved text is displayed — sessions, Collections, notebooks, and review — and does not depend on the recording feature or microphone permission.
- Review's say-it-again exercise already asks the learner to answer out loud and then compare with the natural answer; the Review specification explicitly leaves room for voice recording there rather than promising it ([F4](feature-F4-Review%20and%20re-practice.md)).
- Voice does not change the **Progress rules**: practice days and streaks come from complete conversations, and review activity counts daily/Quick sittings. Recording speech adds no count and finishes nothing ([F5](feature-F5-Progress%20and%20motivation.md)).
- The **export and backup** specification states the app does not store learner files today. Recordings therefore stay outside all exports, and any future stored audio would need its own data, privacy, and export decisions ([F7](feature-F7-Export%20and%20backup.md)).
- The experience principles still apply: calm, distraction-free, quick on any device, accessible, and supportive rather than judgemental ([spec.md](../spec.md#7-experience-principles)).
- The feature-list entry remains in [features.md](../features.md#future-ideas).

## Goals

- Let the learner hear their own spoken attempt and compare it with the natural answer without leaving the practice screen.
- Let the learner hear a saved word, phrase, or sentence in a clear English voice when they choose to play it, on every screen where it appears, using the browser's built-in speech synthesis rather than recorded audio or a hosted service.
- Make the spoken text easy to follow by highlighting each word in step with the voice, including when the learner starts from a chosen word.
- Keep voice fast and optional, so typing and reading are never blocked or slowed by audio controls.
- Keep recorded speech private: on the device, for the current visit, ungraded, and outside Progress and exports.
- Make every voice action work on phone, tablet, and computer with keyboard, screen reader, dark mode, and honest failure states.

## Requirements

### Listening to saved language

1. The learner can hear a saved **word or phrase** read aloud from where it is shown, on every surface that displays saved text: session content, Collections items, notebook listings and descriptions, notebook entries, and review exercises. Read-aloud requires no microphone permission and stays available when recording is refused or unsupported.
2. The learner can hear **longer saved text** read aloud on request wherever it appears, including a question, an answer, a natural version, a notebook description, a meaning, an example, a grammar note, a personal note, or a mistake correction.
3. The learner starts playback from a control on the word or text, or by activating the word itself.
4. In longer text, the learner can start from a chosen word and the reading continues from that point. Tapping another word while speaking restarts there.
5. In this version, playback uses a clear English voice from the browser's built-in speech synthesis, so the learner hears a reliable pronunciation model without recorded audio or a hosted service.
6. Playback starts only when the learner asks. It is never automatic: nothing speaks on page load, when an answer is revealed, when an exercise changes item, or on navigation.
7. While speaking, the **word currently being pronounced is highlighted**, and the highlight advances word by word in step with the voice.
8. Only one word is highlighted at a time, and the highlight clears when playback stops or finishes.
9. Highlighting follows the written words actually spoken. Formatting markup, punctuation, and controls are not highlighted, and the saved text and its formatting are untouched.
10. Where the device or voice does not report word boundaries, playback still works, the app does not fake the highlight position, and it says that synchronized highlighting is unavailable.
11. Long text is read in natural parts so the learner can stop part-way instead of waiting for the whole passage, and the highlight continues correctly across those parts.
12. Finishing or stopping playback leaves the item, its marks, its schedule, and the learner's place unchanged.
13. The learner can replay the same item as often as they like.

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
36. In this version, read-aloud uses only the browser's built-in speech synthesis: the app ships no recorded audio files and calls no hosted speech service. It does not generate language, grade pronunciation, or claim mastery; it only speaks the learner's saved text.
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

### Extensibility

53. The learner-visible experience depends on one speech-playback contract, not on a particular speech source. Adding a different provider later must not change the controls, labels, no-autoplay rule, highlight behaviour, stopping, or failure messages.
54. A different speech provider is switched on deliberately and never by default. This version ships only the browser's built-in speech synthesis and calls no hosted service.

## Technical

This is a high-level implementation sequence, not a final component, API, or schema design. Settle the open questions and confirm platform support before building.

1. **Settle the boundary first.** Confirm that this version records and plays audio only on the device, stores nothing, grades nothing, and leaves every Progress and export rule unchanged. Read-aloud uses only the browser's built-in speech synthesis: no recorded audio pack and no hosted speech service. Keep the speech source behind one provider-agnostic boundary, chosen in one place, so a later recorded or hosted adapter cannot reach into the screens. Decide which screens offer recording and which offer read-aloud, so the feature does not spread into unrelated surfaces.
2. **Define one speech-playback contract and implement the browser adapter.** Give the app a single interface (a port) covering availability, the voice list and selection, speaking from a chosen word, stop, word-boundary events, and failure states. Implement it first with the browser's speech synthesis. Detect built-in synthesis, available voices, boundary support, and browser support as capabilities with a text-only fallback; recording capability (microphone, permission, secure context) is detected separately for the record control. Screens, the highlight, the comparison, and Review depend only on this contract; optional capabilities are declared by the adapter rather than assumed. A future recorded or hosted adapter implements the same contract and is selected in the same one place, so no screen changes and the no-autoplay rule stays in the app.
3. **Build read-aloud on the shared plain-text projection.** Speak only the readable text of saved content, ignore formatting markup, choose the clearest available English voice, and provide start, stop, and replay only on the learner's action. Offer it wherever saved text is displayed — session questions, answers, and natural versions; Collections items with meanings, examples, and notes; notebook listings, descriptions, and entries; and review exercises — rather than on one screen only. Map the browser's word-boundary information back to the written words so the highlight advances with the voice, allow reading to start from a chosen word, and split long text into natural parts that stop cleanly on navigation. Where boundaries are unavailable, play without a synchronized highlight and say so.
4. **Add per-answer recording.** Put the control beside the answer in the existing question layout. Model the states plainly — idle, requesting permission, recording, recorded, playing — and keep the audio in memory only. Discard it on stop, replace, navigation, tab close, or session finish, and never connect it to autosave or session writes.
5. **Add the comparison flow.** Place the learner's recording and the spoken natural answer side by side under distinct labels. Allow either side to play first, replay, or stop, with no automatic reveal, advance, or rating.
6. **Extend voice into Review.** Offer recording and comparison in say-it-again and read-aloud in flashcards and other exercises. Keep the existing manual rating and all review, schedule, streak, Progress, and snapshot behaviour unchanged.
7. **Add the voice preference and honest availability states.** If the provider offers several English voices, let the learner choose one and remember it as a preference only. The voice list comes from the playback contract, so a future provider can offer its own voices without changing the screen. When capture or playback is unavailable, hide or disable the affected control with a plain explanation rather than a dead button.
8. **Verify privacy and non-effects.** Confirm through the learner's own routes that recorded audio never leaves the device, no audio is stored, no network request carries the recording, and no learning data, Progress value, or export changes because of voice use. Confirm the default browser provider makes no external speech request and that swapping providers stays confined to its adapter and the single selection point.
9. **Polish and qualify the result.** Check performance with long text and repeated recordings, highlight accuracy and contrast in light and dark mode, keyboard and screen-reader use, reduced motion, mobile and desktop layouts, and simultaneous tabs. Record what was actually tested rather than repeating this document's acceptance criteria.

## Implementation Steps

These are ordered, reviewable stages. Each stage leaves a usable, learner-visible improvement. The tests are acceptance requirements, not evidence that anything is already implemented.

### Step 1: Text-to-speech for saved text with word-by-word highlighting

**What it delivers:** The learner can tap a word or a text's play control and hear it through the browser's built-in speech synthesis on any screen that displays saved text, while the word being spoken is highlighted in step with the audio, with a clear stop action and no change to saved content. The read-aloud runs behind one speech-playback contract whose first adapter is the browser.

#### Tests

- The learner can play saved text on every surface that shows it: session questions, answers, and natural versions; Collections items with meanings, examples, and notes; notebook listings, descriptions, and entries; and review exercises.
- The learner can play a vocabulary word, a phrase, a natural version, and a long answer from their usual screens.
- Read-aloud works with microphone permission refused or unavailable, and on a device with no microphone; it never asks for microphone permission.
- A surface with no saved readable text does not show a play control.
- In longer text, the learner can start from a chosen word and the reading continues from there.
- The word being pronounced is highlighted as it is spoken, and the highlight advances word by word in step with the voice.
- Only one word is highlighted at a time, and the highlight clears when playback stops or finishes and restarts correctly on replay.
- Highlighting follows the written words being spoken and does not highlight formatting markup; the saved text and its formatting stay unchanged.
- Punctuation, contractions, numbers, and hyphenated words are highlighted as whole spoken words rather than split incorrectly.
- Tapping another word while playback is running restarts from that word instead of layering two playbacks.
- On a device or voice that does not report word boundaries, playback still works, no false highlight is shown, and the limitation is stated plainly.
- Long text is read in parts and can be stopped part-way, with the highlight continuing correctly across the parts.
- No item speaks on page load, when an answer is revealed, when an exercise changes item, or on navigation; playback starts only from a learner action.
- Playback uses the browser's built-in speech synthesis: the feature ships no recorded audio files and makes no request to a hosted speech service.
- The screens and highlight depend only on the speech-playback contract: replacing the browser adapter with a test double changes no learner-visible behaviour.
- An adapter that cannot report word boundaries still gets the declared no-highlight fallback without a screen change.
- The default build selects the browser adapter; a different provider is never enabled by accident.
- Playing, stopping, and replaying leave the item, its marks, its schedule, and the page position unchanged.
- Text that looks like markup or a command is spoken as plain text and cannot affect the page.
- A device without an English voice shows a plain explanation and leaves the rest of the page working.
- The play and stop controls are keyboard operable, have accessible names, and announce their state.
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

### Step 5: Voice choice, remembered preference, and honest availability states

**What it delivers:** The learner can choose among the English voices the playback provider offers, the choice is remembered as a preference, and unsupported or unavailable voice equipment is explained instead of shown as a broken control.

#### Tests

- When the device offers several English voices, the learner can choose one and the choice survives a reload.
- When only one usable English voice exists, no unnecessary choice is shown.
- A chosen voice that disappears falls back to another available English voice with a plain notice.
- When capture is unavailable, the record control is hidden or disabled with a plain explanation, and text and playback still work.
- When playback is unavailable, the read-aloud control is hidden or disabled with a plain explanation, and text and recording still work.
- An insecure page explains why capture is unavailable and does not show a control that always fails.
- The voice list and chosen voice come from the playback contract, so a future provider can offer its own voices without changing the screen.
- Changing the voice preference writes only that preference and changes no learning data.

### Step 6: Polish, accessibility, and quality checks

**What it delivers:** Voice is fast, private, accessible, and consistent across devices, dark mode, and assistive technology, with the checks actually run recorded before the feature is called complete.

#### Tests

- A keyboard-only learner can reach and operate every record, stop, play, replay, and voice-choice control in a sensible order.
- A screen reader announces idle, permission requested, recording, recorded, playing, stopped, and error states without relying on colour or animation.
- Focus stays sensible after the permission prompt and after recording stops; no control traps focus or disappears underneath it.
- The layout works on phone, tablet, and desktop in light and dark mode, with no sideways scrolling and touch targets that are easy to hit.
- The recording indicator remains clear with reduced motion enabled.
- Long text starts playback promptly, repeated record-and-discard cycles do not grow memory, and the page stays responsive while audio plays.
- Recorded audio never leaves the device: inspecting network activity shows no upload, and no session, notebook, review, export, or Progress value changes because of voice use.
- Navigating away, refreshing, or closing the tab mid-recording leaves no stored audio and no unfinished state behind.
- Two tabs using voice at the same time do not interfere with each other.
- Existing text-only practice, review, Progress, and export behaviour and their tests still pass.
- The feature's status, open questions, and any limits discovered during the build are recorded honestly.

## Open Questions

1. Is recording and replaying the learner's own voice important enough for the first version? This remains the product spec's open question ([spec.md](../spec.md#11-open-questions)).
2. Should recordings stay ephemeral for the current visit, or be kept across visits and devices? Keeping them makes audio a learner file, which needs storage, deletion, privacy, and export/backup decisions that this version deliberately avoids.
3. Which English accent or voice is the sensible default, and should the learner also be able to slow playback down?
4. Is any offline use expected, given that voice depends on the browser and operating system?
5. Should the app hint that voice is available, or stay quiet until the learner looks for it?
6. Should the highlight follow a long passage by scrolling it into view, or is it enough that the learner can scroll themselves?
7. Should tapping any word to start reading be offered everywhere, or only in longer passages where it is most useful?
8. If a recorded or hosted speech provider is added later, which provider, and what notice or consent is needed before saved text leaves the device?
