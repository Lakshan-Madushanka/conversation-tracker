# F9 – Reminders

## Summary

F9 Reminders gives each learner **gentle, optional nudges to practice or review at a time and on days they choose**. In Settings the learner turns reminders on or off, picks a time, and selects the days of the week (Monday to Sunday). At the chosen time on an enabled day, a reminder invites the learner to start their daily review.

F9 also covers a **missed-practice/review follow-up**: when the learner misses a day's daily practice or review, a gentle follow-up reminder reaches them with a short **motivational message or quote** that encourages them to return. This extension was requested by the product owner on 17 December 2026; the original [features.md](../features.md#future-ideas) entry describes only the scheduled daily reminder.

The feature exists today only as a **future idea** (⚪) in [features.md](../features.md#future-ideas), with **no tier assigned** and no implementation status. The product spec keeps room for it and the app has a non-functional placeholder card in Settings → Preferences, but no reminder is sent yet.

F9 is **separate from the Premium billing reminders** in [Premium mode](feature-F17-Premium.md) — renewal reminders, payment-failure notices and the day-5 trial-ending notice. Those are transactional billing notices that are always emailed and stored in the in-app inbox; F9 covers only the learner's own practice/review nudges, and it must not change how billing notices work.

The source documents are [features.md](../features.md) (Future Ideas → F9) and [spec.md](../spec.md).

---

## Goals

- Let the learner decide **when** (a chosen time) and **on which days** (Monday–Sunday) a gentle nudge arrives, instead of sending reminders at a time the app chooses.
- Invite the learner to **start their daily review** at that moment, supporting the product goal that the learner _practices review several times a week_ and stays motivated.
- Send a **gentle follow-up when the learner misses a day's practice or review**, carrying a short motivational message or quote that encourages them to return without guilt, scolding or pressure.
- Keep reminders **optional, calm and encouraging**: they are a nudge, never guilt, pressure or a countdown. Turning reminders off means silence.
- Make the reminder settings **simple and discoverable**: one settings card with an on/off switch, a time picker and day buttons, consistent with the existing Settings → Preferences experience.
- Offer a **direct path into daily review** from the reminder, so acting on it takes one step.
- Keep the rest of the app **unchanged**: reminders never create, start or finish a review, never change schedules, marks, statuses, streaks, practice days, Progress totals or review-activity counts, and add no AI.
- Keep reminder preferences **private per learner** and accessible (mobile-first, keyboard and screen-reader usable, dark-mode friendly).
- Keep practice reminders **clearly separate from billing notices** so the two kinds of "reminder" never interfere with one another.

---

## Requirements

The feature has a small, explicitly documented core. Requirements that follow directly from the source documents are listed first. Behaviour that is needed to make the feature coherent but **not settled by the source documents** is recorded in the _Assumptions_ and _Open questions_ subsections at the end of this section, so implementation planning can confirm it before building.

### Reminder preferences (Settings)

1. Reminder settings live in **Settings**, inside the existing **Preferences** area, alongside the other learner preferences (appearance, reading voice, avatar style).
2. The learner can **turn practice reminders on or off** with a single on/off switch.
3. The learner can **choose the time** at which the reminder should arrive, using a time picker.
4. The learner can **choose the days** the reminder applies to, using one day button per weekday in Monday-to-Sunday order (Mon, Tue, Wed, Thu, Fri, Sat, Sun).
5. Reminder preferences are saved to the **learner's own account**, so they persist between visits and are restored on any device the learner signs in from.
6. When reminders are **off**, the time and day choices are inactive (not usable), and no reminder is delivered.
7. The card uses plain, encouraging language (for example "Get a gentle nudge to practice at a time you choose"), with every control named for assistive technology.
8. Changing a reminder setting never changes any other preference or any study data.

### Reminder delivery and behaviour

9. When reminders are on, the learner receives **a reminder on each selected day at the chosen time**.
10. The reminder is presented as a **gentle nudge** that **invites the learner to start their daily review** at that moment.
11. The reminder offers a clear action that leads to the **daily review**, where today's suggested review can be started in one step; it must not bypass or weaken the existing Premium gate on Review.
12. **No reminder is delivered** when reminders are off, on a day that is not selected, or when the learner has no reminder configured.
13. A learner receives **at most one reminder for a given scheduled time on a given day**; repeated evaluation or retries must not produce duplicate nudges for the same slot.
14. The reminder does not itself constitute a review or practice: opening or receiving it does not rate items, schedule or reschedule items, change marks or statuses, finish a session, change the streak, add a practice day, alter Progress totals, or count toward review activity.

### Scope boundaries and non-effects

15. **Separate from billing notices.** F9 reminders are practice/review nudges only. The Premium billing reminders (renewal, payment failure, day-5 trial-ending notice) stay exactly as specified in [Premium mode](feature-F17-Premium.md): always emailed, always stored in the billing inbox, with no per-event opt-out. Turning practice reminders on or off never affects billing notices, and vice versa.
16. **No AI.** Reminders add no AI-generated content or AI calls; the free core stays manual and AI-free.
17. **No study-data changes.** The feature does not edit sessions, notebooks, collections, review schedules, attempts or Progress, and it does not alter existing review or progress rules.
18. **Per-learner privacy.** Only the signed-in learner can view or change their own reminder preferences, and only that learner receives their own reminders. No other learner's preferences or reminder activity is visible.
19. **No dead ends.** The reminder must never send a learner to a screen they cannot use without explanation; the app's rule "no locked screen with no way forward" applies.

### Missed practice/review follow-ups

20. A **missed day** is a local calendar day the learner had reminders enabled for on which they recorded no qualifying daily practice or review: no completed practice conversation (a practice day) and no finished daily or Quick review sitting, as those measures are already defined in [Progress and motivation](feature-F5-Progress%20and%20motivation.md). Saved custom-review attempts do not count as qualifying activity, consistent with their exclusion from Progress.
21. When the learner misses one or more such days, they receive **one gentle follow-up reminder per missed day** that acknowledges the missed day and encourages them to return — never a scolding, guilt or pressure message.
22. The follow-up reminder carries a short **motivational message or quote** and a clear action to return to practice or daily review.
23. Follow-up reminders obey the same master controls as ordinary reminders: the on/off switch, the learner's selected days and time, and active eligibility rules. When reminders are off, no follow-up is sent.
24. **Suppression:** no follow-up is sent for a day the learner did not miss, for a missed day whose follow-up has already been delivered, or when the learner's activity since the missed day already satisfies the resolved suppression rule (see open questions).
25. **Never two nudges at once:** if an ordinary reminder and a missed-day follow-up fall due for the same learner at the same scheduled time, the learner receives a **single combined reminder** that carries the missed-day encouragement and today's review invitation, not two separate reminders.
26. The follow-up is not a practice or review: receiving or opening it changes no schedule, mark, status, streak, practice day, Progress total or review-activity count, and it does not finish a session or review.
27. A learner who is ineligible for Review (no active Premium access, or whatever the resolved tier rule decides) follows the same eligibility outcome as ordinary reminders; a follow-up never leads to an unexplained locked screen.
28. Follow-up delivery follows the same account-lifecycle rules as ordinary reminders: no follow-ups for suspended or deleted accounts.

### Motivational messages and quotes

29. Motivational content comes from a **curated, built-in library** of short, encouraging messages and quotes owned by the app; it calls no external quote service and uses no AI.
30. Messages are **positive and gentle** — encouragement to begin again, never blame, sarcasm, streak-shaming, scores or pressure. They match the product's calm, encouraging voice.
31. Selection **rotates** through the library so consecutive follow-ups do not repeat the same message immediately, and every enabled day and every learner can receive an appropriate message.
32. A motivational message is decorative encouragement only: it adds no study content, makes no claim about the learner's progress or mastery, and changes no Progress or review state.
33. Message text is readable by screen readers and meets the app's contrast and plain-language expectations in light and dark mode.

### Edge cases and exceptional scenarios

- **Reminders switched off.** No reminder is sent on any day, even though a time and days remain stored.
- **Reminders on with no day selected.** Determined by the resolution of the open question on validation; if allowed, no reminder is sent.
- **Already reviewed today.** The daily review screen shows "You've reviewed today"; whether the reminder should be suppressed in this case is an open question (Review's rule is that it "never nags").
- **Nothing due today.** Review explains that nothing needs review; whether a reminder should still be sent, and what it should say, is an open question.
- **Learner without active Premium access.** Daily review is a Premium feature. The reminder must not create an unexplained locked screen or push a free learner into a dead end; how F9 applies to free, trial, and lapsed learners is an open question (see below).
- **Trial or subscription ends.** Reminder preferences may remain stored, but whether reminders continue, pause, or stop while Review is locked is an open question.
- **Time zone, travel, or daylight-saving changes.** The chosen time is assumed to mean the learner's local time (the app already uses local days for activity and streaks); the exact handling of clock changes is an assumption to confirm.
- **Missed scheduled time** (server downtime, delivery outage, learner offline). Whether a missed reminder is skipped or caught up later is an open question; it must not arrive as a burst of late duplicates.
- **Learner changes settings.** Changing the time, days, or the on/off switch affects future reminders; the exact cut-off for the current day is an open question.
- **Invalid time or malformed settings input.** Rejected with clear validation feedback; nothing is saved.
- **Account suspended or deleted.** A suspended or deleted/purged account should not receive reminders; confirmation is an assumption in the next subsection.
- **Delivery failure.** A failed delivery is not silently lost or endlessly duplicated; failure handling depends on the chosen delivery channel.
- **Two devices.** The same saved preferences load on every signed-in device; a change on one device takes effect for the account after it is saved.
- **Guest access.** Reminder settings are unavailable without signing in, consistent with the rest of Settings.
- **Missed day with no later enabled reminder day.** If the follow-up is tied to the next scheduled reminder slot and no selected day follows, no follow-up is sent; whether a follow-up should still arrive on an unselected day is part of the timing open question.
- **Consecutive missed days.** One follow-up per missed day is the baseline; whether a cap or pause is needed after several misses, to honour the "never nags" promise, is an open question.
- **Learner returns before the follow-up is due.** If the learner practises or reviews after missing the day but before the follow-up, the follow-up is skipped under the assumed suppression rule; the exact rule is open for confirmation.
- **Practice or review after midnight.** Activity counts toward the local day on which it happens, so a late-night session belongs to the new day and does not turn the previous missed day into a completed one.
- **Follow-up and ordinary reminder share a slot.** One combined reminder is delivered, carrying the missed-day encouragement and today's invitation, never two nudges.
- **Motivational message on a shared or unexpected device.** The reminder text is visible on the device where the reminder appears, so the motivational content must stay generic and must never include private study content or learner details.

### Assumptions

These points are not stated literally in the source documents but follow from documented product decisions; confirm them before implementation.

- **Per-account, multi-user scope.** Reminders are per signed-in learner, consistent with the multi-user decision that every preference and screen is private to its owner.
- **Local time.** "A chosen time" is interpreted as the learner's local time, matching the app's existing use of local days for the streak and daily activity chart.
- **Persistence.** Saving reminder preferences keeps them across sessions and devices, following the existing Settings preference pattern.
- **One reminder per scheduled day.** The flow describes "a reminder" at "that time" for chosen days, so a single enabled time produces one nudge per scheduled day.
- **Destination is the existing Review entry point.** "Invites them to start their daily review" means a link/action to the daily review experience already defined in [Review and re-practice](feature-F4-Review%20and%20re-practice.md) (today's suggested review on Review Home / the Home suggestion).
- **Off means off.** The on/off switch is the master control; no reminder is delivered while it is off.
- **Placeholder UI.** The current Settings → Preferences screen already shows a placeholder "Daily reminder" card (an off-by-default "Remind me to review" switch and a 08:00 time input disabled when off) whose values are not saved. It is a UI placeholder only, not implemented behaviour, and should be replaced/extended rather than duplicated.
- **Default values.** The source documents do not state defaults for the switch, time or days; the existing placeholder shows off and 08:00. Confirm the defaults (ignoring the placeholder) as part of the open questions below.
- **Suspended/deleted accounts receive nothing.** Consistent with account suspension locking sign-in and deletion purging the account, reminders should not be sent to those accounts.
- **Missed-day meaning.** A missed day is one with neither a qualifying practice day nor a finished daily/Quick review, matching the phrase "daily practice/review". Whether only daily review should clear the day is an open question.
- **Follow-up timing.** A missed day's follow-up is delivered at the learner's next scheduled reminder slot — their chosen time on their next selected day after the missed day — so the existing time/day settings govern both reminder types and no reminder arrives on an unselected day.
- **Follow-up suppression after return.** If the learner completes qualifying practice or review before the follow-up is due, the follow-up is skipped; it exists only to invite a return.
- **One nudge per slot.** A missed-day follow-up and the ordinary reminder are combined when they share a scheduled slot.
- **Motivational content is built in and static.** The app ships a curated set of short messages and quotes, selected in rotation without immediate repeats; there are no external quote calls, no AI generation and no learner-authored quotes.
- **The follow-up is encouragement only.** It adds no counts or records to practice, review, Progress, streaks or export study data; the only new records are delivery/rotation state needed to avoid repeating reminders.

### Open questions

1. **Delivery channel.** The source describes the reminder's settings and timing, not how it reaches the learner. Options include email, an in-app notice, browser/OS notifications, or others. (Note: Premium's billing decision excludes push/SMS _for billing notices_; that decision does not by itself settle F9's channel.)
2. **Tier and gating.** Review is Premium and daily review requires an active subscription or trial. Is F9 available to all learners, only to learners with active Premium access, or some middle option? What should a free learner or a learner whose trial/subscription ended experience — no reminders, or a calm explanation with a path to plans?
3. **Default settings.** What should the initial state be (presumably off), and what default time and days apply when the learner first turns reminders on? Should at least one day be required while reminders are on?
4. **Suppression rules.** Should a reminder be skipped when the learner has already completed today's review, or when nothing is due? How does this reconcile with Review's "never nags" promise and the empty "nothing needs review" state?
5. **Reminder wording and content.** What exactly does the reminder say, and does it mention anything about the learner's items (for example item count) or only invite them to review? Does it vary by the learner's daily suggestion state?
6. **Destination preference.** Should the reminder open Review Home (today's suggestion with Start review), the Home screen suggestion, or the most direct start action?
7. **What "practice or review" covers.** The summary says "practice or review", while the flow says "start their daily review". Confirm whether reminding about general practice sessions (not only daily review) is in scope or later work.
8. **Timing semantics.** What happens when the learner changes the time or days part-way through a day? When a scheduled time passes while the system is unavailable, is the reminder skipped or sent late? How are time zones and daylight-saving changes resolved?
9. **Missed-delivery and retry policy.** How long should a failed reminder be retried, and how is the "one reminder per scheduled slot" rule enforced across retries?
10. **Export/backup.** Do reminder preferences count as learner preferences included in the learner's own export ([Export and backup](feature-F7-Export%20and%20backup.md)) and/or removed on account purge? The export specification does not currently name reminder preferences.
11. **Link into daily review when the daily suggestion is empty.** If the learner opens the reminder and there is nothing to review today, what should they see — the existing "nothing needs review" state, or an alternative?
12. **What counts as a missed day.** Should a completed practice conversation (a practice day) clear the day, or only a finished daily review? Should Quick reviews count? Should notebook activity alone count as practice?
13. **Follow-up timing.** Should the follow-up arrive at the next scheduled reminder slot (assumed), the next day at the chosen time even if that day is not selected, later the same evening, or after a fixed delay? How is it affected by the learner's time zone and selected days?
14. **Nagging protection.** With consecutive missed days, should every missed day produce its own follow-up, or should the app cap or pause follow-ups (for example after several misses in a row) to keep the "never nags" promise?
15. **Return-before-follow-up rule.** If the learner practises or reviews after missing a day but before the follow-up is sent, should the follow-up be skipped?
16. **Motivational library ownership and rotation.** Who curates and approves the motivational messages and quotes, how large should the library be, and should selection rotate by day, deterministically, or randomly? Must the content be translated for other languages?
17. **Quotes on ordinary reminders.** Should motivational texts/quotes appear only on missed-day follow-ups (the current request and assumption), or optionally on the ordinary daily reminder too?

---

## Technical

This section describes the shape of the solution at a high level only; detailed design belongs in implementation planning.

1. **Settings and preference storage.** Extend the existing Settings → Preferences screen, replacing the current Daily reminder placeholder card with a working card that reads and writes a per-learner reminder preference (enabled, time, days). Follow the existing settings pattern: a validated request, a single write action, and per-account persistence like the other preferences. The switch, time picker and weekday buttons must remain accessible and consistent with the existing card styling, mobile-first layout and dark mode.

2. **Preference validation and state.** Decide defaults and validation rules from the open questions (for example whether an enabled reminder requires at least one day, and how time is validated), and present the time/day controls as inactive while reminders are off. Saving one learner's settings must never touch another learner's data.

3. **Scheduling and due evaluation.** Use the app's existing background/scheduled-command capability (the project already runs scheduled notification and maintenance tasks) to periodically evaluate which learners have a reminder due at the current local time on an enabled weekday. Evaluation must be idempotent per learner and scheduled slot, so a repeated or retried run never sends a second reminder for the same slot, and must skip learners whose reminders are off, whose day is not selected, or whose account is not in a deliverable state.

4. **Delivery boundary.** Introduce one clear boundary between the scheduling/evaluation concern and the delivery channel, so the channel can be chosen in the open questions without reshaping the feature. Existing email delivery and the in-app notification infrastructure are the obvious candidates to evaluate; the billing notification inbox is billing-specific and should not absorb practice reminders unless explicitly decided. The boundary should handle delivery failure without losing or duplicating a reminder, and record enough to diagnose failures.

5. **Reminder content and destination.** The reminder is a gentle invitation to start today's daily review, carrying a direct action to the existing daily review entry point (Review Home / today's suggestion). It needs no study-content payload; it points the learner into Review. Eligibility (Premium gating) is evaluated at send time per the resolved tier decision so a learner never receives a reminder that leads to a locked dead end.

6. **Eligibility and lifecycle checks.** Before a reminder is sent, check the resolved audience rules (active Premium/trial or however the tier question is settled), the enabled flag, selected day, and account state (not suspended, not deleted). Reminder preferences follow the account lifecycle and are removed or ignored when the account is purged or suspended.

7. **Missed-day detection and follow-up scheduling.** Evaluate whether a learner's local day had qualifying practice or review activity by reading the existing practice-day and review-finished signals, without writing to study data. For each missed enabled day, schedule at most one follow-up at the resolved timing (assumed: the learner's next scheduled reminder slot), skip it when the learner returned before it was due, combine it with the ordinary reminder when they share a slot, and record the follow-up delivery so the same missed day is never nudged twice. Missed-day evaluation must use the same local-day boundary and definitions as Progress, and must not itself create counts.

8. **Motivational messages and quotes.** Keep a curated in-app library of short encouraging messages/quotes behind one selection boundary. Selection rotates through the library so consecutive follow-ups differ, and the rotation position survives retries and is per learner or global as the resolved content decision requires. The library is static app content: no external quote service, no AI generation, no learner-authored content. The boundary lets messages be edited or expanded without changing the scheduling or delivery path.

9. **Integration points and boundaries.**
    - **Settings → Preferences** for configuration and the placeholder replacement.
    - **Review (F4)** for the daily review entry point and "today's suggestion" state; F9 consumes it and changes none of its rules.
    - **Progress (F5)** for reading the existing practice-day and review-finished signals when deciding whether a day was missed, without altering totals, streaks or review-activity counts.
    - **Premium (F17)** for the access rule that guards Review, and to keep billing reminders separate from practice reminders.
    - **Accounts and admin account management (F15/F16)** for per-learner ownership and suspended/deleted account states.
    - **Notification infrastructure** (email, and the in-app inbox if that channel is chosen) as the delivery surface, without mixing practice nudges into the billing inbox unless decided.
    - **Scheduled tasks / operations** for the evaluation job and its observability.
    - **Documentation obligations:** if the implementation introduces a channel, environment variable or third-party setup, update `SETUP.md` and `.env.example` in the same change, per project convention.

10. **Non-effects by construction.** The feature needs no changes to session, notebook, collection, review-attempt or Progress data. Reading or acting on a reminder or follow-up changes no study record; the only new data is the learner's reminder preference and delivery/follow-up records (including which missed day was nudged and the message rotation position), plus channel-specific delivery records if the chosen channel needs them.

11. **Observability and operations.** Because delivery happens on a schedule, the evaluation and delivery path should be observable enough to answer "was a reminder or follow-up due, was it sent, did it fail, which missed day did it cover" without inspecting study content, and should fit the existing scheduled-job operations documentation.

---

## Implementation Steps

### Step 1 – Reminder preferences in Settings

**Objective**

Give the learner a working reminder settings card in Settings → Preferences so they can choose whether reminders are on, when they arrive, and on which days — saved to their own account.

**Scope**

- Replace the existing placeholder Daily reminder card with the real preference controls: an on/off switch, a time picker, and day buttons for Monday through Sunday.
- Persist the reminder preference (enabled, time, selected days) per signed-in learner.
- Load saved values when the Preferences screen opens and show clear save feedback consistent with the rest of Settings.
- Keep time/day controls inactive while reminders are off; apply the resolved defaults and validation (including whether an enabled reminder needs at least one selected day).
- Accessible names for the switch, time input and day buttons; keyboard operation; mobile-first layout; dark-mode styling consistent with the existing Preferences cards.
- No delivery behaviour yet; saving settings alone sends nothing.

**Expected Outcome**

The learner can enable reminders, choose a time and multiple weekdays, switch them off, and come back later (or sign in on another device) to see the same saved choices. No other preference or study data changes, and no reminder is sent yet.

**Tests**

- Saving settings on/off state, time and selected days persists after a reload and on a second signed-in session/device.
- Turning reminders off deactivates the time and day controls visibly, and no reminder state remains enabled.
- Time validation rejects malformed or out-of-range times and accepts valid picker values; saving does not partially apply invalid input.
- Enabling reminders with no day selected follows the resolved validation rule (either refused with a clear message, or accepted and stored) and is verified.
- Saving invalid or tampered settings input is rejected with validation errors, not silently stored.
- A signed-in learner can only read and change their own reminder preferences; another learner's settings are unchanged; guests are redirected to sign in.
- Saved reminder preferences persist alongside the existing preferences (theme, reading voice, speed, avatar style) without altering them.
- Accessibility: switch, time input and every day button have accessible names and states; the card is fully keyboard operable; disabled controls are reported as disabled.
- Regression: the Preferences screen still loads and saves existing preferences unchanged; no study data is touched by saving reminder preferences.

---

### Step 2 – Reminder scheduling and delivery

**Objective**

Deliver a reminder when a learner's saved preference says it is due, without duplicates and without sending anything when the preference says no.

**Scope**

- A scheduled evaluation of learner reminder preferences against each learner's local time and enabled weekdays.
- At most one reminder per learner per scheduled time slot on a scheduled day; repeated or retried evaluation cannot duplicate a reminder.
- Skip reminders for learners with reminders off, on unselected days, or with no stored preference.
- Hand the due reminder to a single delivery boundary whose channel is settled from the open questions (email, in-app, or other); record the outcome of each send attempt.
- Skip accounts that are suspended or deleted.
- Handle evaluation failures and delivery failures without silent loss or duplicate reminders; make scheduled runs visible in operational logs.

**Expected Outcome**

With reminders enabled, a learner receives their reminder at the chosen local time on each selected day — once per scheduled slot — and receives nothing on other days or when reminders are off. Failed runs are observable and never turn into duplicate nudges.

**Tests**

- Enabled reminder on a selected day at the chosen time produces exactly one reminder for that learner.
- No reminder is sent on a day that was not selected.
- No reminder is sent when the on/off switch is off, even if a time and days are stored.
- Evaluating the same scheduled slot twice (retry, overlapping run) produces only one reminder for the learner.
- Two learners with different times and day selections each receive their own reminder at their own time and no one else's.
- Boundary times (midnight, the end/start of a day, the Sunday-to-Monday week boundary) are handled correctly.
- A missed evaluation window follows the resolved catch-up/skip policy and never produces a burst of late reminders.
- A suspended or deleted learner receives no reminder.
- Delivery failure is recorded, the reminder is not silently lost within the resolved retry policy, and retries do not create duplicates for the same slot.
- Time-zone and daylight-saving changes follow the chosen local-time policy.
- Saving settings changes (Step 1) take effect for subsequent evaluations according to the resolved timing policy; turning reminders off prevents the next reminder.
- Regression: existing scheduled jobs (such as Premium trial-ending notices) run unchanged and unaffected.

---

### Step 3 – Reminder content, destination and eligibility

**Objective**

Make the reminder a gentle, useful invitation that takes the learner straight into today's daily review, while respecting Premium access and today's review state.

**Scope**

- Reminder content and call to action that invite the learner to start their daily review in the app's calm, encouraging tone.
- A direct action/link from the reminder to the existing daily review entry point (Review Home / today's suggested review).
- Eligibility rules resolved from the open questions: whether reminders apply to all learners or only those with active Premium access, and the behaviour at trial end or subscription expiry; no reminder ever leads to an unexplained locked screen.
- Behaviour for "already reviewed today", "nothing needs review", and an empty daily suggestion as resolved.
- Confirm that acting on a reminder changes no study data or review state by itself — it simply opens the daily review experience.

**Expected Outcome**

A learner who opens their reminder lands on the daily review entry point with a clear path to start today's suggested review. Learners whose access or review state means there is nothing to do get an honest, calm experience — never a locked dead end or a misleading nudge. Billing notices remain untouched.

**Tests**

- Reminder content invites the learner to start the daily review, uses encouraging wording, and includes a working action to the daily review entry point.
- Following the reminder action opens the daily review experience (today's suggested review when one exists) for that learner only.
- Receiving or opening the reminder changes no schedules, marks, statuses, streak, practice days, Progress totals, review-activity counts, sessions or notebooks.
- A learner with active Premium access can start today's review from the reminder destination.
- A learner without active access (free, or trial/subscription ended) experiences the resolved behaviour and never an unexplained locked screen; no Premium-only content is exposed by bypassing the gate.
- Already-reviewed-today and nothing-due states follow the resolved suppression/content rules and are verified.
- Reminder action links are per-learner and cannot expose another learner's data.
- Preview/screen-reader readability of the reminder text and action; contrast meets the app's accessibility expectations.
- Regression: Premium billing notifications (welcome/renewal/payment-failure/trial-ending, pinned alerts and inbox) are unchanged, and practice reminders do not appear in the billing inbox unless explicitly decided.

---

### Step 4 – Lifecycle, reliability and edge-case hardening

**Objective**

Make reminder behaviour predictable across setting changes, account lifecycle events, delivery failures and time changes, and give operators enough visibility to trust it.

**Scope**

- Immediate and next-occurrence behaviour when the learner changes time/days or turns reminders off.
- Suppression for suspended and deleted/purged accounts, and treatment of stored reminder preferences at deletion.
- Time-zone travel and daylight-saving handling per the resolved policy.
- Delivery failure handling: bounded retry or failure recording, one-reminder-per-slot guarantee across retries, and visibility (logs/metrics) of due, sent and failed reminders without exposing study content.
- Any channel configuration, environment variables and third-party setup introduced by the resolved channel, documented in `SETUP.md` and `.env.example` in the same change.
- Clean-up of edge cases found in the scheduled evaluation path (for example overlapping runs, stale preference rows, clock drift).

**Expected Outcome**

Reminder behaviour holds under realistic operational conditions: disabling stops future reminders, preference changes apply consistently, account states are respected, failures are visible without duplicate nudges, and setup requirements are documented.

**Tests**

- Turning reminders off after a reminder was delivered stops all subsequent reminders; turning them back on resumes at the next scheduled slot.
- Changing the time/days mid-day takes effect according to the resolved policy, with no duplicate reminder for an already-sent slot.
- A time-zone change or daylight-saving transition re-evaluates the learner's local time correctly.
- Suspending an account stops reminders; restoring it resumes them; deleting/purging an account leaves no reminders and handles the stored preference per the resolved lifecycle rule.
- A simulated delivery outage records failures, retries within the configured bound, and never creates duplicate reminders for the same slot.
- Concurrent/overlapping evaluation runs for the same slot still produce only one reminder per learner.
- Reminder preference is not leaked or shared between accounts; sign-out/sign-in preserves the learner's own settings.
- Documentation: `SETUP.md` and `.env.example` describe any new channel configuration, local testing and missing-value behaviour.
- Regression: the full existing scheduled-task set and notification behaviour remain unchanged.

---

### Step 5 – Missed practice/review follow-ups with motivational messages

**Objective**

When a learner misses a day's daily practice or review, send them a gentle follow-up reminder that acknowledges the missed day and includes a short motivational message or quote, encouraging them to return without guilt or pressure.

**Scope**

- Detect a missed enabled day using the existing local-day practice and review-finished signals, without writing to study data or changing Progress.
- Schedule at most one follow-up per missed day at the resolved timing (assumed: the learner's next scheduled reminder slot), respecting the on/off switch, selected days, eligibility and account lifecycle.
- Suppress the follow-up when the learner did not miss the day, has already received that missed day's follow-up, or returned before it was due per the resolved rule; combine the follow-up with the ordinary reminder when both share a slot so only one nudge is sent.
- Build a curated, built-in library of short motivational messages/quotes with positive, gentle wording, and select messages in rotation without immediate repeats; no external quote service and no AI.
- Include a clear action to return to daily review/practice, with the same Premium-gating / no-dead-end behaviour as ordinary reminders.
- Confirm that receiving or opening the follow-up changes no schedule, mark, status, streak, practice day, Progress total or review-activity count.

**Expected Outcome**

A learner who misses an enabled day receives a single gentle follow-up with a fresh motivational message/quote and a working route back to practice or review. Learners who kept up see no follow-up, turning reminders off silences both reminder types, consecutive misses do not produce duplicate nudges for the same day, and no study data or Progress number changes.

**Tests**

- Miss an enabled day (no completed practice conversation and no finished daily/Quick review) → one follow-up is delivered at the resolved timing with a motivational message/quote and a working action to daily review/practice.
- Complete qualifying practice or review on the enabled day → no follow-up is sent for that day.
- A saved custom-review attempt alone does not count as qualifying activity and does not clear a missed day.
- Reminders switched off → no follow-up, even with a missed day on record.
- A day that was not selected for reminders is not treated as a miss under the current rules.
- Consecutive missed days produce one follow-up per missed day with no duplicate for the same missed day, subject to the resolved nagging-protection rule.
- Follow-up and ordinary reminder due at the same scheduled time produce one combined reminder, not two.
- Learner practises/reviews after missing the day but before the follow-up → suppressed per the resolved return rule.
- Motivational message selection rotates so consecutive follow-ups do not show the same message immediately; every library entry is valid, short, positive and free of guilt/score language.
- Follow-up action opens the daily review/practice entry point for that learner only; no dead end for ineligible learners (follows the resolved gating behaviour).
- Receiving or opening the follow-up changes no schedules, marks, statuses, streak, practice days, Progress totals, review-activity counts, sessions or notebooks.
- Missed-day detection respects local-day boundaries (late-night practice belongs to the new local day) and time-zone changes.
- Delivery failure does not mark the missed day as nudged twice on retry; failures are recorded and visible.
- Suspended/deleted accounts receive no follow-up; a learner's missed days and follow-ups are private to that learner.
- Accessibility: motivational message and follow-up action are readable with a screen reader and meet contrast expectations in light and dark mode.
- Regression: Progress, Review schedules and the ordinary reminder behaviour are unchanged; the read-only missed-day evaluation has no side effects.

---

### Final Step – QA, Polish & Quality Assurance

**Objective**

Validate the complete F9 feature end to end, confirm quality across correctness, performance, security, accessibility, responsiveness and maintainability, and resolve any remaining rough edges before considering the feature done.

**Scope**

- Functional correctness and end-to-end walkthrough: configure reminders in Settings → Preferences, receive the reminder at the chosen time on a chosen day, open it, arrive at the daily review, start today's suggested review; the off/unselected-day paths; and the missed-day journey where a missed enabled day produces a motivational follow-up that returns the learner to practice or review.
- Motivational content review: every message/quote in the built-in library is approved, encouraging, non-judgmental and appropriate for every learner, and rotation avoids immediate repeats.
- Regression testing of Settings preferences, Review and daily suggestion, Progress, Premium gating, billing notifications and the existing scheduled jobs.
- Performance and speed: scheduled evaluation at realistic learner volume; no slow Settings interactions; reminder delivery does not delay other scheduled jobs; no duplicate work on retries.
- Security and authorization: per-learner scoping of preferences and delivery, authenticated-only settings, CSRF protection on settings saves, input validation, no leaking another learner's data through reminder payloads or links, verification that gating is enforced server-side.
- Accessibility and usability: keyboard-only operation of the settings card and reminder action, screen-reader names/states/announcements, visible focus, sufficient colour contrast in light and dark mode, no motion-only feedback, plain encouraging copy that fits the app's voice.
- UI/UX consistency and visual polish: settings card matches existing Preferences cards and shadcn-vue primitives, spacing and alignment are clean, disabled states are clear, dark mode is complete, save feedback is clear.
- Responsive behaviour: phone, tablet and desktop widths for the settings card and reminder surfaces; no overflow or clipped controls; touch targets are adequate.
- Manual browser testing across supported browsers to confirm real delivery and real settings persistence.
- Error handling and failure scenarios: invalid input, delivery failures, missed scheduled runs, account lifecycle states, time-zone changes.
- Code quality and maintainability: project checks pass (`composer rector`, `vendor/bin/pint --dirty --format agent`, `composer types:check`, the full test suite, and `npm run check` / `npm run types:check` for frontend changes); no dead code or leftover placeholder controls; documentation (`SETUP.md`, operations notes, feature/spec references) reflects the delivered behaviour.

**Tests**

_Manual and automated functional checks_

- End to end: enable reminders, choose a near-future time and today's weekday, receive the reminder at that time, follow its action, and start today's daily review successfully.
- Disabled path: switch off and confirm no reminder arrives at the previously chosen time.
- Unselected-day path: select only specific days and confirm no reminder arrives on other days.
- Duplicate protection: confirm repeated scheduler runs or retries deliver one reminder per scheduled slot.
- Settings round trip across reload and a second signed-in session/device.
- Preference updates take effect per the resolved policy; turning off prevents the next reminder.

_Boundary and exceptional checks_

- Invalid time/day input is rejected clearly; enabling with no day selected follows the resolved rule.
- Already-reviewed-today and nothing-due outcomes follow the resolved behaviour without misleading nudges.
- Free/trial-ended/lapsed learner follows the resolved gating behaviour, with no locked dead end.
- Suspended, deleted and purged accounts receive no reminders; stored preferences follow the lifecycle rule.
- Clock/time-zone/DST change and missed schedule handling follow the resolved policy.
- Delivery outage: failures are visible, bounded retries do not duplicate reminders.

_Missed follow-up and motivational-message checks_

- Miss an enabled day → one follow-up with a motivational message/quote and working action; completing practice or review on the day clears the missed state and produces no follow-up.
- Consecutive misses follow the resolved nagging-protection rule; a follow-up and an ordinary reminder in the same slot arrive as one combined message.
- Return before the follow-up is due suppresses it per the resolved rule; a late-night practice counts for the new local day.
- Missed-day detection and follow-up delivery change no schedules, marks, statuses, streak, practice days, Progress totals or review-activity counts.
- Motivational library: entries are valid, non-repeating in rotation, readable by screen readers, meet light/dark contrast, and contain no guilt, scoring or private learner detail.
- Ineligible, trial-ended, suspended or deleted learners receive no follow-up and never hit a locked dead end.

_Accessibility and responsive checks_

- Full keyboard walkthrough of the settings card and reminder action with visible focus.
- Screen-reader pass confirming names, states and announcements for the switch, time picker, day buttons and save feedback.
- Light/dark contrast check on the settings card, disabled states and reminder surface.
- Phone, tablet and desktop viewport pass with no clipping, overflow or small touch targets.

_Regression, security and performance checks_

- Full automated suite passes (`composer test`), plus frontend `npm run check` and `npm run types:check` for any frontend change.
- Existing Preferences settings (theme, reading voice, speed, avatar style, level) load and save unchanged.
- Review daily suggestion, ratings, schedules and "You've reviewed today"/nothing-due states are unchanged after a reminder is sent and opened.
- Progress numbers, streaks, practice days and review-activity counts are unchanged by reminder or follow-up delivery and opening; missed-day evaluation reads existing signals without writing study data.
- Premium billing notifications (email, inbox, bell, pinned alerts) are unchanged; practice reminders and motivational follow-ups do not appear in the billing inbox unless decided otherwise.
- Authorization checks: guest redirected from settings; one learner cannot read or alter another's reminder preferences or receive their reminder; settings write endpoint is CSRF-protected and validates input.
- Scheduler run with a realistic volume of enrolled learners completes within the existing operational expectations and remains idempotent.
- Documentation review: `SETUP.md`, `.env.example` and operations notes match the delivered channel and scheduled job.
- Code-quality review: Rector, Pint, PHPStan and tests all pass; no leftover placeholder code, duplicated controls or unused settings.
