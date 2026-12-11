# Progress and motivation

## Summary

Progress and motivation gives the learner an honest, encouraging view of what their practice is adding up to. It shows the **streak**, total **practice days**, finished **sessions**, and the **words, phrases, and grammar points** collected in finished sessions. A practice day is a day on which the learner completed at least one conversation — a question with an answer and a natural version — even inside a session they have not finished yet. It also shows how the learner's **common mistakes** are changing over recent weeks, a **weekly summary**, and one small highlight to celebrate. When Premium is active, the Home screen shows the same streak and practice-day numbers, so the two screens cannot disagree; free learners do not see the Home streak.

The session-derived measures in this feature are part of the first version. Notebook entries are not sessions and do not create session totals, practice days, or streaks. Practice in a daily, Review a bit more, or Quick review appears as **separate review-activity reporting**: items practised, review days, and reviews finished, kept apart from every session-derived number. A **daily activity** chart on Home shows one calendar month at a time: how many conversations were completed and how many reviews were finished on each local day. It changes no Progress measure.

This document specifies F5 and does not claim that the feature is implemented or tested. It is written to be planned and reviewed in detail before implementation.

**Premium:** as of [Premium mode](feature-F17-Premium.md), the Progress page, its reporting, the Home streak and the Home activity chart are a **Premium** feature. Access requires an active subscription or trial. Free learners keep recent sessions and the quick-start button on Home, but not the streak or the activity summary. The measures in this document are unchanged once access is granted.

## Goals

- Show the learner that their practice is adding up, without turning progress into a score or a judgement.
- Keep the meaning of every number clear: a finished session, a practice day, a collected word, or a reviewed item are different things.
- Show the same streak and practice-day numbers wherever they appear, so Progress and Home never contradict each other.
- Make the learner's streak feel motivating but honest, including when it is short or has been broken.
- Help the learner notice which recurring mistakes are fading and which still need attention.
- Give a short weekly summary and one genuine highlight that encourage the learner to come back.
- Keep session-derived progress stable and predictable when sessions are archived, restored, edited, or deleted.
- Give daily, Review a bit more, and Quick review activity from both sessions and notebooks its own clearly labelled place, separate from every session-derived number.
- Let the learner see a month of practice day by day, so the streak has a shape, without turning activity into a score.
- Work comfortably on a phone, tablet, and computer, in light and dark mode, with the keyboard and a screen reader.

## Requirements

### Session-derived progress

1. **Progress** is reachable from the main navigation and opens a single Progress page. The page is read-only: opening or refreshing it must never create, change, or repair content.
2. The top of the page shows the learner's **current streak** and **total practice days** as large, friendly numbers, with a short plain-language explanation of what each one means.
3. A **practice day** is a day on which at least one question became a **complete conversation**: it has an answer and a non-empty natural version. The day is the learner's own local day of the moment the conversation was first completed, recorded once when the answer and natural version are both saved and never moved by a later edit. A complete conversation counts even inside a session that is not finished yet; finishing a session does not count a day by itself.
4. The **current streak** is the run of consecutive practice days ending today, or ending yesterday when the learner has not practised today yet. If neither today nor yesterday is a practice day, the current streak is `0`.
5. Several complete conversations on the same day, in one session or across several, count as **one practice day**.
6. The page shows a **finished-session count**. It counts sessions that have been finished, including finished sessions that are archived. Unfinished sessions never count.
7. The page shows the existing session-content totals: **words**, **phrases**, and **grammar points** from finished sessions, including archived ones.
8. These totals are **content collected in sessions**, not the learner's manual **Learned** labels and not proof of mastery. Marking an item Learned or Still difficult in Collections does not change them.
9. Typing notebook entries, adding comma-separated meanings, creating notebooks, or reviewing notebook items does not increase or decrease the session-content totals, the session count, the practice days, or the streak.
10. **Archiving** a finished session changes none of these session-derived measures. **Restoring** it changes none either.
11. Deleting a **finished** session lowers the totals by the content that session contained at the moment it was deleted, removes its contribution to the finished-session count, and removes the practice days of its complete conversations when no other complete conversation happened on those days. This can lower the streak.
12. Deleting an **unfinished** session changes neither the totals nor the finished-session count, but removes the practice days of its complete conversations when no other complete conversation happened on those days. This can lower the streak.
13. A **notebook is not a finished session**. Creating, editing, or deleting a notebook must never invent a session, a practice day, or a session-content total.
14. When no finished session and no complete conversation exists, the page explains what will appear here in a friendly way and points the learner to recording or finishing a session. A learner who has notebooks but no finished sessions or complete conversations is not told that their saved notebook content does not exist; the page simply keeps the session-derived measures at zero and explains the difference.
15. The finished-session count and the content totals are shown as separate, clearly labelled measures, so the learner can tell a session apart from a word, phrase, or grammar point.

