# Spoken English Practice Companion: Product Spec

## 1. Overview

A web app that helps each signed-in learner **practice spoken English, record practice sessions, collect language from everyday reading and listening, and revisit it until it sticks.**

The learner practices by chatting with an AI tutor and copies the results into the app instead of spreadsheets. They can also create **Notebooks** to save vocabulary, phrases, and grammar notes from books, videos, and other sources without inventing a conversation session. Both paths provide automatically saved material for review.

**Decision for this version:** the **free core** contains **no AI**. Tutor conversations happen elsewhere; the learner copies and pastes their questions, answers, and feedback. Notebook entries are written or pasted by the learner. The app stores, organizes, and helps review that content; it does not generate meanings or grade answers.

A separate, optional **Premium mode** adds a paid tier: AI-assisted practice, credits and billing, with Review, Progress and AI Mode behind it. AI exists **only** inside Premium and every AI call is metered. Everything outside Premium stays manual. A learner's own data export stays available to every learner, with or without Premium, because gating it would conflict with data-portability rights. See [Premium mode](features/feature-F17-Premium.md).

This is a product specification, including the planned [Notebook extension](features/feature-Notebooks.md), not an implementation or test report.

## 2. The Problem

- Practice conversations with an AI tutor are valuable, but they disappear into a long chat history.
- Saving them in spreadsheets is slow, messy, and boring to review.
- Mistakes get repeated because there is no easy way to go back and practice them again.
- New words and phrases are learned once and forgotten.
- Useful language from books or videos needs somewhere to live without recording a fictional session.
- The same word can have different meanings in different contexts; combining every occurrence into one item can replace the meaning the learner intended to practise.
- Some learners want AI help to generate practice material and fill feedback faster, but AI and hosting have a real cost that the free app cannot fund. A paid tier has to be honest about that cost and easy to understand.

## 3. Who It Is For

Any learner who wants to improve spoken English and is comfortable practicing on their own. The app is hosted for multiple people: each learner signs in and sees only their own material. Sharing one learner's material with another person remains out of scope.

The free app serves learners who want to record and review their own material without AI. **Premium** serves learners who also want AI-assisted practice and deeper review and progress tools, and who are willing to pay for the AI cost behind them.

## 4. Goals

1. Make it effortless to **record** a practice session or save language in a notebook.
2. Keep everything **organized and searchable**, including notebook entry content.
3. Make **re-practicing** easy and enjoyable, without mixing meanings across notebook and session sources.
4. Help the learner **see progress** over time and stay motivated, while distinguishing collected material from actual practice.
5. Offer an optional **Premium** tier that funds AI-assisted practice without changing or breaking the free manual path.
6. Make cost, credits and billing **honest and observable**: the learner sees credits and bills, the operator sees income, AI cost and margin.

**Not goals (for the free first version):**

- Replacing the AI tutor in the free app. The app is the learner's notebook and revision coach; the live conversation with the tutor happens elsewhere.
- Automatic AI in the **free** core. Everything in the free app is written or pasted by the learner. AI exists only inside Premium ([F17](features/feature-F17-Premium.md)).
- Tax/VAT handling, multiple currencies, annual plans, coupons and UI refunds in the first Premium version.

## 5. How Practice Works Today (the flow we are preserving)

1. The learner and the tutor pick a **topic** and start talking.
2. The tutor asks a **question**.
3. The learner **answers** it.
4. The tutor gives **feedback**:
    - the **mistakes** the learner made, with corrections
    - **new words** and **phrases** worth learning
    - **grammar points** to remember
    - a **more natural version** of the learner's answer
5. The conversation continues with the next question.

The app captures all of this, step by step, in a clean and structured way. Finished sessions that are not archived feed Collections and Review; the existing session grouping rules remain unchanged.

### Language from outside conversations

The learner can instead create a **Notebook** with a name, one shared topic (General by default), and an optional rich-text description. After creation, one autosaving board provides Vocabulary, Phrases, and Grammar notes, without questions, answers, mistakes, natural versions, or a session finish step.

