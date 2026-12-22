# Features: Spoken English Practice Companion

A plain-language specification of the app's intended behaviour, written so anyone on the team can follow it. Each feature gives a short description, what the learner can do, a **step-by-step user flow** showing how it feels to use, and a **UI overview** describing what the screen looks like.

The Notebook extension and Premium mode below were planned additions; both are now built, with their evidence in the linked specifications and, for Premium, [the quality report](quality-reports/quality-report-premium-mode.md). Their detailed requirements and agreed decisions are in [Notebooks](features/feature-Notebooks.md) and [Premium mode](features/feature-F17-Premium.md). The Admin overview dashboard (F18) is now built; its agreed behaviour and decisions are in [Admin overview dashboard](features/feature-F18-Admin%20overview%20dashboard.md). Priority labels do not report implementation status.

**Priority key:** 🟢 First version · ⚪ Idea for the future
**Tier key:** Free · Premium · Admin · — (not assigned yet)

**Premium note:** the free app stays manual and AI-free. **Premium mode** ([F17](features/feature-F17-Premium.md)) adds an opt-in AI path, Review, Progress and billing. AI exists only inside Premium, and every paid AI call goes through one metered gateway. Marking a feature **Premium** means free learners do not get that feature; the app is not yet in production, so the gate applies from launch with no migration or grandfathering. **Data export is not Premium**: it stays available to every learner for data-portability reasons. Free learners keep recent sessions on Home, but not the streak or activity chart.

---

## Summary

| #   | Feature                                  | Tier         | Priority          | Status |
| --- | ---------------------------------------- | ------------ | ----------------- | ------ |
| F1  | Practice sessions (copy and paste entry) | Free         | 🟢                | ✅     |
| F2  | Library of saved sessions                | Free         | 🟢                | ✅     |
| F3  | Collections                              | Free         | 🟢                | ✅     |
| F4  | Review and re-practice                   | Premium      | 🟢                | ✅     |
| F5  | Progress and motivation                  | Premium      | 🟢                | ✅     |
| F6  | Import from spreadsheets                 | Free         | 🟢                | 🔜     |
| F7  | Export and backup                        | Free / Admin | 🟢                | ✅     |
| F8  | Voice and pronunciation                  | —            | ⚪                | 🔜     |
| F9  | Reminders                                | —            | ⚪                |        |
| F10 | Sharing                                  | —            | ⚪                |        |
| F11 | Smart sorting of pasted chats            | Premium      | ⚪                |        |
| F12 | Learning goals and levels                | —            | ⚪                |        |
| F13 | Custom reviews                           | Premium      | ⚪                |        |
| F14 | Notebooks                                | Free         | Planned extension | ✅     |
| F15 | Accounts and multi-user                  | Free         | 🟢                | ✅     |
| F16 | Admin account management                 | Admin        | 🟢                | ✅     |
| F17 | Premium mode                             | Premium      | 🟢                | ✅     |
| F18 | Admin overview dashboard                 | Admin        | 🟢                | ✅     |

---

## F1. Practice Sessions (Copy and Paste Entry) 🟢

Lets the learner record a practice session by pasting the tutor's questions, the learner's answers, and the tutor's feedback into organized boxes.

**What the learner can do**

- Start a session by choosing or creating a **topic** (for example "Travel," "Job interview," "Daily routine"). Topics are shared with notebooks: renaming reaches every reference, and deletion is allowed only when no session or notebook uses the topic, including archived/unfinished sessions and empty notebooks.
- Add each **question** from the tutor and paste in their own **answer**.
- Write and paste in a simple **rich text editor** (bold, italic, bulleted and numbered lists) for the question, answer, natural version, and grammar notes, so formatting from the tutor's reply is kept.
- Paste the tutor's feedback into separate boxes: mistakes and corrections, new vocabulary, new phrases, grammar notes, and a more natural version.
- Leave out any box they do not need.
- Paste a whole list at once (for example, ten words, one per line) and have it turn into separate entries.
- See **mistakes in a table** (what I said, the correction, and an optional reason). Pasted lines split at an arrow or a spaced dash, and lines that cannot be split reliably stay whole and are marked **"Needs attention."**
- Rely on **automatic saving**, so nothing is lost if the page is closed by accident.
- **Edit** anything later to fix typos or tidy messy pasted text.

**User flow**

1. The learner finishes a practice chat with the AI tutor, outside the app.
2. They open the app and tap **"New session."**
3. They pick an existing topic or type a new one, for example "Ordering at a restaurant."
4. They tap **"Add question"** and paste the tutor's first question.
5. They paste their own answer in the answer box.
6. They paste the tutor's feedback into the matching boxes (mistakes, vocabulary, phrases, grammar, natural version). Empty boxes are simply skipped.
7. For lists like vocabulary, they paste everything at once and the app splits it into separate items, one per line.
8. They check the result, fix any messy text, and tap **"Add another question"** to repeat steps 4 to 7.
9. When finished, they tap **"Finish session."** A confirmation shows how many new words, phrases, and mistakes were saved.

**Optional shortcut: "Paste in order"**

1. Instead of the full layout, the learner chooses the guided mode.
2. The app shows one box at a time: question, then answer, then mistakes, then vocabulary, and so on.
3. After each paste, the learner taps **"Next."** The app moves on to the following box.
4. At the end, the learner reviews the whole question on one screen and saves it.

**UI overview**

_Screen: New Session_