### Mistakes over time

16. Progress includes a simple **Mistakes over time** chart. It shows a small set of the learner's most common session mistakes and how often each one appeared in each recent week.
17. A mistake is grouped using the existing session mistake identity: the pair of **what the learner said** and **the correction**, ignoring capitalization, accents, extra spaces, and formatting. The same mistake with different reasons is one group; the same correction for different things the learner said is a separate group.
18. A repeated mistake row in the same box of the same question counts as **one appearance**, matching the existing Collections rule. The chart must use the same identity and appearance rules as Collections, not a separate approximation.
19. The chart uses each session's stored `session_date` to place appearances in weeks, because that is when the practice conversation happened. It includes mistakes from finished sessions, including archived ones, and excludes unfinished sessions.
20. The chart shows up to a small number of common mistakes (initially five) across the recent weeks (initially six). They are the mistake groups with the most appearances across the displayed weeks, with ties following the existing Collections order. These starting numbers may be tuned after use without changing the meaning of the chart.
21. When a session is edited, archived, restored, or deleted, the chart reflects its current mistake content on the next load. Deleting a finished session removes its mistake appearances; deleting an unfinished session changes nothing.
22. Notebooks contribute **no mistake entries** to the chart. A notebook-only learner sees an honest empty state rather than invented mistakes.
23. The chart is accompanied by a plain-text summary and an accessible table or list of the same values, so the trend is understandable without seeing the bars and without relying on colour alone.
24. When there are no mistakes, only one week of data, or too few appearances to show a trend, the page says so calmly and explains that the chart will grow as sessions are recorded. It must not fake a downward trend.

### Weekly summary and encouragement

25. Progress includes a **weekly summary card**. It shows the current week when at least one finished session has its stored `session_date` in that week; otherwise it shows the most recent week with a finished session, clearly labelled with the week it covers, so a learner returning after a gap still sees a meaningful summary.
26. The weekly summary reports the learner's real activity for that week, such as:
    - finished sessions whose stored `session_date` falls in that week, including archived ones;
    - words, phrases, and grammar points collected in sessions dated that week;
    - how many mistake appearances that week held compared with the previous week, when enough data exists, using the same mistake identity and session-date rules as the chart.
27. The weekly summary uses the stored `session_date` for its activity, content, and mistakes, and the learner's local calendar week. Practice days and the streak remain separate measures based on the date each conversation was completed.
28. The summary must not call collected words “learned” or “mastered”, and must not claim mistakes were “fixed” unless the data actually supports that statement. It may celebrate what the learner did: sessions finished, words collected, phrases saved, or a recurring mistake appearing less often.
29. The weekly summary offers one short **highlight** drawn from real data, for example the longest streak so far, the most sessions dated in a week, or a recurring mistake that appeared less often than the week before. It never invents a win.
30. When there is not enough data for a comparison, the card shows the activity that does exist and uses encouraging wording without a false comparison.
31. The summary is written in a calm, encouraging tone. It contains no score, grade, ranking, or wording that implies the learner has failed.

### Review-activity reporting

32. Progress shows **daily, Review a bit more, and Quick review activity** as its own clearly labelled area, visibly separate from session-content totals and from the session-based streak.
33. That reporting must treat **session-sourced and notebook-sourced** daily/Quick practice consistently. A notebook word and a session word with the same spelling remain separate scoped items, and neither one's practice is silently counted as the other.
34. Only the learner's **started review sittings** belong in review-activity reporting: the daily suggestion, **Review a bit more**, and **Quick review**, which all use the ordinary review record. Saved **custom-review attempts** keep their own rating records and never contribute, even when they use the same items.
35. Review activity must not change the learner's session count, session-content totals, practice days, or session-based streak.
36. The area uses three all-time measures, with no week filter or start date:
    - **Items practised** — one for every rating the review history holds. Rating the same item again **in the same sitting** replaces its rating rather than adding a second; practising it again in another sitting adds another; undoing a rating removes it.
    - **Review days** — the learner's local days on which at least one rating was first given, taken from the rating's own timestamp. A rating changed later in an open sitting keeps its first day.
    - **Reviews finished** — sittings that ended with every item rated or an early finish and that still hold at least one rating.

    A review left part-way still adds its items and its day; only the finished-review count stays put, so leaving early is never a penalty. Undoing every rating removes that sitting's items and day, and it no longer counts as a finished review. Repeated practice counts each rating, and the area never shows a “words learned” figure.

37. **Deleting a source never lowers these measures.** A deleted session or notebook leaves its past ratings as practice that happened, so the three numbers stay; editing an item follows the existing typo-following rule for ratings, which moves the same rating record with its item, so neither the counts nor the day change; and archiving or restoring a session changes nothing. This is deliberately different from session-derived totals, which describe what the learner has now and do fall when a finished session is deleted. The measures count the rating history that already exists from when Review was introduced, need no backfill, and are worded “practised”, never “learned”.