Saved notebook items feed Collections and, when eligible, daily/Quick Review. Each notebook is its own word/phrase scope: its “bank” stays separate from a session's “bank” and another notebook's “bank”. Comma-separated meanings in one word's meaning field remain one item; grammar notes are individual items. Stars, statuses, personal notes, and daily-review schedules are shared only for that scoped item.

The explicit **Create review and practise** action creates a new saved custom review and marks it Finished as the learner's readiness choice. It requires 1–50 distinct selected items and at least one eligible item; above 50 the learner selects a smaller set, and above the recommended 20 the existing warning applies. Later notebook additions do not join that review automatically. Included source edits affect future attempts, while started attempts keep snapshots.

### When Premium is on

Premium does not change the free flow above. It adds an opt-in path behind an active subscription or trial:

- **AI Mode.** The learner can ask for topic suggestions, then run an AI role-play in a modal. Each generated question is locked as it lands on its card, spoken by an avatar with word-by-word highlighting, and answered by typing or speaking in either the modal or the card's synced answer field. The AI fills that question's feedback fields, including overall feedback, from Finish Conversation or a card's Generate Feedback button; existing feedback is only replaced after a warning that it uses extra credit. AI-written question and feedback fields stay locked until the learner explicitly unlocks them with a warning, while the answer remains editable. Audio never leaves the browser; only text is stored.
- **Reviews and Progress** are available only while premium access is active. When access ends, those screens lock calmly and the free recording, notebook, Library and Collections experience stays. **Data export is not locked**: a learner can always export their own data, with or without Premium, because gating it would conflict with data-portability rights.
- **Credits** fund AI calls. Plan credits do not roll over, top-up credits expire at the end of the period, and the learner sees their balance and history in credits. At zero credits, only AI features stop; everything else keeps working while the subscription or trial is active.

The free app never depends on Premium to work. A learner who never subscribes keeps the complete copy/paste practice and notebook experience.

## 6. Key Screens

| Screen                  | Purpose                                                                                                                                                                                                                                                     |
| ----------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Home / Dashboard**    | Recent sessions and quick "Start new session" stay free. Today's review suggestion, the session-based streak and the daily activity chart are Premium.                                                                                                      |
| **New Session**         | Choose a topic and record questions, answers, and feedback. Premium adds an optional AI Mode that suggests topics and auto-fills.                                                                                                                           |
| **Session Detail**      | Read back one full session in a clear, easy-to-scan layout.                                                                                                                                                                                                 |
| **Library**             | Browse and search past sessions only.                                                                                                                                                                                                                       |
| **Notebooks**           | Create, search, and filter named notebooks by their shared topics and content.                                                                                                                                                                              |
| **Notebook**            | Edit name, topic, rich description, and one autosaving entry board; create a review or delete with an impact warning.                                                                                                                                       |
| **Collections**         | Combined study index with All/Sessions/Notebooks, notebook and topic filters, scoped marks, and source-specific panels.                                                                                                                                     |
| **Review**              | Daily and Quick review exercises using eligible content from both sources. **Premium.**                                                                                                                                                                     |
| **Custom reviews**      | Saved practice sets with fixed membership, repeatable attempts, and snapshot history.                                                                                                                                                                       |
| **Progress**            | Session-derived totals and streaks; a separate daily/Quick review-activity area counting items practised, review days, and reviews finished. **Premium.**                                                                                                   |
| **Settings**            | Account, security, preferences, import, export, and Premium billing and credit history (whole-database backup for admins only).                                                                                                                             |
| **Sign in / Join**      | Register, verify email, sign in with password or Google, and recover a password.                                                                                                                                                                            |
| **Account & security**  | Profile and email, password, active sessions, connected accounts, two-factor authentication, and account deletion.                                                                                                                                          |
| **Plans & upgrade**     | Compare the active plans, managed by an admin; start the card-free trial; upgrade, downgrade or cancel; accept the agreement. Hidden entirely while no plan is active. **Premium.**                                                                         |
| **Billing & credits**   | Invoices, top-ups, plan changes, credit grants, usage by feature, expiry and balance — shown in credits. **Premium.**                                                                                                                                       |
| **Notifications**       | The billing inbox at `/notifications`: every trial, payment, subscription and plan-change notice the account received, newest first and filterable by severity, with a bell preview on every screen and pinned alerts for anything that must not be missed. |
| **AI Mode**             | Suggest a topic, run an AI role-play with a speaking avatar, answer by typing or speaking, and auto-fill feedback. **Premium only.**                                                                                                                        |
| **Admin · Overview**    | The admin landing page at `/admin`: finance pulse, attention queue, recent activity and shortcuts to every admin screen. Metadata only. **Admin only.**                                                                                                     |
| **Admin · Accounts**    | Find an account and change its role, lock or unlock it, and clear what stops a learner signing in — never their study content.                                                                                                                              |
| **Admin · Finance**     | Income, outcome, profit, margin, credit health, risk list, reconciliation and CSV export. **Admin only.**                                                                                                                                                   |
| **Admin · Subscribers** | A read-only billing directory of who is subscribed — status, plan, dates, duration, net income, credit balance and a transaction timeline, from local data only. Never study content. **Admin only.**                                                       |
| **Admin · AI settings** | Choose the model per feature, set max_tokens, edit rates, review the daily pricing sync and set the default avatar. **Admin only.**                                                                                                                         |
| **Admin · Plans**       | Create and edit subscription plans, reorder common-benefit and plan feature lists, activate/deactivate, delete — with active-subscription and seven-day-window guards. **Admin only.**                                                                      |
| **Admin · Audit log**   | Filter the append-only audit log by actor, action, subject and date. **Admin only.**                                                                                                                                                                        |