- **Top bar:** topic name (tap to change), a small "Saved" indicator, and a **Finish session** button.
- **Question cards:** one card per question, stacked down the page. Each card has a large box for the question, a box for the learner's answer, and the feedback boxes underneath. The question, answer, natural version, and grammar notes boxes show a small formatting toolbar (bold, italic, lists).
- **Feedback boxes:** each has a clear label and a small colored tag (for example red for mistakes, blue for vocabulary) so they are easy to tell apart. Empty boxes are collapsed to keep the page tidy. Mistakes appear as a three-column table (What I said, Correction, Why) that becomes stacked cards on a phone, and rows needing attention show a clear marker.
- **Bottom of the page:** a prominent **Add question** button.
- **Guided mode:** a toggle at the top switches to "Paste in order," which shows one large box at a time with a progress dots row and **Back** and **Next** buttons.

```
┌─────────────────────────────────────┐
│ Topic: Ordering at a restaurant  ✓Saved │ [Finish]
├─────────────────────────────────────┤
│ Question 1                          │
│ [ Tutor's question ............... ] │
│ [ My answer ...................... ] │
│ ▸ Mistakes   ▸ Vocabulary   ▸ Phrases │
│ ▸ Grammar    ▸ Natural version      │
├─────────────────────────────────────┤
│        [ + Add question ]           │
└─────────────────────────────────────┘
```

---

## F2. Library of Saved Sessions 🟢

A single place to browse, search, and reopen every saved practice session. The Library stays **session-only**; notebooks have their own listing, and Collections brings both sources together. Archiving or deleting a session does not affect matching words in notebooks. A topic can disappear from the Library's session filter while remaining in use by a notebook and therefore protected from deletion.

**What the learner can do**

- See all sessions in one place, newest first.
- Filter by **topic**, **date**, or **type of content** (mistakes, vocabulary, and so on).
- **Search** for any word, phrase, or mistake saved in a session. Notebook content is searched in Notebooks or Collections.
- Open a session and read it again from start to finish in a clean layout.
- Archive finished sessions they no longer want to see, or delete any session. Unfinished sessions cannot be archived.

**User flow**

1. The learner taps **"Library"** in the main menu.
2. They see a list of all sessions, each showing its topic, date, and a short summary.
3. To narrow the list, they pick a topic, a date range, or a content type.
4. To find something specific, they type a word or phrase into the search box. Matching sessions and items appear as they type.
5. They tap a session to open it and read it from start to finish.
6. From there, they can edit the session, archive it (finished sessions only), or delete it. Deleting a finished session shows a clear warning first, including the exact effect on totals and streak, and the learner must tick "I understand this cannot be undone" before it goes ahead.

**UI overview**

_Screen: Library_

- **Top:** a search box and a row of filter chips (Topic, Date, Content type).
- **Main area:** a list of session cards, newest first. Each card shows the topic, the date, and small counts such as "6 questions · 12 words · 4 mistakes."
- **Opening a session:** a clean reading page with the questions and feedback laid out in the same order as when they were entered, plus **Edit**, **Archive**, and **Delete** in a small menu.
- **Empty state:** if nothing is saved yet, a friendly message and a **Start your first session** button.

```
┌─────────────────────────────────────┐
│ 🔍 Search words, phrases, mistakes  │
│ [Topic ▾] [Date ▾] [Type ▾]         │
├─────────────────────────────────────┤
│ Ordering at a restaurant            │
│ 12 Oct · 6 questions · 12 words     │
├─────────────────────────────────────┤
│ Job interview practice              │
│ 10 Oct · 8 questions · 15 words     │
└─────────────────────────────────────┘
```

---

## F3. Collections 🟢

Automatically gathers vocabulary, phrases, grammar notes, and common mistakes from **finished, non-archived sessions**, together with saved **notebook vocabulary, phrases, and grammar notes**, into one study index. Collections are not the notebooks themselves: entries are edited at their source.

**What the learner can do**

- Browse **Vocabulary**, **Phrases and expressions**, **Grammar notes**, and **My common mistakes**. Mistakes remain session-sourced.
- Filter by **Source: All / Sessions / Notebooks**, a particular notebook, or shared topics. All is the default; selecting a notebook selects notebook sources, and switching to Sessions clears that notebook choice.
- **Star** items, add formatted **personal notes**, and mark them **Learned** or **Still difficult**. These marks are shared across the app only for the same scoped item.
- Keep a notebook's word separate from the same word in a session or another notebook. Existing grouping across sessions is unchanged; grammar notes are never merged.
- Open the original session or notebook at the entry, and add selected scoped items to a custom review.

**User flow**

1. The learner opens **Collections** and chooses Vocabulary.
2. With All selected, “bank” from a session and “bank” from Nature reading appear as separate rows with clear source labels.
3. They choose Notebooks and then Nature reading to focus on that notebook's items.
4. They star its “bank”, add a personal note, and mark it Still difficult. The session's “bank” stays unchanged.
5. The panel offers **Open notebook** to edit its source; a session item's panel instead offers **See original session**.
6. Returning from the source restores the list context. In My common mistakes, session appearances still show which errors recur.

**UI overview**

_Screen: Collections_

- **Top:** four tabs and source, notebook, shared-topic, starred, status, and attention filters.
- **Main area:** source-labelled items with meaning/correction, star, and status. Counts, search, and selection distinguish scoped identities rather than combining matching spellings across sources.
- **Item detail:** its own content, notes, marks, and an appropriate source link. Notebook items never borrow meanings or examples from sessions.
- **Sorting and provenance:** existing session dates and seen counts keep their meaning. Notebook items show notebook provenance, not fabricated session counts. Mixed-source date/frequency presentation and duplicate notebook-row content resolution are resolved in the Notebook specification.
- **Empty states:** notebook-only learners see their saved content, not a demand to finish a session first.
- **My mistakes tab:** session-sourced groups retain their frequency counters; Notebooks filtering produces an honest empty result.