### Daily activity on Home

38. Home includes a **Daily activity** card covering **one calendar month** at a time, starting with the learner's current month. It is read-only: opening Home or changing the month performs no writes.
39. The card shows two measures for every local day of the selected month: **conversations completed** and **reviews finished**. The two series answer different questions, sit side by side, and are never added together into a single score.
40. **Conversations completed** counts questions that became complete conversations on the local day of the moment they were first completed — the same recorded moment that decides practice days and the streak. Finished, unfinished, and archived sessions all count, several conversations on one day count separately, and notebook entries never count.
41. **Reviews finished** counts sittings stored in the ordinary review record on the local day they reached the finish screen and that still hold at least one rating — the daily suggestion, Review a bit more, Quick review, and a custom sitting from Review, which is not a saved custom review. A sitting left part-way does not count, and saved custom-review attempts never count.
42. The learner can step to the previous or next month and choose a month and year directly. Future months are not offered. An unreadable or future month falls back to the current local month, so the card never shows a made-up range.
43. Every day of the selected month appears, including days with no activity, so gaps are visible. The card states the month's totals in plain text and provides the same values in an accessible table, so the chart is never the only way to read it.
44. The card changes **no Progress measure**: it does not extend the streak, add practice days or review days, or change session totals or review activity. Editing a question never moves its completed day, and finishing a saved custom review changes nothing in the card.

### Experience

45. Progress and its Home daily-activity card work comfortably on a phone, tablet, and computer. The stat tiles, both charts, the weekly summary, and the review-activity area stack cleanly on narrow screens, and the daily-activity columns scroll inside their own card rather than the page.
46. The pages support light and dark mode, visible keyboard focus, meaningful headings, and controls with accessible names.
47. Both charts have a text alternative and announce their meaning calmly. The streak, practice days, totals, weekly summary, highlight, and daily-activity values are available to screen readers as plain text, not only as icons or colours.
48. The pages stay fast and responsive with a large history: totals, chart buckets, daily-activity days, and review activity are aggregated in the database, and the number of queries stays fixed as sessions, mistakes, reviews, or months grow.
49. Loading shows a calm skeleton or progress state. A failure shows a friendly message with a way to try again; it never leaves a blank page or made-up numbers.
50. Wording is encouraging and uncluttered. Hard weeks and broken streaks are described gently, and no number is presented as a judgement of the learner.

### Assumptions

- The app is **multi-user**: each signed-in learner owns the data this document describes and sees only their own. The single-learner wording below describes one learner's experience; see [Multi-user authentication and accounts](feature-Multi-user%20authentication%20and%20accounts.md).
- **Practice sessions** already provide sessions, questions, answers, feedback entries, a stored session date, finished state, archived state, and content counts.
- Content totals and the finished-session count come only from **finished** sessions. Archived finished sessions still count toward totals, the finished-session count, the mistakes chart, and the weekly summary. Unfinished sessions never add totals or sessions, but a complete conversation inside one still counts for practice days and the streak.
- Progress totals can be higher than the content shown in Collections and Review, because archived sessions count in Progress while those features hide them. This is by design.
- The **session date** is the day the practice conversation happened. It is stored in `practice_sessions.session_date` and is the only value that decides a session's day: ordinary sessions set it when they are created, and an import may supply the original day there. `created_at` records when the row was saved and is only an audit timestamp and stable tie-breaker; it never stands in for the session date. The **completion date** is the moment a question first became a complete conversation, recorded in `practice_questions.completed_at`, and the **finish date** is when the learner marked the session finished. Practice days and the streak use the completion date; mistake weeks, weekly content summaries, Library date filters and cards, Collections provenance, review sources and deletion previews use the stored session date.
- The learner's **local day** decides day and week boundaries, including around midnight and daylight-saving changes. A week starts on Monday.
- **Collections** already defines session mistake identity, appearance counting, and the “Seen N times” rules. Progress reuses those rules rather than defining its own.
- **Notebooks** supply no mistakes, questions, answers, natural versions, session dates, or finished sessions. Notebook entries do not change the session-derived measures.
- Daily, Review a bit more, and Quick **review** sittings already record which scoped items were reviewed, how they were rated, and when. A Quick sitting is stored as a review marked custom by the Review feature; that flag predates the Quick rename and does not make it a saved review. Saved custom reviews keep their own attempts, ratings, and snapshots on separate records.
- **Home's Daily activity** card reads the same completion moment as practice days and the same finished sittings as reviews finished. It stores no separate history and needs no backfill before use.
- The daily-activity chart covers **one month at a time** by design. Week views, date ranges, multi-month ranges, and month-to-month comparisons are not introduced.
- Progress is a **read-only view**. It does not repair data, create missing sessions, or change a learner's marks.
- The app needs an internet connection; offline progress is not introduced here.
- Progress itself uses **no AI**; it derives its numbers from stored practice. Premium's AI Mode ([Premium mode](feature-F17-Premium.md)) is a separate feature and does not change these measures.