## 7. Experience Principles

- **Simple first.** A learner should be able to record a session in a couple of minutes.
- **Calm and encouraging.** Mistakes are shown as learning opportunities, never as failures.
- **Quick to use on any device.** Phone, tablet, or computer, since practice can happen anywhere.
- **Distraction-free.** Clean layout, readable text, no clutter.
- **Rewarding.** Small wins such as streaks and progress summaries keep the learner coming back.
- **Optional, not forced.** AI is a paid extra. The free app stays complete and calm, and no one is pushed into Premium to keep practising.
- **Honest about money.** Credits, limits, the trial and every bill are shown plainly. The learner is never surprised by a charge or by a locked screen.
- **Private by default.** Every account sees and changes only its own sessions, notebooks, reviews and progress. An admin is a learner here: the admin role opens account status and sign-in help, never anyone's study material.

## 8. Example User Journeys

### From a conversation to daily review (Premium)

This journey assumes Premium is active. A free learner can still record, browse and collect; Review and Progress are Premium.

1. The learner finishes a practice chat about "Ordering at a restaurant."
2. They create a session with that topic and enter the questions, answers, and tutor feedback.
3. As each question gains an answer and a natural version, its conversation counts towards the learner's practice days and streak, even before the session is finished. They mark the session finished: its items enter Collections, and its content and session count join Progress.
4. The next morning, Home suggests a five-minute review of eligible items, including words and mistakes from the session.
5. They complete it and rate the items; difficult items return sooner. Reviewing itself does not extend the session-based streak.
6. Home's Daily activity chart shows the conversation and the finished review on their respective days, so the month's practice adds up without changing the streak.
7. Later summaries help them see which material is becoming easier, without automatically changing their Learned labels.

### From reading to notebook practice

Creating and editing notebooks, and browsing Collections, is free. The review steps at the end require Premium.

1. While reading, the learner creates Nature reading, chooses a shared topic, and writes a formatted chapter description.
2. They add vocabulary, phrases, and grammar notes to its one autosaving board. One word can have comma-separated meanings in its meaning field and still counts as one item.
3. In Collections, they choose Notebooks and Nature reading. The notebook's “bank” appears separately from the session word, with its own meaning and marks.
4. They choose **Create review and practise**. A set over 50 items opens selection; a valid set with at least one eligible item can start, after the size warning above 20 where needed.
5. A later word added to the notebook appears in Collections and can feed daily Review, but does not join the saved custom review automatically.
6. Editing an included meaning affects future custom attempts, not the snapshots of attempts already started. Custom attempts stay separate from daily schedules and Progress.

### From a trial to AI practice (Premium)