**Full details:** [Collections](feature-F3-Personal%20collections.md) and [Notebooks](features/feature-Notebooks.md).

```
┌─────────────────────────────────────┐
│ [Vocabulary] Phrases Grammar Mistakes │
│ ☆ Starred only   Sort: Newest ▾     │
├─────────────────────────────────────┤
│ ★ reluctant — unwilling  [Difficult]│
│ ☆ affordable — not too expensive    │
│ ☆ catch up — talk after a long time │
└─────────────────────────────────────┘
```

---

## F4. Review and Re-Practice 🟢

**Tier:** Premium. Review and its exercises are available only while a subscription or trial is active ([F17](features/feature-F17-Premium.md)). The free app keeps recording, notebooks, Library and Collections. The gate applies from launch, since the app is not yet in production.

Turns eligible saved material from finished, non-archived sessions and from notebooks into short exercises, and brings harder items back more often. Notebook vocabulary, phrases, and grammar notes use their own scoped content and daily-review schedules; mistakes and past questions remain session-sourced. A learner with notebooks but no sessions can still review.

**Quick review** is the unsaved chooser described here. **Custom reviews (F13)** are saved sets with isolated attempts. Daily and Quick ratings affect the scoped item's schedule, never another notebook's or a session's same-spelling item. The shared topic filter includes notebook topics, and source actions open the notebook or session as appropriate.

**What the learner can do**

- Practice with **flashcards**, **fix-the-mistake** exercises, **say-it-again** challenges, and **fill-in-the-blank** exercises.
- Rate each item **Easy, Okay, or Hard**, so hard items return sooner and easy ones less often.
- Get a **daily review** of around five minutes.
- Choose what to review: a topic, a collection, or only starred items.

**User flow: daily review**

1. The learner opens the app and sees today's suggestion on the home screen: "5 minutes: 8 items to review."
2. They tap **"Start review."**
3. The app shows the first item, for example a flashcard with a word on the front.
4. The learner tries to recall the meaning, then taps **"Show answer."**
5. They rate how it went: **Easy, Okay, or Hard.**
6. The app moves to the next item, which may be a different exercise type.
7. After the last item, a short summary shows how many were easy and how many need more practice. Hard items are scheduled to come back soon.

**User flow: fix-the-mistake**

1. The app shows a sentence the learner got wrong in a past session.
2. The learner types or says the corrected version.
3. They tap **"Check."** The app reveals the original correction and the tutor's explanation.
4. They rate how well they did and move on.

**User flow: say-it-again**

1. The app shows a question from a past session.
2. The learner answers out loud, in their own words.
3. They tap **"Show natural answer"** and compare it with what they said.
4. They rate the attempt and move on.

**User flow: choosing what to review**

1. From the review screen, the learner taps **"Quick review."**
2. They pick shared topics, collections, or "starred items only." Matching notebook items participate alongside session items without merging identities.
3. They choose how many items they want, then tap **"Start."** This does not create a saved custom review.

**UI overview**

_Screen: Review Home_

- **Top card:** today's suggested review ("5 minutes · 8 items") with a large **Start review** button.
- **Below:** a **Quick review** option, a link to saved **Custom reviews**, and recent results: daily and Quick sittings plus finished saved-review activity, newest first, with an **All results / Daily reviews / Custom reviews** filter.

_Screen: Exercise_

- **Distraction-free:** only one item on screen at a time, with a thin progress bar at the top and an **Exit** button.
- **Flashcard:** a big card in the center; tapping it or pressing **Show answer** flips it.
- **Fix-the-mistake:** the wrong sentence is shown, with an input box underneath and a **Check** button.
- **Say-it-again:** the question is shown with a **Show natural answer** button.
- **Rating buttons:** three large, clearly colored buttons after each answer: **Hard**, **Okay**, **Easy**.
- **Finish screen:** a friendly summary with counts and a **Done** button.

```
┌─────────────────────────────────────┐
│ ▓▓▓▓▓░░░░░  4 of 8            [Exit]│
├─────────────────────────────────────┤
│                                     │
│          reluctant                  │
│       (tap to show answer)          │
│                                     │
├─────────────────────────────────────┤
│   [ Hard ]   [ Okay ]   [ Easy ]    │
└─────────────────────────────────────┘
```

---

## F5. Progress and Motivation 🟢

**Tier:** Premium. The Progress page and its reporting are available only while a subscription or trial is active ([F17](features/feature-F17-Premium.md)). Free learners keep recent sessions and the quick-start button on Home, but not the streak or the activity summary.

Shows session-derived totals, streaks, and weekly summaries, plus a **daily activity chart on Home** for one month at a time. The Notebook extension also includes a separate **daily/Quick review-activity area**: items practised, review days, and reviews finished, kept apart from session content totals.

**What the learner can see**