### Dependencies

- **[Practice sessions](feature-Practice sessions (copy and paste entry).md):** finished state, stored session date, finish date, archived state, content counts, and the source of all session-derived progress.
- **[Library](feature-F2 Library of saved sessions.md):** archive, restore, delete, and the exact effect of deleting a finished session, including the deletion preview that must agree with Progress.
- **[Collections](feature-F3-Personal collections.md):** session mistake identity, appearance counting, seen counts, and the distinction between collected content and mastery. Collections' “Learned” marks do not change Progress totals.
- **[Review and re-practice](feature-F4-Review and re-practice.md):** daily, Review a bit more, and Quick review history, ratings, local-day handling, and the boundary that reviewing never extends the session-based streak. Saved custom attempts remain isolated.
- **[Notebooks](feature-Notebooks.md):** the rule that notebook entries are not finished sessions, notebooks have no mistakes, and notebook daily/Quick practice counts in review-activity reporting under the same agreed measures as session practice.
- **[Custom reviews](feature-Custom reviews.md):** saved attempts and snapshots that must never appear in Progress, streaks, or session totals. Their finished activity may appear in recent results as read-only history, which changes none of these measures.
- **Base app layout:** the main navigation with the Progress link, page header, stat tiles, cards, empty states, and responsive layout.
- **Home screen:** its streak and practice-day tiles move to the same calculation in Step 1, and its **Daily activity** card reads the same completion moments and finished sittings in Step 4, so the screens cannot disagree.

### Edge cases

- **No sessions at all:** all session-derived numbers are `0`, with a friendly explanation and a way to start a session.
- **Only unfinished sessions, none with a complete conversation:** the session count, practice days, streak, totals, and mistakes chart stay at zero.
- **An unfinished session with complete conversations:** each conversation counts for practice days and the streak, while the session count and content totals stay at zero.
- **A question with only an answer, or only a natural version:** it is not a complete conversation and adds no practice day.
- **Only notebooks, no sessions:** session-derived numbers stay at zero, and the page does not imply that notebook content was lost or that a session must be invented.
- **Several complete conversations on one day:** that day counts once for practice days and once in the streak, whether they are in one session or across several.
- **A session carried over several days:** each day on which a conversation was completed in it counts.
- **A question completed and edited later:** its practice day stays the day it was first completed.
- **No practice today but practice yesterday:** the streak continues through yesterday; it does not reset at midnight.
- **A missed day:** the streak becomes `0` when neither today nor yesterday is a practice day.
- **A finished session deleted:** totals, finished-session count, the mistakes chart, and possibly the practice days and streak change. The deletion warning must match the result.
- **An unfinished session deleted:** totals and the finished-session count do not change; the practice days of its complete conversations drop when nothing else covers those days.
- **A finished session archived or restored:** totals, session count, practice days, streak, and the mistakes chart do not change.
- **A finished session edited:** totals and the mistakes chart reflect the current content on the next load, including mistakes added or removed. A conversation's completion date never moves.
- **The same word or phrase in two finished sessions:** it counts once for each session in the content totals. Deleting one session lowers the totals by that session's contribution even though the same item remains elsewhere.
- **A session finished after its conversations:** practice day and streak use each conversation's completion date; weekly content and mistake weeks use the session's stored `session_date`.
- **An imported session with an older date:** its stored `session_date` carries the original day, so its content and mistakes sit in that week and its Library card, Collections provenance, review sources and deletion preview show that day; its practice day still sits on the day its conversation was completed.
- **A session saved later than its session date:** `created_at` records the save, but it does not move the stored session date in filters, ordering, week buckets or provenance.
- **The same mistake in several sessions:** one chart series, with appearances counted under the existing mistake identity.
- **The same mistake with different reasons:** one group, matching Collections.
- **A repeated mistake row in one box:** counted once.
- **A mistake without a correction:** grouped by what the learner said alone, as Collections does.
- **No mistakes yet:** an honest empty state; no invented downward line.
- **Only one week of mistakes:** show the data that exists and explain that a trend needs more weeks.
- **Notebooks contain the same words as sessions:** they do not change session totals, the mistakes chart, practice days, or the streak.
- **A notebook item marked Learned:** it does not change session-content totals or prove mastery.
- **A daily, Review a bit more, or Quick review completed:** it does not extend the session-based streak, practice days, or session totals.
- **A daily/Quick review left part-way:** its rated items and its review day count; the finished-review count does not.
- **A rating changed in an open sitting after midnight:** its review day stays the day it was first given; a rating first given after midnight starts a new day.
- **Every rating in a finished sitting undone:** its items and day go, and it no longer counts as a finished review.
- **A saved custom review completed:** it changes nothing in Progress.
- **Review activity has no data:** the review-activity area has an honest empty state, not zeroes that look like a failure.
- **A review source is deleted later:** its past ratings stay counted as practice that happened, so the review-activity numbers do not fall; they never turn into a session-derived total or a custom-review result.
- **No activity in the selected month:** the daily-activity card shows an empty month with a calm explanation rather than invented bars.
- **A conversation completed and its question edited later:** it stays on the local day it was first completed.
- **A sitting left part-way:** it adds no bar to the card's reviews finished, though its items and day still count in review activity.
- **A finished sitting with every rating undone:** it disappears from the card's reviews finished.
- **A saved custom review finished or deleted:** the daily-activity card changes nothing.
- **A conversation inside an archived or unfinished session:** it still appears on its completed day.
- **A month boundary, midnight, or daylight-saving change:** each day belongs to the learner's local month.
- **A future or unreadable month:** the card falls back to the current local month instead of inventing one.
- **A very active month on a phone:** the day columns scroll inside the chart card; the page itself does not scroll sideways.
- **A very long streak or very large total:** the number stays readable and does not break the layout.
- **A very large history:** the page stays responsive, with a fixed number of queries.
- **Two tabs open:** each shows correct numbers after its next load; no real-time subscription is promised.
- **Slow or failed loading:** the learner sees a calm loading or error state with a retry, never invented sample data.