1. A learner who wants help generating practice reads the plans, sees what a credit buys, and starts the **7-day, card-free trial** with 250 credits.
2. In New Session, they open **AI Mode**, ask for topic suggestions, and pick one.
3. The avatar asks the first question and highlights each word as it speaks. The learner answers by speaking; the browser turns it into text without sending audio anywhere.
4. The AI fills that question's feedback fields. The fields lock; when the learner wants to change one, they unlock it and see the warning.
5. They finish the session as usual. The AI calls have drawn credits, and their credit history shows what each feature used.
6. When the trial ends without a subscription, AI, Review, Progress and Export lock. Their sessions and notebooks are untouched, and they can subscribe or keep using the free app.

### A free learner's day

1. The learner records a session by copy and paste, adds notebook entries, and browses Collections.
2. Home still shows recent sessions and the quick-start button; the streak and activity chart are Premium.
3. They open Progress or Review and see a calm Premium explanation with a link to the plans. Export still works, so nothing they saved is trapped.

## 9. Success Measures

The app is successful if the learner:

- Records sessions regularly and captures useful language in notebooks without unnecessary form-filling.
- Practices review several times a week.
- Repeats the same mistakes less often over time.
- Remembers more of the new words and phrases they have learned.
- Finds copy and paste fast enough that recording a session takes only a few minutes.
- Stops needing spreadsheets.

The **Premium** tier is healthy if, in addition:

- The learner can understand what a credit buys **before** subscribing, and the trial ends without a surprise.
- Trial-to-paid conversion and involuntary churn are measured, not guessed.
- Paid AI usage stays within each plan's spend, and the margin target holds after Stripe fees.
- No learner meets an unexplained charge, a silently exhausted balance, or a locked screen with no way forward.

## 10. Decisions Made