- Number of finished sessions, and practice days from complete conversations. A notebook is not a finished session.
- A **streak** of consecutive practice days. A practice day is a day on which a question became a complete conversation: it has an answer and a natural version, recorded once and never moved by a later edit. A conversation counts even in a session that is not finished yet; finishing a session does not count a day by itself, and several conversations on one day count once. Archiving never changes the streak, and deleting a session can lower it when nothing else covers those days. Notebook entry editing and reviewing do not extend this streak.
- Existing word, phrase, and grammar-point totals from finished sessions, including archived ones. These are session-content totals, not the learner's manual Learned labels or proof of mastery; deleting a finished session lowers them. Typing notebook entries or adding comma-separated meanings does not increase these totals.
- **Mistakes reduced over time**, based on session-sourced mistakes; notebooks introduce no mistake entries.
- A **weekly summary**.
- A **review-activity area** that treats notebook and session items consistently for **daily and Quick reviews**, counting items practised, review days, and reviews finished. A review left part-way still counts its items and that day, deleting a source never lowers the numbers, and saved custom-review attempts remain excluded.
- A **daily activity chart on Home** for one month at a time: **conversations completed** and **reviews finished** for each local day, with previous/next month and a month picker, a plain-text summary, and an accessible table. It changes no Progress number.