### Related notes

- **Spec goal 4:** help the learner see progress over time and stay motivated, while distinguishing collected material from actual practice.
- **Spec success measures:** the learner practices review several times a week, repeats the same mistakes less often, and remembers more of the new words and phrases they have learned. Progress supports the mistakes-over-time measure directly, and review frequency through the review-activity area. Progress cannot prove that words and phrases are remembered.
- **Spec journeys:** finishing a session contributes to session-based practice days and the streak. Reviewing its items later does not extend the streak. Progress can show a recurring mistake fading over time without changing the learner's Learned labels.
- **Experience principles:** simple first, calm and encouraging, quick on any device, distraction-free, and rewarding.
- **Feature-list user flow:** open Progress, see the streak and total practice days, then finished-session and content totals, a mistakes chart over recent weeks, a weekly summary, and one encouraging highlight. Home separately shows a month of daily activity, so the learner can see which days they practised.
- **Feature-list screen:** large numbers for the streak and practice days, stat tiles for sessions and session-derived content, one mistakes chart, and a weekly summary card with a small celebration icon for a genuine win. Home gains a compact Daily activity card: a grouped chart for one month with month controls and a values table.
- **Existing placeholder:** the current Progress page is a visual placeholder using sample data, and Home's streak and practice-day tiles also show sample values. This specification replaces both with real session-derived progress and adds the review-activity area separately.
- **Review-activity decision:** all-time items practised, review days, and reviews finished; a review left part-way counts its items and day; undoing every rating removes it; deleting a source session or notebook never lowers the numbers; custom attempts never contribute. Confirmed 16 November 2026, with the full definition in [Notebooks — Open Questions](feature-Notebooks.md#open-questions).
- **Daily-activity decision:** Home shows one month at a time — conversations completed and reviews finished per local day — with previous/next month and a direct month-and-year picker. Future months are not offered, no date range is offered, saved custom attempts never appear, and the card changes no Progress number. Confirmed 30 November 2026.
- **Not part of this feature:** changing session totals, streaks, practice days, or session grouping; word-sense splitting; AI-generated insights; grades, scores, or rankings; detailed learning analytics; saved custom-review history; week views, date ranges, or multi-month daily-activity comparisons; Notebook storage limits; import, export, reminders, sharing, voice, or learning goals.

## Technical

This describes the intended approach at a high level, using the agreed stack (Laravel, Inertia, Vue, Tailwind, shadcn-vue). It is a plan to refine, not a final design.

1. **Build on the existing progress calculation.** The app already has a progress reader that loads finished sessions, including archived ones, and a calculator that produces words, phrases, mistakes, grammar notes, practice days, and the current streak from a list of sessions and the moments their conversations were completed. Reuse those rules as the single source of truth so Progress, the Library deletion warning, and Home cannot disagree.
2. **Replace the placeholder page with a real read model.** Keep the existing `/progress` address and main-navigation link. Replace the sample data with a server-side read query and an Inertia payload resource. Keep the page read-only: no writes, repairs, or task creation during rendering.
3. **Add the missing session-derived measures.** Extend the existing progress result with the finished-session count and the longest streak, both worked out in the same calculator from the same practice-day set, plus any values the weekly summary needs. Derive them from the same progress result, not from a second tally. Home's streak and practice-day tiles read the same result.
4. **Make day and week handling explicit.** Record the moment a question first becomes a complete conversation — an answer plus a non-empty natural version — once in `practice_questions.completed_at`, and never move it on a later edit. Store the day practice happened in `practice_sessions.session_date`: normal sessions set it at creation, and an import supplies the original day in the same column. Keep `created_at` as the row's audit timestamp and tie-breaker, never as a substitute for the session date. Use the learner's timezone for local day and Monday-based week boundaries, computed in the application and passed to the database as parameterised instants, so no database-server timezone function is needed. Practice days and streak use the completion moment; weekly content, mistake weeks, and the weekly summary use the stored session date. Keep this rule in one place and test midnight and daylight-saving boundaries.
5. **Build the mistakes trend as a bounded read.** Read session mistake entries from finished sessions, including archived ones, group them with the shared mistake identity, and bucket appearances by the local week of the stored `session_date` in the database, the same way Notebooks groups its review candidates. Select the top common mistakes there and return only their weekly counts plus a plain-text/table representation for accessibility. Do not load every entry or session into the page just to draw the chart.
6. **Build the weekly summary from the same data.** Use the session-derived counts and the mistake trend for the week being summarised and the week before it. Show the current week when a finished session has its stored `session_date` in it; otherwise show the most recent week with a finished session. Do not create a separate tally that can drift. Keep the wording honest: report sessions, collected content, and measured changes, not “mastery” or unsupported “fixed” claims.
7. **Choose the highlight from real measures.** The longest streak can be calculated from the practice-day set. A weekly or mistake highlight must be backed by the same data. When the data cannot support a highlight, show the activity that exists without inventing a win.
8. **Add a separate review-activity area.** Add a read query over the started review sittings and their ratings — daily, Review a bit more, and Quick — producing items practised, review days, and reviews finished, and expose them as their own payload area. Keep it visually and conceptually separate from session-content totals and the streak. The Quick chooser's sittings are stored as reviews marked custom by the Review feature, which is not a saved F13 review; saved attempts keep their ratings on their own attempt records. Read the review sittings and their ratings directly, so saved attempts cannot leak in and a flag name is never mistaken for the distinction.
9. **Respect scoped review sources.** Review activity must use the same scoped identities as Review and Collections, so a notebook word and a same-spelling session word stay separate. Do not guess a source from text.
10. **Add a month-scoped daily activity read for Home.** Read conversations from the recorded completion moments and finished sittings from the ordinary review record, bucket both by the learner's local day, and return a zero-filled day for every day of the selected month. Reuse the completion moment and the finished-sitting rule rather than a second definition, exclude saved custom attempts structurally, and derive month boundaries in the learner's timezone, held as application-zone instants. Keep it a fixed number of aggregate queries and strictly read-only, defaulting to the learner's current local month when none is chosen.
11. **Present the pages with shared pieces.** Use the existing page header, stat tiles, cards, badges, empty states, and loading pieces. Use shadcn-vue components where possible, including its chart components for the mistakes trend and the Home daily-activity card, and always provide the same values as text. Do not introduce a second design system.
12. **Keep it mobile-first and accessible.** Stack tiles and cards on narrow screens, keep numbers readable, support dark mode, make both charts available to screen readers, and verify keyboard focus and heading order. A month of daily-activity columns scrolls inside its own card on a phone.
13. **Keep reads efficient and honest.** Filter and aggregate in the database, keep the number of queries fixed as the history grows, and never show sample or stale numbers. Progress should reflect source changes on the next load without keeping a duplicate copy that can drift.

## Implementation Steps

These steps are ordered so each one leaves a usable, reviewable piece of Progress or the Home daily-activity card. The tests are acceptance requirements; they are not evidence that the feature is already implemented. Session-derived measures follow the rules above, review-activity reporting and daily activity follow the agreed measures without changing them.

### Step 1: The session-derived Progress dashboard

**What it delivers:** A real Progress page reachable from the main navigation, showing the current streak, total practice days, finished-session count, and session-derived words, phrases, and grammar points. The page replaces the sample data, handles the no-session state honestly, and keeps archived and unfinished sessions in their correct places. Home's streak and practice-day tiles show the same calculated numbers.

#### Tests

- The Progress link in the main navigation opens the Progress page.
- Home and Progress show the same streak and practice days, including at zero before any conversation is complete.
- The page shows the current streak and total practice days as plain, readable numbers.
- A learner with no complete conversations sees `0` for the streak, practice days, session count, and content totals, with a friendly explanation and a way to start a session.
- An unfinished session with a complete conversation counts a practice day but not a session or a content total.
- A question missing its answer or its natural version adds no practice day.
- Several complete conversations on the same local day count as one practice day, whether they are in one session or several.
- A session carried over several days counts each day a conversation was completed in it.
- Completing a question records the moment once, so editing it later does not move its practice day.
- A learner with only notebooks and no sessions sees zero session-derived values, and the page does not imply that notebook content is missing.
- Finished sessions are counted, including archived finished sessions.
- Words, phrases, and grammar points from finished sessions match the saved session content, including archived sessions.
- Marking an item Learned or Still difficult in Collections does not change any Progress total.
- Typing notebook entries, adding comma-separated meanings, and creating notebooks do not change the session count, practice days, streak, or totals.
- The streak continues when the learner practised yesterday but not yet today, and resets when neither today nor yesterday is a practice day.
- Practice days near midnight and across daylight-saving changes use the learner's local day of the completion moment.
- Archiving and restoring a finished session change none of the numbers.
- Deleting a finished session lowers the totals and session count and removes the practice days of its conversations when nothing else covers those days; the resulting streak matches the Library deletion warning.
- Deleting an unfinished session leaves the totals and session count alone but removes the practice days of its conversations when nothing else covers those days.
- Opening or refreshing Progress performs no writes and creates no records.
- The page works on a phone, tablet, and computer, in light and dark mode, without sideways scrolling.

### Step 2: Mistakes over time and the weekly summary

**What it delivers:** The Mistakes over time chart, the weekly summary card, and one honest highlight. The chart uses session-only mistakes and the same identity and appearance rules as Collections. The summary reports current and previous week activity without claiming mastery.

#### Tests

- The chart shows the learner's most common session mistakes across the recent weeks.
- The same mistake in several sessions appears as one series, using the pair of what the learner said and the correction.
- The same mistake with different reasons remains one group, and the same correction for different mistakes remains separate.
- A repeated mistake row in the same box of the same question counts once.
- Mistakes from finished, non-archived and archived sessions appear; unfinished sessions never appear.
- Notebooks contribute no mistake rows, and a notebook-only learner sees an honest empty state.
- The same word or phrase in a notebook does not create a mistake series or change the chart.
- Mistakes are bucketed by the local week of the stored `session_date`, including sessions near midnight and daylight-saving changes.
- An older-dated session imported today puts its mistakes and weekly content in the week of its stored `session_date`, while its practice day stays on the completion moment.
- Editing a finished session updates its mistake appearances on the next load.
- Archiving or restoring a finished session leaves the chart unchanged.
- Deleting a finished session removes its mistake appearances; deleting an unfinished session changes nothing.
- With no mistakes, the page shows an honest empty state and does not draw a fake downward trend.
- With only one week of mistake data, the page shows that week and explains that a trend needs more weeks.
- The chart has a plain-text summary and an accessible table or list with the same values.
- The weekly summary shows the current week when a finished session has its stored `session_date` in it, and otherwise shows the most recent week with a finished session, clearly labelled with the week it covers.
- The weekly summary reports finished sessions dated in that week, including archived ones, plus collected words, phrases, and grammar points, accurately.
- Weekly content and mistake comparisons use the stored `session_date`; practice days and streak continue to use `practice_questions.completed_at`.
- The summary does not describe collected content as “learned” or “mastered”, and does not claim mistakes were “fixed” without supporting data.
- When there is not enough data for a comparison, the summary shows the activity that exists and avoids a false comparison.
- The highlight is drawn from real data, such as the longest streak so far or a mistake appearing less often, and is not fabricated.
- The page remains readable on a phone, and the chart and summary work in dark mode and with a screen reader.

### Step 3: Review-activity reporting

**What it delivers:** A separate, clearly labelled review-activity area on Progress for daily, Review a bit more, and Quick sittings from session and notebook sources. It shows items practised, review days, and reviews finished as all-time totals, excludes saved custom attempts, and never changes session-derived totals or the streak.

#### Tests

- The area shows items practised, review days, and reviews finished as separate, plainly explained numbers, each an all-time total with no week filter.
- The review-activity area is visually and conceptually separate from session-content totals and the session-based streak.
- Daily review activity appears for session-sourced items.
- Quick review activity appears for session-sourced items.
- A Review a bit more sitting counts under the same measures as daily and Quick sittings.
- Daily and Quick activity from notebook items appears consistently with session-sourced activity under the agreed measures.
- A notebook item and a same-spelling session item remain separate scoped items; practising one does not count as practising the other.
- Saved custom-review attempts never appear in Progress, even when they use the same items.
- A Quick sitting is counted even though the Review feature marks it custom when it stores it.
- A learner with only custom-review history sees an honest empty review-activity state, not custom-attempt numbers.
- A review left part-way adds its rated items and its day, but not a finished review.
- Rating the same item again in the same sitting counts once with its latest rating; rating it in another sitting adds another.
- Undoing a rating removes it, and its day drops only when it was that day's only rating; re-rating never counts twice.
- A rating changed in an open sitting after midnight keeps its first day; a rating first given after midnight starts a new day.
- Undoing every rating in a finished sitting removes its items and day and stops it counting as a finished review.
- Deleting a source session or notebook leaves all three numbers unchanged, as does archiving or restoring a session.
- Completing a review sitting does not change the session count, session-content totals, practice days, or the session-based streak.
- The review-activity area has a clear empty state when there is no review-sitting history.
- The area uses the learner's own calendar days for review days, consistent with the rest of Progress.
- The labels make clear that review activity is not proof of mastery and not the same as session content.
- The page still works on a phone, in dark mode, and with a screen reader.

### Step 4: Daily activity on Home

**What it delivers:** A grouped **Daily activity** card on Home for one month at a time, showing **conversations completed** and **reviews finished** for each learner-local day, with month navigation, a plain-text summary, and an accessible table. It reuses the completion moment from Step 1 and the finished-sitting rule from Step 3, changes no Progress measure, and stays honest for a notebook-only learner or a saved-custom-review learner.

#### Tests

- Home shows the Daily activity card for the learner's current month when no month has been chosen.
- The card labels its two series clearly — conversations completed and reviews finished — and never adds them into a combined score.
- A conversation completed on a day adds to that day's conversations, including inside an unfinished session and an archived session.
- Several conversations on one day show that day's full count, and the day still counts once as a practice day.
- A question edited after it was completed stays on the day it was first completed.
- Notebook entries never appear in either series.
- Each ordinary sitting that reached the finish screen — daily, Review a bit more, Quick, or custom — adds one to its day's reviews finished; a sitting left part-way does not.
- A finished sitting whose ratings were all undone no longer appears in reviews finished.
- Saved custom-review attempts never appear in either series, however many items they hold.
- Days are bucketed by the learner's local day: a review finished near midnight, and a day at a month boundary or a daylight-saving change, land on the right day and month.
- Previous and next month controls move one month at a time and never offer a future month.
- Choosing a month and year directly shows that month; an unreadable or future month falls back to the current local month.
- Every day of the selected month appears, including days with no activity.
- The card states the month's totals in plain text and provides the same values in an accessible table with named columns.
- A month with no activity shows a calm empty state and does not draw invented bars.
- On a phone the chart stays readable — its day columns scroll inside the card and the page itself does not scroll sideways.
- Opening Home, changing the month, or refreshing performs no writes.
- The card changes no Progress measure: the streak, practice days, session totals, and review activity are the same with and without it.

### Step 5: Experience, performance, and regression checks

**What it delivers:** A polished, accessible, fast Progress page and Home daily-activity card that stay consistent with the rest of the app and do not regress session, notebook, review, or custom-review behaviour.

#### Tests

- Progress and Home have a clear heading order, visible keyboard focus, and accessible names for every card, chart, control, and action.
- The chart's values are available as text, and the page does not rely on colour alone to communicate a trend.
- The Daily activity card names both series for screen readers, provides its values in a table, and does not tell the series apart by colour alone.
- The Daily activity card's month controls have accessible names and visible focus, and using them leaves the Progress page untouched.
- The streak, totals, weekly summary, and highlight are announced calmly and correctly by a screen reader.
- Long streak numbers, large totals, long words, long mistake text, and a busy month of daily-activity columns do not break the layout.
- With a large history, the pages load quickly and the number of queries does not grow as sessions, mistakes, reviews, or opened months grow.
- Loading shows a calm skeleton or progress state; a failure shows a friendly message with a retry and never shows invented numbers.
- The page works on a phone, tablet, and computer, in light and dark mode, with no sideways scrolling.
- Refreshing after finishing, editing, archiving, restoring, or deleting a session shows the correct updated values on Progress and on the Daily activity card.
- Finishing a review, or undoing all its ratings, changes the Daily activity card's reviews finished on the next load.
- Archiving or deleting a session does not change a same-spelling notebook item, and notebook activity does not change any session-derived measure.
- Completing a daily or Quick review changes no session-derived measure or streak.
- Completing a saved custom review changes nothing on Progress or on the Daily activity card.
- The Library deletion warning and Progress show the same session-derived totals and streak after a deletion.
- An older-dated imported session shows one consistent stored session date in the chart, the weekly summary, Library filters and cards, Collections provenance, review sources and the deletion preview, while practice days and streak stay on the completion moments.
- Home and Progress show the same session-based streak and practice days.
- Opening Progress or Home performs no writes, and no sample progress values remain on Progress or Home.
- Existing session, Library, Collections, Review, Notebooks, and Custom reviews behaviour is unchanged; Home changes only in its streak and practice-day tiles and the new Daily activity card.