- Session feedback is entered by **manual copy and paste**; notebook content is written or pasted. **No AI is built into the free core.** AI exists only inside **Premium**, through the metered `AiGateway` ([F17](features/feature-F17-Premium.md)).
- The app supports **multiple learners**. Each account is private: every screen, list, export and write is scoped to the signed-in learner, and a guessed address never reaches another learner's data.
- Accounts sign in with email and password or Google. Email verification is required, and password recovery, session management, connected accounts and optional TOTP two-factor authentication live in Settings. A requested deletion locks the account at once and gives 7 days to restore it before a scheduled purge. Security notices cover sensitive changes and sign-ins from new devices.
- The **whole-database backup remains an admin-only capability** because it contains every account. Learners use the per-learner export defined by [F7](features/feature-F7-Export%20and%20backup.md), which stays available to every learner regardless of subscription (see the data-portability decision below).
- Admins can **manage accounts** — find them, change a role, suspend and reinstate, send a reset link, verify an address, and clear sessions or two-factor authentication for a learner who is locked out. Each change notifies that account. The admin surface reads identity and status only: it never browses, exports or edits another learner's study data, and there is no impersonation. See [F16](features/feature-Admin%20account%20management.md).
- Longer text boxes, including notebook descriptions and grammar notes, use the shared **simple rich text editor** with server-side sanitisation and plain-text search projections.
- **Notebooks** are named editable containers, distinct from **Collections**, the combined study index. The Library remains session-only.
- Notebooks and sessions share topics. Renaming a topic affects all its references; deleting one requires no notebook or session references, including empty notebooks and unfinished/archived sessions. Source deletion does not automatically delete its topic.
- Notebook word/phrase identities and marks stay scoped to their notebook. Several comma-separated meanings remain one item; identical grammar notes remain separate items.
- Notebooks use hard deletion with an impact preview and explicit acknowledgement, never archiving. Other scopes are unaffected, the deleted items' marks, review schedules and suggestion declines are removed with them, and existing custom-attempt snapshots survive source deletion.
- Saved custom-review membership does not track later notebook additions. The 50-item limit counts every held scoped item, including ineligible items; a started attempt uses eligible members and preserves its snapshot.
- Daily/Quick notebook practice counts in the separate review-activity area under the agreed measures. Merely collecting entries does not prove learning or create finished sessions. Session-derived totals, practice days, and streaks keep their existing definitions, and deleting a source never lowers review activity.
- Home shows a **current-month daily activity chart**: conversations completed and reviews finished per local day, with previous/next month and a month picker. It reads the same completion moment and finished-sitting rule as Progress, never counts saved custom attempts, offers no future months or date range, and changes no Progress number. This chart is **Premium**, with Progress. Free learners keep recent sessions and the quick-start button on Home, but not the streak or the chart.
- Saved custom-review activity does not change marks, daily schedules, daily/Quick result totals, streaks, or Progress. Its finished attempts appear in recent results only as read-only history, alongside daily and Quick sittings.
- Notebooks are included in [F7's all-data export/backup](feature-F7-Export%20and%20backup.md), carrying their metadata, shared-topic references, entries, scoped identities, marks, review schedules and suggestion declines; a session-only export must say what it includes.
- Notebook **review candidates are grouped and paged in the database**, 50 per page, so the selection screen stays responsive as a notebook grows; the page size never limits selection and is independent of the 20/50 review rules.
- **Premium exists** as an optional paid tier with four parts: payment management, usage management, premium features, and audit/income/outcome. The free app keeps recording, notebooks, Library and Collections.
- **Plans:** admin-managed database records, not configuration. Starter $5 for 500 credits, Plus $12 for 1,500, Pro $25 for 4,000 are the seeded initial set — created **deactivated** by migration, with ordered feature lists and a common-benefits list. A credit is worth $0.01, $0.008 and $0.00625 respectively. Premium is offered only while at least one plan is active; a plan with active subscribers is editable only outside a seven-day renewal window and can be deleted or deactivated only with no active subscriptions, per the auto-renewal compliance rules in [F17](features/feature-F17-Premium.md). A top-up is $1 for 75 credits, offered only at the plan limit and expiring at period end. Plan credits do not roll over.
- **Trial:** 7 days, card-free, once per account, 250 credits at the Starter rate, expiring when the trial ends. Subscribing early ends it and forfeits the remaining trial credits. Premium access is `subscribed('default') || onGenericTrial()`.
- **Gating:** Review, Progress and AI Mode are Premium. AI Mode is Premium-only, and the free core stays manual and AI-free. **The learner's Data Export is not gated**: it stays available to every learner, because gating it would conflict with data-portability rights. Because the app is **not yet in production**, there are no existing free learners to migrate, notify or grandfather; Premium gating applies from launch.
- **Home for free learners:** recent sessions and the quick-start button stay free; the session-based streak, today's review suggestion and the daily activity chart are Premium.
- **Subscription rules:** one per user; upgrades are immediate and prorated with the credit difference granted at once; downgrades apply at renewal; cancel anytime with no refund and access until the period ends. Reminders cover renewal, payment failure and a day-5 trial-ending notice.
- **Credits:** an append-only ledger, with trial/plan grants drawn before top-ups, earliest expiry first. Cost is `ai_charge + 60% platform charge` (configurable), converted to credits by the plan's credit value. Overshoot is allowed, the true cost is recorded, and the displayed balance clamps at 0. `max_tokens` bounds every call, and only AI locks at zero credits.
- **AI:** every paid call passes through one `AiGateway` that checks the balance, calls the provider, records usage and deducts credits. No feature calls the AI SDK directly. Model choice is admin-configurable per feature, with historical rates in `ai_models` and a daily `ai:sync-pricing` job that never silently overwrites a rate.
- **AI Mode:** topic suggestion plus an AI role-play modal; each question is generated without repeats, locked immediately, spoken by an avatar with word highlighting, and answered by typing or speaking with the modal and card answers kept in sync. The AI auto-fills structured feedback, including overall feedback, from Finish Conversation or a card's Generate Feedback button, warning before replacing existing feedback. AI-written question and feedback fields stay locked until an explicit unlock warning, while the answer remains editable. Audio stays in the browser; only text is stored.
- **Avatar stack:** TalkingHead (MIT, Three.js) with **swappable GLB avatars carrying a recorded licence (CC0 or CC-BY preferred; each GLB is verified before it ships)**. Two CC0 styles ship — a human and a full-body anime character — and the learner chooses between them, with an admin setting the style an account without a choice starts from. Browser `speechSynthesis` with a timing fallback; in-browser Whisper via `transformers.js`. The avatar path is prototyped before AI Mode depends on it.
- **Agreement and card data:** the agreement is accepted before trial and checkout and stores version and IP. Card data stays in Stripe Elements or Checkout, including 3-D Secure.
- **Reporting:** subscription revenue is **accrued across its billing period**; AI cost and Stripe fees are recorded when incurred. Payment amounts and nightly statements use integer USD cents. The Finance dashboard shows AI cost at recorded decimal precision where usage is retained, including today's usage on refresh. Trial AI cost is included in outcome and reduces net profit. Stripe webhooks are idempotent, credits are granted on `invoice.paid`, and a daily job reconciles against Stripe balance transactions.
- **Audit and access:** roles stay **Learner and Admin** (no auditor role now). **Retention is a configurable setting whose default is 7 years**; the operator can change it without a code change. The audit log is append-only, enforced by code and restricted database privileges; hash chaining is deferred. Deleting a user anonymizes the link and keeps the financial rows.
- **User-facing billing:** learners see invoices, top-ups, plan changes, credit grants, usage by feature, expiry and balance, **in credits only** — never the platform-charge split.
- **Billing notifications:** every billing event in [F17](features/feature-F17-Premium.md) is sent by email **and** stored as an in-app notice on Laravel's `notifications` table through one `BillingNotice` class, so the inbox and the email always say the same thing. Notices carry a **severity** (success, warning, error) that drives both the styling and the filters. The learner gets a **bell** with an unread tally and a six-row preview, plus a filterable inbox at `/notifications` that keeps every notice as history rather than deleting it. A small alert-flagged set — a failed payment, a plan the learner is subscribed to changing, and a price change that could not sync — is **pinned above every screen** until acknowledged, with repeats of the same condition collapsed into one banner. Plan-change notices tell subscribers that the change applies from their next renewal.
- **Subscribers directory:** admins get a read-only, policy-protected `/admin/subscribers` page built from local data only — no live Stripe calls. It defaults to **current subscribers** (trialing, active or in grace) with status, plan, search, period, duration and triage filters in the URL, summary cards, a per-subscriber detail timeline and a CSV export. It shows **billing and identity fields only** — never study content, never impersonation. Per-subscriber **net income** is linked subscription and top-up income minus refunds and disputes; unlinked transactions are excluded, not guessed. Views and exports are audited with the applied filters. See [F17](features/feature-F17-Premium.md).
- **Admin overview:** the admin area's landing page at `/admin` is an overview dashboard — a finance pulse (MRR, active subscribers, trials running, income and net profit for the last 30 days), an attention queue (past-due and grace-period subscribers, net-negative subscribers, negative-margin accounts, and the live outstanding credit balance), recent change events plus the newest accounts, and shortcuts to every admin screen. The Accounts list moves to `/admin/accounts` with its route name unchanged, and admin links sit in an **Admin** group in the sidebar and mobile More sheet. The overview is gated and audited like the finance screens, reads identity, billing and audit metadata only (never study content), and its activity feed leaves out read-only report-view rows while the Audit log keeps them. See [F18](features/feature-F18-Admin%20overview%20dashboard.md).

## 11. Open Questions

1. How is the tutor's reply usually formatted? If it is consistent (for example, always the same headings), the paste boxes can mirror it exactly and save the learner effort.
2. How important is recording and replaying the learner's own voice in the first version?
3. Which matters more at launch: strong review exercises or detailed progress reports?
4. Should the app work without an internet connection?
5. If the learner pastes raw markdown symbols as plain text, should the app convert them into formatting?
6. **Tax/VAT:** how is it handled before selling in a real jurisdiction, and is Stripe Tax the right tool?
7. **Plan-change compliance:** what notice period and consent flow do the actual selling jurisdictions require for a plan price or name change? The delivery path exists — the subscriber gets the email and the pinned alert from [F17's](features/feature-F17-Premium.md) notification set — so what remains open is whether the seven-day floor is enough notice and whether an explicit consent step is needed.