**Review-activity decision (confirmed 16 November 2026):** items practised, review days, and reviews finished. Leaving a review part-way counts its items and that day; deleting a session or notebook never lowers the numbers; custom attempts never contribute. Do not invent a “words learned” formula, change session-derived totals/streaks, or copy custom-attempt ratings into Progress. See [Notebook Progress requirements](features/feature-Notebooks.md#open-questions).

**Daily activity on Home (confirmed 30 November 2026):** one calendar month at a time. **Conversations completed** uses the same completion moment as practice days and the streak, counting finished, unfinished, and archived sessions but never notebook entries. **Reviews finished** uses the same rule as the review-activity measure: ordinary sittings that reached the finish screen and still hold at least one rating, bucketed by the local day they finished; saved custom attempts never appear. Previous/next month and a direct month picker are offered, future months are not, and the card changes no Progress number. The card is **Premium**; free learners keep recent sessions on Home but not the streak or this chart.

**User flow**

1. The learner taps **"Progress"** in the main menu.
2. The top of the screen shows the current streak and total practice days.
3. Below, they see counts for sessions completed and the words, phrases, and grammar points collected in them.
4. A simple chart shows how often each common mistake appeared over recent weeks, so the learner can see which ones are fading.
5. At the end of each week, a summary appears, for example: "This week you finished 4 sessions and collected 18 new words."
6. A short encouraging message highlights one win, for example "Your longest streak so far."

**UI overview**

_Screen: Progress_

- **Top row:** large friendly numbers for the current **streak** and total practice days.
- **Stat tiles:** existing cards for sessions and session-derived word, phrase, and grammar-point totals. Show daily/Quick review-activity measures in a visibly separate area.
- **Mistakes chart:** one simple chart showing how often common mistakes appear week by week, going down over time.
- **Weekly summary card:** a short sentence with the week's highlights and a small celebration icon when there is a win.
- **Tone:** encouraging and uncluttered. No scores that make the learner feel judged.

```
┌─────────────────────────────────────┐
│ 🔥 4-day streak      📅 23 days     │
├─────────────────────────────────────┤
│ [24 sessions] [180 words] [65 phrases] │
├─────────────────────────────────────┤
│ Mistakes over time  ╲___            │
├─────────────────────────────────────┤
│ This week: 18 new words, 6 fixed 🎉 │
└─────────────────────────────────────┘
```

_Screen: Home (Daily activity card)_

- **Card:** a grouped chart for one calendar month, one column per local day, with two clearly named series: **conversations completed** and **reviews finished**.
- **Month controls:** previous and next month, plus a direct month-and-year picker. Future months are not offered.
- **Below the chart:** the month's plain-text totals and an accessible table with the same values, so the chart is never the only way to read them.

---

## F6. Import from Spreadsheets 🟢

Brings the learner's existing spreadsheet session records into the app so past work is not lost. This import path still creates sessions; spreadsheet-to-notebook import is outside the Notebook extension.

**What the learner can do**

- Bring in existing spreadsheet data.
- See imported items appear in the library and collections just like any other session.
- Preview the result before anything is saved.

**User flow**

1. The learner goes to **"Settings"** and taps **"Import."**
2. They choose their spreadsheet file.
3. The app shows a preview with the first rows laid out as sessions, words, phrases, and mistakes.
4. If the columns do not match, the learner tells the app which column holds what (for example, "this column is vocabulary").
5. The app highlights any rows with problems, such as empty cells, and lets the learner fix or skip them.
6. The learner taps **"Import."**
7. A confirmation shows how many sessions and items were added. They can open the library to see them.

**UI overview**

_Screen: Import (inside Settings)_

- **Step indicator** at the top: Choose file, Match columns, Preview, Done.
- **Choose file:** a large drop area with a **Choose file** button and a short note about what kind of file works.
- **Match columns:** a simple two-column layout. On the left, the spreadsheet's column names. On the right, a dropdown to say what each one is (topic, question, answer, mistakes, vocabulary, and so on).
- **Preview:** a small table with the first few rows. Problem rows are highlighted with a short explanation and options to **Fix** or **Skip**.
- **Done screen:** a confirmation with counts and a button to **Open library**.

```
┌─────────────────────────────────────┐
│ ① File  ② Match  ③ Preview  ④ Done  │
├─────────────────────────────────────┤
│ "Column A"  →  [ Topic        ▾ ]   │
│ "Column B"  →  [ Question     ▾ ]   │
│ "Column C"  →  [ Vocabulary   ▾ ]   │
├─────────────────────────────────────┤
│                  [ Next ]           │
└─────────────────────────────────────┘
```

---

## F7. Export and Backup 🟢

**Tier:** Free for the learner's own export — it is never gated, for data-portability reasons. The admin whole-database backup remains admin-only and is not a paid tier ([F17](features/feature-F17-Premium.md)).

Lets each signed-in learner download their own data as a personal backup in a common format that opens in a spreadsheet. An export described as **all data** must include notebooks as well as sessions, scoped study state, review history, and custom-review attempt snapshots; a narrower export must say what it includes. An admin can also back up the whole database from Settings: copies are stored on the server (the five most recent), downloadable again from a list, and can be made automatically each day. One last-export date per learner covers the spreadsheet, and one system last-backup date covers whole-database copies. Restoring from a backup is not part of this feature. The whole-database backup is admin-only, on its own Settings screen, because it contains every account; learners never see it.

**Full specification:** [Export and backup](feature-F7-Export%20and%20backup.md).

---

## Future Ideas

These are not part of the first version. They are listed so the design leaves room for them.

### F8. Voice and Pronunciation ⚪

- Record answers and listen back to their own speaking.
- Hear words and sentences read aloud with correct pronunciation.

Read-aloud already ships for saved learning text — session reading, review attempts and Collections — with a pause control and a reduced-motion-aware highlight. Browser text-to-speech and in-browser speech-to-text ship inside **Premium AI Mode** ([F17](features/feature-F17-Premium.md)) to speak questions and take spoken answers. Recording, side-by-side comparison and per-voice pronunciation coaching remain future work.

**Possible flow:** The learner taps the microphone on an answer, speaks, plays the recording back, and compares it with a spoken version of the natural answer.

**Possible UI:** a round microphone button beside each answer, and a small play bar for the recording next to the natural answer.

### F9. Reminders ⚪

- Gentle nudges to practice or review at a chosen time.

**Possible flow:** The learner picks a time and days in Settings. At that time, a reminder invites them to start their daily review.

**Possible UI:** a simple settings card with a time picker, day buttons (Mon to Sun), and an on/off switch.

### F10. Sharing ⚪

- Share a session or collection with a teacher or friend.

**Possible flow:** The learner opens a session, taps **"Share,"** and sends a link. The other person can read it, and the learner can stop sharing at any time.

**Possible UI:** a **Share** button on the session page that opens a small panel with a link, a copy button, and a **Stop sharing** switch.

### F11. Smart Sorting of Pasted Chats ⚪

- Paste a whole tutor chat once and have the app split it into answers, mistakes, vocabulary, and natural versions automatically.
- AI now exists, but only inside **Premium** ([F17](features/feature-F17-Premium.md)), where it is metered through the AI gateway. A one-paste smart sort could live there; the free core stays manual. Not built yet.

**Possible flow:** The learner pastes the full chat into one box and taps **"Sort it for me."** The app fills in all the boxes, and the learner checks and saves.

**Possible UI:** one large paste box with a **Sort it for me** button, followed by the usual session screen pre-filled for checking.

### F12. Learning Goals and Levels ⚪

- Set a goal such as preparing for an exam or a job interview.
- Support multiple learners or additional languages.

**Possible flow:** The learner picks a goal on first use, and the home screen suggests topics and reviews that match it.

**Possible UI:** a goal picker on first use (cards with icons), and a home screen banner showing progress toward the chosen goal.

---

## Tech Stack

The app is built with a modern, single-codebase web stack:

| Technology                       | Role in the app                                                                                                                                                                                              |
| -------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Laravel**                      | The backend. Handles saving sessions, collections, and progress, as well as importing and exporting data.                                                                                                    |
| **Inertia**                      | The bridge between backend and frontend. Lets the app feel like a fast, smooth single-page app without a separate API.                                                                                       |
| **Vue**                          | The frontend. Builds the interactive screens, such as the session editor, review exercises, and progress views.                                                                                              |
| **Tailwind CSS**                 | Styling. Gives the app a clean, consistent, responsive look on phone, tablet, and computer.                                                                                                                  |
| **shadcn-vue**                   | Free, ready-made interface pieces such as buttons, cards, tabs, dialogs, and forms. Built on Tailwind, so they can be restyled freely to fit the app.                                                        |
| **Tiptap**                       | A free, open-source rich text editor for Vue. Gives the app simple formatting (bold, italic, lists) in longer text boxes, such as questions, answers, and notes.                                             |
| **Laravel Cashier (Stripe)**     | Premium-only billing. Handles plans, checkout, the 7-day generic trial, subscriptions and invoices; card data stays in Stripe.                                                                               |
| **Laravel AI SDK**               | Premium-only AI gateway. Calls Gemini or OpenAI through one metered `AiGateway`; the free core never calls it.                                                                                               |
| **TalkingHead + browser speech** | Premium-only AI Mode. A swappable, licensed 3D avatar (Three.js) in a human or anime style speaks with `speechSynthesis`; in-browser Whisper (`transformers.js`) turns speech into text. All in the browser. |

---

## F13. Custom reviews ⚪

**Tier:** Premium. Saved reviews belong with the Premium Review area ([F17](features/feature-F17-Premium.md)); if built, they require an active subscription or trial like daily and Quick review.

**Description:** Saved, named practice sets built from the learner's chosen scoped items, with Empty/Draft/Finished status, repeatable attempts, and snapshot history. Membership is fixed unless explicitly edited, an identity follows a source edit under the shared rules, or a source item is permanently deleted. A saved review is not a live subscription to its source notebook. Custom attempts remain separate from daily/Quick practice: they never change item marks, daily ratings or schedules, statuses, streaks, or Progress.

**What the learner can do**

- Start an ordinary review and get it saved straight away as **Empty**, named "Custom Review N", surviving refresh. Adding its first item moves it to Draft; the learner chooses Finished when ready.
- Add session- or notebook-sourced items from Collections with **Add to review**, choosing which unfinished review takes them, or use **+ Add items** on a review's page for eligible items of allowed kinds.
- Choose **Create review and practise** on a notebook to create a **new** saved review and explicitly mark it Finished as part of that action. It requires 1–50 distinct selected members and at least one eligible item, after saving pending source edits. More than 50 candidates opens selection before any review is created; nothing is silently truncated. Candidates arrive 50 at a time, and the page size is a loading detail rather than a review limit.
- Name and describe a review at any time. An attempt uses every **eligible** member; ineligible members remain listed with reasons and still count toward the maximum.
- Keep the **recommended 20-item** warning and tag. Continue allows a valid set above 20, but cannot override the **50-item maximum**. Ordinary adds that cross 50 remain refused as a whole, with the room left named.
- Choose allowed kinds, with all kinds allowed by default. A notebook's populated boxes do not automatically narrow this setting; kinds already represented cannot be turned off until those items are removed.
- Add or remove members explicitly. New notebook entries never join automatically. Current source edits affect future attempts; started attempts, including those in progress, retain their snapshots.
- Attempt a Finished review with eligible content and browse its paged history. A notebook source link opens that notebook, never a same-spelling session item.
- Keep existing attempt snapshots with Deleted indications if a source notebook/item is deleted. Its references are removed, the deleted notebook's marks, review schedules and suggestion declines go with it, and losing the last member makes the review Empty, not deleted.
- Search/filter reviews and delete a review with confirmation. Deleting the review removes its attempts but not source notebooks, sessions, or their items.

**Full details:** [Custom reviews](feature-Custom%20reviews.md) and [Notebooks](features/feature-Notebooks.md).

---

## F14. Notebooks

**Status:** Planned extension. [The Notebook specification](features/feature-Notebooks.md) records the agreed behaviour, implementation stages, and acceptance criteria; this section does not claim it is implemented.

Notebooks are named containers for language found outside conversations. They reuse familiar entry editors without requiring a session, question, answer, or finish step. Collections remains the combined index; the Library remains session-only.

**What the learner can do**

- Create a notebook with a required **name**, one shared **topic** defaulting to **General**, and an optional **rich-text description**.
- After creation, enter **Vocabulary**, **Phrases**, and **Grammar notes** on **one autosaving board**. There are no mistakes or natural-version boxes.
- Edit name, topic, description, entries, and examples later. Save failures and two-tab conflicts use the same visible recovery patterns as session editing.
- Put comma-separated meanings in one word's meaning field, keeping it one scoped study item. Matching words in other notebooks or sessions stay independent; grammar notes remain separate even when their text matches.
- Search notebooks by name, topic, description, and entry content, including meanings and examples; open a matching entry directly.
- Use their notebook items in Collections, daily/Quick Review, and saved custom reviews, with marks shared only for each scoped item.
- Create a ready saved review and practise immediately when constraints are met; choose a subset above 50 distinct candidates. Later notebook additions do not join that review automatically.
- Hard-delete a notebook after an impact preview and explicit acknowledgement. The shared topic and other sources survive; custom-review references are pruned within scope, the deleted items' marks, review schedules and suggestion declines are removed with it, and existing attempt snapshots remain readable.

**User flow**

1. After reading a book, the learner opens **Notebooks** and chooses **New notebook**.
2. They name it Nature reading, choose a shared topic or keep General, and optionally format a description.
3. Creation saves the notebook and opens its three-box board. They add “bank” with “river edge, raised ground beside water” as its single meaning field, and the work saves automatically.
4. In Collections, selecting Notebooks and Nature reading shows that scoped word. Its star and status do not affect the session's financial “bank”.
5. **Create review and practise** offers a valid immediate start or the required selection/size guidance. The resulting review's membership stays fixed while future source edits remain live.

**UI overview**

- **Notebooks listing:** searchable names, topics, item counts that count every saved row (duplicates included), last-updated information, and plain-text description previews, with New notebook and a topic filter.
- **Notebook page:** editable metadata and the full rich-text description above one familiar entry board, save feedback, Create review and practise, and a deliberate Delete action.
- **Source context:** Collections and practice show the notebook name and Open notebook at the entry, not invented session dates or questions.
- **Accessibility:** mobile-first layout, dark mode, visible keyboard focus, accessible editors, and clear save, selection, and deletion announcements.

**Export and candidates:** notebooks are part of [F7's all-data backup](feature-F7-Export%20and%20backup.md), and review candidates are grouped and paged in the database 50 at a time so a large notebook stays responsive; the page size never limits selection and is independent of the review rules. These decisions are recorded in [Notebook Open Questions](features/feature-Notebooks.md#open-questions). Neither the 20-item recommendation nor the 50-item review maximum limits notebook storage.

---

## F15. Accounts and multi-user 🟢

**Status:** shipped. [The multi-user specification](features/feature-Multi-user%20authentication%20and%20accounts.md) records the agreed behaviour; the launch quality gate passed on 9 December 2026 and the evidence is in [the quality report](quality-reports/quality-report-multi-user-authentication.md). The admin account-management screens ([F16](features/feature-Admin%20account%20management.md)) remain planned.

Every learner now signs in and sees only their own data. Accounts support email/password and Google sign-in, email verification, password recovery, optional TOTP two-factor authentication, active-session management, connected accounts, and deletion with a 7-day recovery window. Existing features keep their study rules; they gain an owner, so sessions, notebooks, collections, reviews, progress and exports are private to the signed-in learner. The whole-database backup is an admin-only capability because it contains every account.

**What the learner can do**

- Register, verify their email, sign in with a password or Google, choose **Remember me**, and sign out.
- Recover a forgotten password, change their password, and change their name or email with re-verification.
- See active sessions, revoke another device, connect or disconnect Google, and turn optional two-factor authentication on or off with recovery codes.
- Export their own data and request account deletion after re-authentication and confirmation. The account locks at once, can be restored by signing in within 7 days, and is purged afterwards. Security notices cover sensitive changes and sign-ins from new devices.
- Use every existing screen exactly as before, with only their own sessions, notebooks, collections, reviews and progress visible.

**Admin:** an out-of-band admin account can create, download and schedule whole-database backups, and can manage accounts from their own area. Admins cannot browse another learner's study data, and the last admin cannot be deleted or demoted. The account tools are [F16](features/feature-Admin%20account%20management.md).

**Launch gate:** the work closes with a whole-app pass over seeded data — speed measured against stated budgets, WCAG 2.2 AA, consistent wording and states, dependency and secret hygiene, and every security control signed off with evidence in `design/quality-reports/`.

**Full specification:** [Multi-user authentication and accounts](features/feature-Multi-user%20authentication%20and%20accounts.md).

---

## F16. Admin account management 🟢

**Status:** shipped. [The admin account specification](features/feature-Admin%20account%20management.md) records the agreed behaviour, stages, and acceptance criteria. The admin gate, account list/actions, notifications/audit, and Step 4 hardening (write throttling, CSRF/web guard coverage, noindex, no study-content leakage, and isolation regressions) are implemented and covered by automated tests.

A small area only an admin can open, for the ordinary jobs that used to need database access: find an account, change its role, lock it and unlock it, and help a learner who cannot sign in. The admin sees who an account is and what state it is in — never what it contains. Every change is emailed to the account it touched and recorded.

**What the admin can do**

- Search accounts by name or email and filter by role or status, seeing verified state, created date, last sign-in, and whether a deletion is pending — with no counts or traces of what anyone studied.
- Promote a learner to admin or demote one, with a typed confirmation. Never their own account, and never the last active admin.
- Suspend an account so it cannot sign in by password, Google, or a saved device, then reinstate it later. Suspension revokes its sessions at once, changes none of its data, and never starts or speeds up deletion.
- Send a password-reset link, mark an unverified email as verified, and reset an account's sign-in state — ending every session and device, rotating the remember token, and removing two-factor authentication with its recovery codes — for a learner who has lost their authenticator.
- Always act outward. Nothing here opens another learner's sessions, notebooks, reviews or progress, exports their data, or signs in as them.

**User flow**

1. A learner emails that they replaced their phone and lost their recovery codes. They can pass their password but stop at a challenge they cannot complete.
2. The admin opens **Admin · Accounts**, searches the address, and sees the account is active with two-factor on and sessions in use.
3. They choose **Reset sign-in methods**, confirm by typing the address, and the sessions end, the secret and codes are destroyed, and the learner receives a notice saying their second factor was removed and can be turned on again from Settings → Security.
4. The learner signs in with their password, gets back to their work, and enrols a new device. Nothing about their study history changed at any point.

**UI overview**

- **Accounts list:** search field, role and status filters, 25 per page, and rows showing name, email, role, verified state, status, created date and last sign-in. Cards at phone width, a table above it.
- **Account actions:** a dialog per account naming what each action does and what it cannot do, with typed confirmation for the irreversible ones and a password check when the admin has one.
- **Access:** admin links sit in an **Admin** group in the sidebar and mobile More sheet, with Overview ([F18](features/feature-F18-Admin%20overview%20dashboard.md)) first and then Accounts; a learner who opens an admin address directly gets 403, and a guest is sent to sign in and returned.
- **Accessibility:** mobile-first, dark mode, keyboard-reachable dialogs with visible focus, and announced confirmations and errors.

**Full specification:** [Admin account management](features/feature-Admin%20account%20management.md).

---

## F17. Premium mode 🟢

**Status:** shipped through Phase 10, with the automated evidence in [the Premium quality report](quality-reports/quality-report-premium-mode.md). Live Stripe credentials, the phone-width notification pass and the physical-device billing/AI-Mode sign-offs remain open and are named there. [The Premium mode specification](features/feature-F17-Premium.md) records the agreed behaviour.

Premium mode is an optional paid tier. The free app stays manual and AI-free: recording sessions by copy/paste, notebooks, Library and Collections remain free.

**What it includes**

- **Plans and trial:** admin-managed subscription plans — Starter ($5 / 500 credits), Plus ($12 / 1,500 credits), Pro ($25 / 4,000 credits) are seeded deactivated by migration, with ordered feature lists, activate/deactivate switches, and delete/deactivate blocked while active subscriptions exist; Premium is offered only while at least one plan is active. Card-free 7-day trial (250 credits, once per account), top-ups ($1 / 75 credits when the limit is hit), and a clear agreement before trial or checkout.
- **Premium-gated features:** Review and exercises (F4) and Progress (F5), including the Home streak and activity chart. Access requires an active subscription or trial (`subscribed('default') || onGenericTrial()`). Non-premium features — including the learner's Data Export, which stays free for portability — remain available when access ends.
- **AI Mode (premium only):** suggest a topic, then run an AI role-play modal that generates questions, locks each question as it lands, speaks them with an avatar and word highlighting, accepts typed or spoken answers synced with the card, and auto-fills structured feedback (including overall feedback) from Finish Conversation or Generate Feedback. AI-written question and feedback fields lock until an explicit unlock warning, and replacing existing feedback warns that it uses extra credit. Audio stays in the browser; only text is saved.
- **Credits and limits:** a credit ledger (no rollover; top-ups expire at period end), an `AiGateway` that checks balance, calls the AI, records true usage and deducts credits. At 0 credits, only AI locks and a top-up is offered.
- **Billing and credit history:** learners see invoices, top-ups, plan changes, grants, usage and balance in credits (never the platform-charge split).
- **Billing notifications:** every billing event — trial start and the day-5 trial warning, first payment, renewals and renewal reminders, failed payments, top-ups, upgrades, scheduled downgrades, cancellation, resume, subscription ended, an admin changing a plan they subscribe to, and an exhausted price sync — is emailed **and** kept in an in-app inbox at `/notifications`, classified as success, warning or error and filterable by that severity. A bell previews the newest notices; a failed payment, a plan change or a failed price sync also pins a dismissible alert above every screen until acknowledged.
- **Admin finance and audit:** income/outcome/profit, margin, credit health, risk list, audit log, AI settings/pricing, reconciliation, plan management (create, edit, activate/deactivate, delete), a read-only **subscribers directory** (who is subscribed, their plan, tenure and net income — billing data only, never study content) and CSV export. Admin-only, policy-protected.

**Full details:** [Premium mode](features/feature-F17-Premium.md).

---

## F18. Admin overview dashboard 🟢

**Status:** shipped. [The Admin overview dashboard specification](features/feature-F18-Admin%20overview%20dashboard.md) records the agreed behaviour and decisions. The dashboard, route move, metadata boundary and Admin navigation group are implemented and covered by backend and frontend tests; a live browser sign-off remains a visual check.

The landing page at `/admin` where an operator sees how the installation is doing and what needs attention: a finance pulse, an attention queue, recent change activity, the newest accounts and shortcuts to every admin screen. The Accounts list moves to `/admin/accounts`. It summarises existing admin screens and reads identity, billing and audit metadata only — never a learner's study content.

**What the admin can do**

- See MRR, active subscribers, trials running, income and net profit for the last 30 days from the nightly statement.
- Work through a needs-attention queue — past-due subscribers, cancelled-in-grace subscribers, net-negative subscribers (30 days), negative-margin accounts (30 days) and the live outstanding credit balance — with each alert opening the matching filtered screen and showing the same count.
- Review recent change events (read-only report views excluded) alongside the newest accounts.
- Jump straight to Finance, Subscribers, Accounts, Plan management, AI settings, Audit log or the Backup screen.

**User flow**

1. An admin signs in and lands on **Admin · Overview** at `/admin`.
2. At a glance they read the five finance tiles and the 30-day window label.
3. The attention queue shows two subscribers past due, one in grace, three net-negative in the last 30 days, no negative-margin accounts, and the live outstanding credit balance.
4. They open the past-due alert and the Subscribers directory lists the same two people, filtered to past due.
5. Back on the overview they scan the latest change events and newest accounts, then use a shortcut to continue to Finance or Accounts.

**UI overview**

- **Finance pulse:** five stat tiles — MRR, active subscribers, trials running, income (30 days) and net profit (30 days) — with net profit styled as negative below zero, the window dates, and a link to Finance.
- **Needs attention:** one row per alert with its count, a short explanation and a link; the outstanding-credit balance is always visible; an all-clear state when the four alerts are zero.
- **Recent activity:** up to eight change events (description, actor or "System", timestamp) and up to five newest accounts (name, email, joined date, and status when not active), each with an empty state.
- **Shortcuts:** seven cards to the other admin screens, each with a one-line description.
- **Navigation:** an **Admin** heading in the sidebar and mobile More sheet, with Overview first and only the most specific matching link active.
- **Access and privacy:** admin-only like the other admin screens — a learner gets 403, a guest is sent to sign in and returned. Metadata only; no study-content counts or rows.

```
+-------------------------------------------------------------------+
| Overview                            Last 30 days · <date range>   |
|                                                                   |
| [ MRR ] [ Active ] [ Trials ] [ Income 30d ] [ Net profit 30d ]   |
|                                                                   |
| Needs attention                      Recent activity              |
| > 2 past due                 ->      - <event> · <actor>         |
| > 1 in grace                 ->      - <event> · <actor>         |
| > 3 net-negative (30d)       ->      Newest accounts              |
| > 0 negative margin (30d)            - <name> · <joined>          |
| i <balance> outstanding credits                                   |
|                                                                   |
| Shortcuts: Finance · Subscribers · Accounts · Plans · AI ·        |
|            Audit log · Backup                                     |
+-------------------------------------------------------------------+
```

**Full specification:** [Admin overview dashboard](features/feature-F18-Admin%20overview%20dashboard.md).

---

## Not Included in the First Version

- Any built-in AI in the **free** core. The free app stays manual; practice conversations happen elsewhere. AI exists only inside **Premium** ([F17](features/feature-F17-Premium.md)), metered through the AI gateway.
- Admin tools that reach a learner's work: browsing another learner's study data, generating their export, or impersonating them. Admins get the whole-database backup, the account tools in [F16](features/feature-Admin%20account%20management.md), the Premium finance/audit area — including the subscribers directory, which is billing-only — and the metadata-only overview dashboard in [F18](features/feature-F18-Admin%20overview%20dashboard.md); never a learner's sessions, notebooks or reviews.
- Sharing one learner's material with another person.
- Tax/VAT handling, multiple currencies, annual plans, coupons, and refunds from the UI (Stripe handles refunds).
- Notification preferences: billing notices are always emailed and always recorded in the inbox ([F17](features/feature-F17-Premium.md)), with no per-event opt-out, do-not-email setting, or push/SMS delivery.
