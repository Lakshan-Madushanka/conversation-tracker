# Premium mode

## Summary

Premium mode adds an optional, paid tier to the app. The free app stays exactly as it is: the learner copies and pastes tutor chats and writes notebook entries by hand. Premium adds four parts:

1. **Payment management** — admin-managed subscription plans, a card-free trial, Stripe subscriptions through `laravel/cashier`, the user agreement, idempotent webhooks, and a **billing notification centre** that emails every billing event and keeps it in a filterable inbox.
2. **Usage management** — a credit ledger, an `AiGateway` that every AI call must pass through, per-feature model settings, and a daily pricing sync.
3. **Premium features** — Review and exercises, Progress, and **AI Mode** (topic suggestion, AI role-play, and session auto-filling). The learner's own Data Export stays free for data-portability reasons and is not part of this tier.
4. **Audit, income and outcome** — an append-only audit log, financial transactions, daily aggregates, reconciliation, and an admin reporting area that includes a **Subscribers directory**: who is subscribed, on what plan, for how long, and what each has netted.

Two boundaries keep the product honest:

- **AI exists only inside Premium.** The free core never calls an AI provider. No feature outside Premium may call the Laravel AI SDK directly; every paid AI call goes through one `AiGateway` that checks the balance, records the true cost, and deducts credits.
- **Money is shown in credits.** A learner sees their credit balance and credit history, never the internal AI-cost + platform-charge split. The admin side sees the full margin.

**Status:** implemented through Phase 10, verified by the automated suite. Phases 1–10 are built, and the gating, webhook, ledger, finance, audit, directory and notification behaviour recorded here is exercised through the routes a learner and an admin use; the evidence is in [the Premium quality report](../quality-reports/quality-report-premium-mode.md). Live Stripe credentials and the physical-device (phone checkout, real TTS voices, on-device Whisper) sign-offs remain open and are named there, along with the phone-width light/dark pass over the bell, inbox and pinned alerts. This document changes access to [F4 Review](feature-F4-Review%20and%20re-practice.md) and [F5 Progress](feature-F5-Progress%20and%20motivation.md), which were previously free. [F7 Export](feature-F7-Export%20and%20backup.md) stays available to every learner; only the admin whole-database backup is restricted. The app is **not yet in production**, so the gates apply from launch with no existing learners to migrate or grandfather.

### Decisions

- **Plans and prices.** Starter at **$5/month for 500 credits**, Plus at **$12/month for 1,500 credits**, Pro at **$25/month for 4,000 credits**. A credit is worth **$0.01**, **$0.008** and **$0.00625** respectively. These are the initial set: plans are database records an admin manages (see _Subscription plan management (admin)_ below), seeded by migration with these values, not configuration. Prices are stored as integer cents and credit values as decimal strings so a plan can be tuned without a code change.
- **Admin-managed plans.** An admin creates, updates, activates/deactivates and deletes plans from an admin screen; each plan carries a name, label, price, monthly credits, credit value, description, an ordered plan-feature list, and an app-managed Stripe product and current monthly USD price (with every past price kept linked), and the app keeps one ordered common-benefits list shown on every plan. The starter set (Starter, Plus, Pro) is seeded **deactivated** by migration. Premium is offered only while **at least one plan is active**; with none, the learner-side purchase path is hidden and only the admin sees plan management. A plan with active subscribers is editable only outside a **seven-day renewal window**, and price/name changes are bound by the auto-renewal compliance rules recorded in that section.
- **Top-ups and rollover.** A top-up costs **$1 for 75 credits** and is offered only when the plan's credit limit is hit. Top-up credits expire at the end of the current billing period. Plan credits do **not** roll over; unused plan credits are lost at renewal.
- **Card-free trial.** Seven days, once per account, with a fixed **250 credits** valued at the Starter rate and expiring when the trial ends. It uses Cashier's generic trial (`trial_ends_at`, `onGenericTrial()`), so no Stripe subscription exists until the learner picks a plan. A verified email, a disposable-email blocklist and rate limiting guard it. Subscribing during the trial ends it immediately and forfeits the remaining trial credits; there is no second trial.
- **Premium access** is `subscribed('default') || onGenericTrial()`. When a trial ends without a subscription, Review, Progress, AI Mode and the Home streak lock; non-premium features stay available.
- **Data export is never gated.** A learner's own export stays available with or without Premium, because gating it would conflict with data-portability rights. Only Review, Progress and AI Mode sit behind Premium.
- **Free learners keep recent sessions on Home**, plus the quick-start button; the session-based streak, today's review suggestion and the daily activity chart are Premium.
- **No production migration.** The app is not yet in production, so there are no existing free learners to notify, grandfather or backfill. Premium gating ships from launch.
- **One subscription per user**, enforced server-side before creation and by a unique constraint where the database allows it.
- **Upgrade** is immediate and prorated through Cashier's `swap()`, with the prorated credit difference granted immediately. **Downgrade** takes effect at the next renewal; the learner keeps the higher plan's credits until then, implemented with a `pending_plan` column applied at renewal (or Stripe Subscription Schedules). **Cancel** is allowed at any time with no refund; access continues until the period ends.
- **Reminders.** Renewal (`invoice.upcoming`), payment failure (`invoice.payment_failed`) and a **trial-ending notice on day 5**.
- **Billing notices are emailed and kept in the app.** One `BillingNotice` carries each event through `mail` and `database` from a single content builder, so the inbox shows what the email said. Each notice has a **severity** (success, warning, error) that drives its styling and the inbox filters; a small **alert-flagged** subset is also pinned above every screen until acknowledged. See _Billing notifications_ below.
- **Agreement.** A user agreement is shown and accepted before the trial and before checkout. Acceptance stores `user_id`, `agreement_version`, `accepted_at` and `ip_address`.
- **Card data never touches the app.** Card entry and 3-D Secure run in Stripe Elements or Stripe Checkout at subscription time only. The agreement checkbox is validated on both client and server.
- **Webhooks are idempotent.** Processed Stripe event IDs are stored. Monthly credits are granted and old ones expired on `invoice.paid`, never on a local timer.
- **Credit ledger, not a balance column.** Credits have different dollar values per source, so usage draws from **trial or plan grants first, then top-up grants, earliest expiry first**. The balance is the sum of `credits_remaining` across non-expired grants.
- **Overshoot is allowed.** A call that begins with credits may finish; the true cost is recorded in `usage` and the displayed balance is clamped at 0. `max_tokens` from `feature_ai_settings` bounds the spend.
- **Platform charge is 60% of the AI charge**, configurable in `config/billing.php`. `total_charge = ai_charge + platform_charge`; `credits_used = total_charge / credit_value`.
- **Reporting is hybrid.** Subscription revenue is **accrued across its billing period**; AI cost and Stripe fees are recorded **when incurred**. This gives a truthful daily and monthly margin while still reconciling against Stripe cash movements.
- **Users see credits only**, not the `platform_charge` split.
- **Retention is configurable; the default is 7 years.** Financial and audit records are kept for the configured period. The period is a setting that can be changed without a code change, and the default should be confirmed against local law.
- **The audit log is append-only and built on `spatie/laravel-activitylog`.** The package records each event with a subject, a causer, a stable `event`, old/new `attribute_changes` and extra `properties`; `App\Models\AuditLog` binds it to the existing `audit_logs` table and adds the `actor_type` (`user`, `admin`, `system`, `stripe`) the package cannot express. `RecordAudit` stays the only writer. Model events and a guarded query builder refuse update and delete, and the database user should have no `UPDATE`/`DELETE` rights on the table. The package's `activitylog:clean` command is never scheduled; retention is declared by `billing.retention_years` and pruning remains a deliberate future operation. Hash chaining is deferred to a later hardening step unless a compliance rule demands it.
- **Roles stay Learner and Admin.** No `auditor` role and no billing role are added now. The finance and audit screens are admin-only and read-protected by policies.
- **Admin UI is hand-built in Inertia**, reusing the existing shadcn-vue, mobile-first, dark-mode and accessibility patterns.
- **A Subscribers directory (admin) joins the reporting area.** A read-only `/admin/subscribers` page defaults to **current subscribers** (on the generic trial, or holding an `active`, `trialing` or grace-period subscription) with a status filter back through ended ones and full history. Rows are built from local tables only — Cashier subscriptions, the user's trial and `pending_plan` fields, `subscription_plans`, `credit_grants`, `usage`, `financial_transactions` — never from live Stripe calls. It shows **billing and identity fields only**: status, plan, dates, duration, per-subscriber net income, credit balance and a transaction timeline; no study content, no impersonation. Net income is linked subscription/top-up income minus refunds and disputes; unlinked transactions are excluded, never guessed.
- **Avatar stack is swappable.** The avatar is a swappable asset shipped with a recorded licence; **CC0 or CC-BY preferred**, and each GLB's licence is verified before it is added. Two styles ship — `human` and a full-body `anime` — so a learner's pick and the admin's installation default are both stored. TalkingHead (MIT, Three.js), the Web Speech API and in-browser Whisper are the other pieces.

### Assumptions and resolved points

This section records the remaining assumptions and the decisions taken while they were open. The decisions below are settled; the tax and Stripe items are still to confirm.

- **Tax/VAT is out of scope for this version.** It is the first thing to decide before selling in a real jurisdiction; Stripe Tax may matter.
- **Data export is not gated (decided).** Gating a learner's own export would conflict with a data-portability right, so the per-learner export in [F7](feature-F7-Export%20and%20backup.md) stays available to every learner, with or without Premium. Confirm the exact form it must take in the target jurisdiction.
- **Free learners lose Review and Progress.** They keep recording, notebooks, Library, Collections, export, recent sessions and the quick-start button on Home; the streak and activity chart are Premium. The app is not yet in production, so there are no existing free learners to notify or grandfather; the gates apply from launch.
- **Retention is configurable; the default is 7 years.** It is a setting, not a hard-coded value; confirm the default with local law and change it without a code change.
- **The Stripe webhook endpoint** still has to be created in the Stripe dashboard; the app creates, updates and archives plan products and prices itself, using optional legacy `STRIPE_PRICE_*` values only as initial pointers when reusing existing prices.
- **The seven-day edit window is a compliance floor, not a clearance (assumed).** US and EU/UK auto-renewal rules typically expect longer notice and, for material changes, explicit consent. The subscriber notice itself now exists (see _Billing notifications_); what remains open is the required **period** and whether an explicit consent step is needed for a price increase.
- **The avatar GLBs and their licences are settled (decided).** Both ship as CC0: the MPFB example avatar published with TalkingHead for `human`, and a VRoid Studio alpha sample model — released into the public domain by the VRoid Project and converted with Blender, the Blender VRM extension and TalkingHead's own scripts — for `anime`. Each provenance, and the tool that touched it, is recorded in `public/models/avatar/LICENSE.txt`. Conversion tooling is a build-time concern only: nothing beyond the GLB is needed on a server.

### Dependencies

- `laravel/cashier` for Stripe subscriptions, invoices and generic trials.
- `laravel/ai` (Laravel AI SDK) with Gemini and OpenAI providers, called only through `AiGateway`.
- `spatie/laravel-activitylog` (v5) for the append-only audit trail: event logging, subject/causer morphs, old/new attribute changes, per-channel logs and a customisable activity model.
- The existing authenticated, email-verified learner from [Multi-user authentication and accounts](feature-Multi-user%20authentication%20and%20accounts.md).
- The existing admin area and policies from [Admin account management](feature-Admin%20account%20management.md).
- The existing Inertia 3 + Vue 3 + shadcn-vue, mobile-first, dark-mode and accessibility conventions, and Wayfinder for typed route helpers.
- The application scheduler, queue and a private webhook endpoint.
- The existing study features whose access this mode changes: [Review](feature-F4-Review%20and%20re-practice.md) and [Progress](feature-F5-Progress%20and%20motivation.md). [Export](feature-F7-Export%20and%20backup.md) stays free for portability, and the admin backup stays admin-only.
- The AI Mode client stack: TalkingHead, Three.js, the Web Speech API and `transformers.js` with an English Whisper model in a Web Worker.

## Goals

- Offer an honest, optional paid tier without making the free app feel broken or second-class.
- Fund AI-assisted practice with a credit model that stays correct as provider prices change.
- Keep every AI call metered, bounded and attributable to a learner, a feature and a model.
- Give the operator a clear, auditable picture of income, AI cost, margin and credit health.
- Keep billing, trials and credits calm and legible for the learner on any device.

## Requirements

### Plans, subscription and premium access

The rows below are the initial plan set, seeded deactivated by migration and then managed by an admin as described in the next section. A learner only ever sees **active** plans.

| Plan    | Price/month | Credits/month | Credit value | Maximum spend |
| ------- | ----------- | ------------- | ------------ | ------------- |
| Starter | $5          | 500           | $0.01        | $5.00         |
| Plus    | $12         | 1,500         | $0.008       | $12.00        |
| Pro     | $25         | 4,000         | $0.00625     | $25.00        |

1. The learner can see the active plans with their price, monthly credits and a plain-language estimate of what those credits buy ("≈ N role-play questions and ≈ N topic suggestions per month"). Estimates are computed from average tokens per feature, current `ai_models` rates, the platform charge and the credit value, so they stay accurate when prices change.
2. The learner can start a subscription through Stripe Checkout or Stripe Elements, including 3-D Secure. The app never receives raw card data.
3. A learner can hold at most one active subscription. The server checks before creating one, and the database enforces it where it can.
4. Premium access is granted only while the learner is subscribed (`subscribed('default')`) or on the generic trial.
5. An upgrade is prorated, takes effect immediately, and grants the prorated credit difference immediately. A downgrade is scheduled for the next renewal; the higher plan's credits remain until then. Cancelling keeps access until the period ends, with no refund.
6. Premium features and AI are refused when access has ended; non-premium features continue to work.

### Subscription plan management (admin)

Subscription plans are admin-managed data, not configuration. `config/billing.php` keeps only the global rules — trial, top-up, platform charge, pricing sync, retention — while the plan catalogue lives in `subscription_plans` and `plan_features`.

**The plan record.** Each plan has:

- a stable `name` used as the card title and the internal identifier (e.g. `Starter`),
- a marketing `label` shown alongside it (e.g. "Getting started"),
- a monthly price in integer cents, rendered as `$5.00 / month`,
- monthly credits and the per-credit dollar value the ledger uses,
- an ordered list of plan features shown on the catalogue card in exactly the saved order — the admin edits it with a shadcn-vue sortable/reorderable list (500 practice credits each month · worth $0.01 per credit · light weekly practice to build the habit · Review, Progress and upcoming interactive practice),
- a `description` for the card footer ("Good for a few guided conversations each month. Estimates depend on current model rates and how you practice."),
- an app-managed Stripe product and current monthly USD price, plus the history of every price the plan has been sold at — the app creates, updates and archives them as the admin saves or deletes plans; a plan without a current Stripe price shows the learner an unavailable state rather than a broken checkout,
- an `is_active` flag edited with a shadcn-vue switch, and a sort order for the catalogue.

**Common benefits.** The admin maintains one ordered list of features common to every plan — the "Included in every Premium plan" block above the catalogue — edited with the same sortable list and displayed in the saved order. The migration seeds the default list:

1. Everything in Free: sessions, notebooks, Collections, and your data export
2. Smart review & exercises for the words and mistakes you collect
3. Progress insights with streaks and activity tracking
4. Guided conversation practice with interactive dialogues
5. Instant feedback with clear corrections and better phrasing
6. Conversation topic ideas when you are not sure what to practice
7. Speak or type your answers, whichever feels comfortable
8. Smart session notes that turn practice into saved feedback
9. A face-to-face style speaking partner for natural practice

The shared-benefits blurb ("The same learning tools on Starter, Plus and Pro. The plans differ in how many practice credits you get.") renders the active plan names fetched from the backend as a comma-separated list. No plan name is hard-coded in the page.

**Create, update, activate, delete.**

- An admin can create a plan; new plans start deactivated and are activated deliberately. Creating a plan creates its Stripe product and monthly price; a Stripe failure saves nothing and shows the admin an error.
- An admin can update a plan and toggle it active or inactive with a switch. Name and description edits update the Stripe product, price edits create a new Stripe price and queue the subscriber move, and benefit-only edits stay local.
- A plan can be deleted or deactivated **only while no active subscription uses it**, including subscribers on a superseded price. The server refuses otherwise and the admin UI says why. Deletion archives the plan's Stripe prices and product first and aborts on a Stripe failure; it is refused, not cascaded — history keeps pointing at the plan row.
- Every create, update, activation, deactivation and deletion is audited with old and new values, like the other admin settings.

**Premium availability follows the plans.** Premium mode is offered only while at least one plan is active. When none is, the learner-side purchase path is disabled and hidden: the plans page does not render, trial start is refused, and locked Review/Progress/Home screens stop linking to plans. The admin still sees the plans area with a link to plan management so they can activate a plan and turn Premium back on. Running trials keep their existing expiry and a running subscription is untouched — which is also what blocks deactivating its plan.

**The seven-day edit window.** A plan with active subscriptions may be updated only while the soonest upcoming renewal among those subscriptions is at least seven days away — a monthly plan renewing on the 30th is editable up to the 23rd. Inside the window the edit is refused, whichever plan price the subscriber is on. An accepted edit takes effect at renewal: Stripe Price objects are immutable for amount, so a price change creates a new monthly Price on the plan's Stripe product and queues a background move that swaps every renewing subscriber to it without proration or an invoice for the current period. The old price stays valid and linked until the last renewing subscriber moves, then it is archived locally and in Stripe; credit grants for the new period follow the plan record at `invoice.paid`. The admin screen shows how many subscribers are still on an old price while the move is pending or failed, with a **Retry sync** control, and subscribers who cancel at period end are left on the old price.

**Compliance for changing a plan's name or price.** A renewing subscription is a consented contract, and auto-renewal law restricts silently changing it:

- **US federal (FTC / ROSCA):** material terms and any material change to them must be disclosed clearly and conspicuously; the FTC is actively enforcing subscription practices and resumed subscription rulemaking in 2026.
- **US state auto-renewal laws:** California's amended ARL (AB 2863, effective 1 July 2025) requires express affirmative consent to the terms; several states require advance notice of a price increase — typically a 5–30 day window — and an easy way to cancel before it applies.
- **EU (Unfair Terms Directive 93/13/EEC):** a unilateral price change without a stated valid reason risks being unfair; the consumer must be informed in advance and able to withdraw.
- **UK (CMA subscription guidance):** price increases need clear advance notice — commonly around 30 days — and a free cancellation path.
- A **name** change is cosmetic only where the substance is unchanged: what each learner bought stays recorded on their subscription and in Stripe; receipts and agreement records keep the purchased name even if the catalogue later renames the plan.

The seven-day window is a minimum, not a safe harbour. The advance subscriber notice this regime implies is delivered by the **billing notifications** below: a material plan edit emails every renewing subscriber and pins a warning alert in the app with the `old → new` lines and the date the change applies from. The required **notice period** still has to be re-confirmed against the actual selling jurisdictions, and a longer floor is a change to the window, not to the notice path.

### Free trial

7. A learner with a verified email can start a **7-day, card-free trial** with **250 credits**, once per account. A non-null `trial_ends_at` is the record that the trial was used; it is never cleared to grant a second one.
8. A disposable-email blocklist and rate limiting guard trial start.
9. Subscribing during the trial ends the trial immediately and forfeits remaining trial credits.
10. When the trial ends without a subscription, premium features and AI lock. Existing free features stay available.
11. A **day-5** trial-ending notice is sent so the learner is not surprised — by email and as a warning notice in the inbox.

### Agreement and validation

12. The user agreement is displayed and accepted **before the trial** and **before checkout**. Acceptance stores `user_id`, `agreement_version`, `accepted_at` and `ip_address`.
13. The agreement checkbox is validated on the client and the server; a request without acceptance creates nothing.
14. Card validation happens only inside Stripe Elements or Checkout. No card number, CVC or expiry is posted to, logged by, or stored in the app.

### Webhooks

- The endpoint handles `customer.subscription.updated`, `customer.subscription.deleted`, `invoice.paid`, `invoice.payment_failed`, `invoice.upcoming` and, when Checkout is used, `checkout.session.completed`.
- Every event is verified with Stripe's signature, and its event ID is stored so a retry is a no-op.
- `invoice.paid` grants the period's credits and expires the old ones; no local timer does.
- `invoice.upcoming` powers the renewal reminder, and `invoice.payment_failed` notifies the learner and follows Stripe's dunning state rather than a local guess.

### Credits and usage

15. A **credit ledger** (`credit_grants`) records every grant with its type (`plan`, `trial`, `topup`), its credits, remaining credits, dollar value per credit, Stripe reference and expiry.
16. The balance is the sum of `credits_remaining` across non-expired grants. Plan credits do not roll over; top-up credits expire at the end of the current billing period.
17. Usage draws from trial or plan grants first, then top-up grants, earliest expiry first.
18. Each AI call records an `usage` row: learner, optional subscription, model, feature, input and output tokens, `ai_charge`, `platform_charge`, `total_charge`, `credits_used`, `period_start`, `period_end` and `created_at`.
19. Cost is calculated as:

    ```
    ai_charge       = input_tokens/1M × input_rate + output_tokens/1M × output_rate
    platform_charge = ai_charge × 0.60            (configurable: config/billing.php)
    total_charge    = ai_charge + platform_charge
    credits_used    = total_charge / credit_value
    remaining       = Σ credits_remaining of non-expired grants
    ```

20. A call that begins with credits is allowed to finish; the true cost is recorded and the displayed balance is clamped at 0. `max_tokens` from `feature_ai_settings` bounds every call.
21. At 0 credits, AI features are disabled with a top-up prompt; all other features stay active while the subscription or trial is active.
22. A top-up is offered only when the plan's limit is hit.

As a margin check, Pro's $25 of spend is roughly **$15.63 of real AI cost**, a gross margin of about **37% before Stripe fees**.

### AiGateway enforcement

23. A single `AiGateway` service checks the balance, calls the provider through the Laravel AI SDK, records usage and deducts credits. No feature may call the SDK directly.
24. Every call applies `max_tokens` from `feature_ai_settings`.
25. Balance checks and deduction run in a database transaction with row locking on the grant rows, so two concurrent calls cannot spend the same credits.
26. A failed provider call records no misleading usage and does not silently charge the learner for an answer that never arrived.

### Model configuration and pricing sync

27. Admins choose the provider and model per feature and set `max_tokens` (and optionally `temperature`) in `feature_ai_settings`. Only models with an active pricing row are selectable.
28. `ai_models` stores `provider`, `model`, `input_rate`, `output_rate`, optional `cached_input_rate`, `is_active` and `effective_from`, with rates in dollars per million tokens. Rates are historical: a new row is inserted when a rate changes so old usage is never repriced.
29. Model settings and rate changes are cached with invalidation and audited.
30. `php artisan ai:sync-pricing` runs daily and reads OpenAI and Google model prices from models.dev, including cached-input prices when published. It inserts a row **only when rates change**. On a missing catalog or a large price jump it logs and notifies; it never silently overwrites a rate.

### Premium features

31. While premium access is active, the learner can use **Review and exercises** ([F4](feature-F4-Review%20and%20re-practice.md)), **Progress** ([F5](feature-F5-Progress%20and%20motivation.md)) and **AI Mode**. **Data Export** ([F7](feature-F7-Export%20and%20backup.md)) does not require premium access and stays available to every learner.
32. Every AI-generated part goes through `AiGateway`; the non-AI parts of those features run without credits.
33. When premium access is not active, Review and Progress are locked with a calm explanation and a path to the plans, and the Home streak and activity chart are hidden. The free recording, notebook, library, collections and export experience is unchanged.
34. The admin whole-database backup stays admin-only and is not a learner premium feature; it is unaffected by a learner's subscription.

### AI Mode

35. **Suggest a topic.** The learner opens a popup with an optional description. The AI returns **N topics** as structured output (**configurable, default 5**). The learner picks one and it fills the topic field. The usage is recorded.
36. **AI role-play.** The button is enabled only when the topic field is filled. It opens a modal that asks the tutor's questions one at a time; a session can hold several questions, each stored separately. The modal's answer and the active card's answer are the same field, so edits in either place stay in sync. Each generated question lands on its own card and is **locked** immediately. Closing the modal preserves the answer and does not generate feedback. **Finish Conversation** appears only when the answer is non-empty, generates feedback for the active question, and closes the modal only after it succeeds; a failure keeps the answer in place for a retry.
37. **Per question**, in order:
    1. The AI generates one question from the topic and the earlier questions, without repeats. It lands on a question card, locked at once.
    2. The avatar speaks it with lip-sync and facial expressions, and the text is highlighted word by word in time with the speech. Focus moves to the modal answer once the reading ends.
    3. The learner answers by typing or speaking, in the modal or in the card's answer field, which has its own speak button. The answer stays editable even when the question is locked.
    4. The question, answer and context go to the AI, which returns structured JSON that fills that question's feedback fields, including the overall feedback. The modal's Finish Conversation and the card's **Generate Feedback** button share this path, and only one call runs at a time.
    5. **Generate Feedback** appears when the answer is non-empty and no current feedback matches it, and hides after success. Editing the answer makes it available again. When feedback already exists, asking for it again first warns that replacing it will use extra credit.
    6. AI-written question and feedback fields are **locked**. Editing needs an explicit **Unlock to edit** control behind a warning; an unlocked question offers **Lock** to protect it again, and both controls explain themselves with tooltips.
    7. Once feedback lands, focus moves to that question's **Overall feedback** and scrolls it to the top.
38. **Storage is text only.** Audio stays in the browser and is never uploaded or stored.

### AI Mode technology

39. **Avatar:** TalkingHead (MIT, Three.js) with a **swappable GLB avatar** that has ARKit and Oculus viseme blendshapes. Each asset ships with a recorded licence (CC0 or CC-BY preferred); its licence is verified before it is added. Two styles are offered — `human` and a full-body `anime` — and each carries its own camera framing, because TalkingHead places the camera from fixed offsets rather than the model's bounds. The learner's pick is a per-account preference, and an admin sets the style an account without a pick starts from; that admin change is audited, and a stored value the app no longer offers falls back to that default rather than to a hard-coded style.
40. **Text to speech:** the browser Web Speech API (`speechSynthesis`) with `boundary` events, which is free. Because `boundary` events are inconsistent across browsers and voices, include a **fallback that estimates word timing** from character count and speech rate. Prefer local voices. `speechSynthesis` exposes no audio stream, so visemes are driven from text and timing, not from audio. **Build a small prototype first**, because this is the riskiest piece.
41. **Speech to text:** in-browser Whisper through `transformers.js`, English-only `tiny.en` or `base.en`, running in a Web Worker. It costs no credits. Show download progress and handle microphone-permission denial clearly.
42. The avatar and Whisper components are **lazy-loaded** for premium learners in AI Mode only, so the free app never pays their download cost.

### User billing and credit history

43. The learner sees their own **billing history**: invoices through Cashier's `invoices()`, top-ups and plan changes.
44. The learner sees their own **credit history**: grants, usage by feature, expiry and current balance.
45. The learner sees credits, not the `platform_charge` split.

### Audit, income and outcome

46. **Income** is subscription and top-up money. Under the hybrid policy, subscription revenue is accrued across its billing period; top-up revenue is recognised when paid. **Outcome** is AI provider cost (Σ `ai_charge`), Stripe fees, refunds and disputes. **Net profit** is income minus outcome. The platform charge is margin, not a cost. Trial AI cost is shown separately as **trial acquisition cost** and is included once in outcome, reducing net profit. Payment amounts are stored as integer USD cents. The Finance dashboard displays AI costs and the resulting outcome and net at the precision of the recorded usage, including fractions of a cent.
47. `financial_transactions` is append-only and records `type` (`subscription_payment`, `topup`, `refund`, `dispute`, `stripe_fee`, `manual_adjustment`), `direction` (`income` or `outcome`), `amount_cents`, `currency`, `stripe_ref`, `occurred_at` and `meta`. A unique index on `(type, stripe_ref)` makes webhook retries safe. Rows are written from webhooks.
48. `daily_financials` is aggregated nightly by `date`, `plan`, `feature` and `ai_model_id`, holding income, AI cost, platform charge, Stripe fees, refunds, credits granted, credits used and credits expired in whole cents for money fields. No transaction row is written per AI call; `usage` holds the recorded decimal charges and credits. The Finance dashboard reads today's usage on refresh and uses retained usage for precise historical AI costs. Where usage is unavailable it falls back to the nightly statement. Income and fees retain their nightly reporting schedule.
49. `audit_logs` is append-only and built on `spatie/laravel-activitylog`. The table uses the package schema — `log_name`, `description`, `subject_type`/`subject_id`, `event`, `causer_type`/`causer_id`, `attribute_changes`, `properties` and timestamps — plus an `actor_type` column (`user`, `admin`, `system`, `stripe`) for actors that are not accounts. `App\Models\AuditLog` is the custom activity model and `RecordAudit` is the only writer. No code path updates or deletes a row: model events and a guarded query builder refuse both, and the database user should have no `UPDATE`/`DELETE` rights on the table. The app is not yet in production, so the table is created in its final shape and existing development rows are not backfilled. The package's `activitylog:clean` command is never scheduled; retention follows `billing.retention_years` and pruning is a deliberate future operation. A hash chain is deferred.
50. These events are audited: billing events (subscribe, cancel, resume, swap, downgrade scheduling, trial start), agreement acceptance with version and IP, credit grants, expiries and manual adjustments (a reason is mandatory), admin changes to `feature_ai_settings`, `ai_models` and pricing sync (old and new values), admin logins, financial-report views, data exports and role changes, and processed webhook event IDs. Each row stores a human label in `description`, the stable dotted action in `event`, and old/new values in `attribute_changes`.
51. A daily reconciliation job compares `financial_transactions` with Stripe balance transactions (payouts, fees, refunds) and raises an admin alert on any missing or mismatched entry.

### Admin pages

52. The admin area adds:
    1. **Finance dashboard** — income, outcome, trial AI cost and net profit by day, week and month, plus MRR, active subscribers and trial-to-paid conversion. The trial card also shows recorded trial credits used. Credits and provider cost are separate measures. A small usage such as 0.02 credits can produce a fractional-cent cost, which remains visible in the trial card and the day's outcome.
    2. **Margin breakdown** — by plan, feature, model and provider.
    3. **Credit health** — granted, used, expired (breakage) and top-up revenue.
    4. **Risk list** — negative-margin users and usage spikes.
    5. **Audit log viewer** — filter by actor, action, subject and date range.
    6. **AI settings and pricing** — per the model configuration above.
    7. **CSV export** of transactions and daily summaries.
    8. **Plan management** — the subscription plan management above: create and edit plans, sortable common-benefit and plan-feature lists, activate/deactivate switches, and delete, with the active-subscription and seven-day-window rules enforced server-side.
    9. **Subscribers** — the subscribers directory defined below: current and past subscribers with status, plan, subscribed date, duration, per-subscriber net income, filters, a read-only detail timeline and CSV export. Billing and identity data only; no study content.

The `/admin` landing overview — finance pulse, attention queue, recent activity and shortcuts — is specified in [Admin overview dashboard](feature-F18-Admin%20overview%20dashboard.md). The finance screens here are what it summarises and links to; the screen in item 1 is the **Finance dashboard**.

53. Every admin finance and audit screen is protected by a policy, not only hidden from navigation. The roles stay Learner and Admin.

### Access control, retention and deletion

54. Access is enforced by policies on the server. Hiding a menu item is never the control.
55. Financial and audit records are retained for the configured period, defaulting to **7 years**.
56. Deleting a user **anonymizes the link and keeps the financial rows**, so income and audit history survive without exposing the person.

### Experience

57. Plans, checkout, trial, billing history, credit history and AI Mode work on phone, tablet and desktop, in light and dark mode, without sideways page scrolling.
58. Controls have labels, visible keyboard focus and useful accessible names. Payment, trial and credit states are announced calmly, never by colour alone.
59. A refused payment, an expired trial, a spent balance and a locked feature each say what happened and what to do next. No raw Stripe or provider error reaches the learner.
60. AI Mode degrades honestly: when the avatar, speech synthesis or microphone is unavailable, the text path still works and the learner is told what is missing.

### Subscribers directory (admin)

61. Admins get a read-only **Subscribers directory** at `/admin/subscribers`, built from local data only — Cashier's `subscriptions`, the user's `trial_ends_at` and `pending_plan`, `subscription_plans`, `credit_grants`, `usage` and `financial_transactions`. The list never calls Stripe; Stripe customer and subscription IDs appear as copyable support references, and card data stays in Stripe.
62. The default view is **Current subscribers** — on the generic trial, or holding a subscription that is active, trialing, or cancelled-but-in-grace. A status filter covers `Trial`, `Active`, `Past due`, `Canceled (grace)`, `Ended` and `All history`.
63. A row shows **billing and identity data only**: name, email, a status badge (announced by text, never colour alone), current plan and any scheduled downgrade, subscribed date, duration since subscribing, the relevant renewal/end/trial date, net income, current credit balance, last payment date and amount, last AI-use date, and a payment-issue flag. No notebook, session, review or progress content appears anywhere in the directory or its detail view, and there is no impersonation — the same boundary as the rest of the admin area.
64. The admin can search by name or email (case-insensitive, like the other admin lists) and filter by plan (including _No plan / Trial only_), status, subscribed-date range with period presets (this week / month / quarter / year, last 30/90 days, custom), subscription-duration buckets (under 1, 1–3, 3–6, 6–12, 12+ months) and finance triage flags (has income, net negative, has refunds); sort by newest or oldest subscription, highest or lowest net income, ending soon, or recently AI-active. Every filter lives in the URL query string, validated and normalised server-side, so a view is bookmarkable and shareable.
65. **Per-subscriber income** reads the same ledger the finance area uses, scoped to that learner's linked `financial_transactions`: gross income is `subscription_payment` plus `topup`; refunds, disputes and Stripe fees are shown separately and are not folded into it; **net income = gross − refunds − disputes**. Lifetime net is the default, with the selected-period figure shown alongside when a date filter is active. Attributed AI cost and the resulting margin are available on the detail view to spot unprofitable subscribers, and the formula is visible in help text. Transactions with no user link are excluded rather than guessed.
66. A row opens a read-only **detail view**: subscription periods, plan changes and the scheduled downgrade, the trial record, credit grants, expiries and current balance, and the full financial transaction timeline (type, amount, date, Stripe reference). Money renders in USD from integer cents.
67. **Summary cards** above the list show active subscribers, subscribers on trial, MRR (the same computation the finance dashboard uses), net income in the selected period, churn in the period, and the net-negative subscriber count. Subscribers and revenue per plan are shown as a small breakdown whose rows link to the matching filter.
68. The directory and its **CSV export** are policy-protected like the other finance screens — never merely hidden — and each view or export writes an audit row carrying the applied filters, not the learner rows.

### Billing notifications

69. Every billing event is delivered **twice from one source of truth** — as an email and as an in-app notice — and both state the same title, detail lines and action. One `BillingNotice` class builds the content once; the mail and database channels consume the same payload, so the inbox can never drift from what was emailed.
70. The **event set** covers the billing lifecycle: `trial_started`, `trial_ending_soon`, `subscription_started`, `payment_received`, `renewal_upcoming`, `payment_failed`, `topup_purchased`, `plan_upgraded`, `plan_downgrade_scheduled`, `subscription_cancelled`, `subscription_resumed`, `subscription_ended`, `plan_details_changed` and `plan_price_sync_failed`. The stored value is the `BillingEvent` case itself, so an old row keeps its meaning if wording changes.
71. Each notice carries a **variant** — `success` for a positive money event (trial started, subscription started, payment or top-up received, upgrade, resume), `warning` for an advance notice or an ending (renewal upcoming, trial ending, scheduled downgrade, cancellation, subscription ended, plan details changing) and `error` for money trouble (payment failed, price sync exhausted). The variant is derived from the event, never supplied by the caller.
72. Notices reach the **right audience**: account events go to that account, a plan-detail change goes only to subscribers who will actually renew under the new terms (cancelled-at-period-end, incomplete and card-free-trial accounts are excluded), and a price-sync failure goes to administrators. A learner's inbox contains only their own rows.
73. The **inbox** at `/notifications` lists the account's notices newest first with severity styling, the detail lines, the action link and a relative time, marks unread rows in text as well as colour, and pages through older history. A notice is **acknowledged, never deleted** — the record of what the learner was told stays alongside the email they received.
74. The inbox is **filterable by variant** with All / Errors / Warnings / Successes chips that show each variant's **global** count whichever filter is active. The filter runs server-side and lives in the URL query string, so a reload or a shared link opens the same list; an unknown variant is rejected rather than silently ignored. Each filter has its own empty state ("No Errors" is not "Nothing to read yet").
75. A **bell** in the learner chrome — the phone header and the sidebar footer — shows the unread tally (shortened to `9+` on the badge, exact for a screen reader), previews the six newest notices in their variant styling, marks a notice read as its action is followed, and links to the full inbox. It checks once a minute **only while the tab is visible** and refreshes when opened.
76. Three events are **alert-flagged** — `payment_failed`, `plan_details_changed`, `plan_price_sync_failed` — and pin a dismissible banner above page content on every screen until acknowledged, in the same severity styling as the inbox. The server collapses repeats of the same condition into one banner through an `alert_key` (`payment_failed:{invoiceId}`, `plan_sync_failed:{planId}`), and dismissing a banner marks that notice and its same-key copies read so it does not return. Non-alert notices never pin.
77. Notices are created **only after the change they describe is committed**, and a replayed source event notifies once. Delivery is queued after commit; the trial-ending sweep and the administrator price-sync failure alert send during the run that produces them so a stalled queue cannot lose them — the trial sweep stamps `trial_ending_notified_at` only after a successful send, leaving a failure to retry.
78. A **plan-detail change notice** describes each material change in human `old → new` terms (price, monthly credits, credit value, name, tagline/description, feature list) and says the change applies **from the next renewal**, matching the subscriber move that `sync-plan-stripe-prices` performs. An internal-only edit (activation, sort order, Stripe identifiers) and a save with nothing material changed notify nobody.

## Edge cases

- **A learner tries to start a second trial.** Refused because `trial_ends_at` is set; the refusal never discloses another account's state.
- **A learner subscribes on day 3 of the trial.** The trial ends immediately and its remaining credits are forfeited; the plan's credits are granted.
- **A learner downgrades from Pro to Starter.** The change is scheduled for renewal; the learner keeps Pro credits until then, and the lower plan applies at the next period.
- **A learner upgrades then downgrades in the same period.** The prorated upgrade is applied, and the downgrade is scheduled from the current plan.
- **An admin deactivates or deletes a plan that still has active subscriptions.** Refused server-side; the admin UI names the blocker. The plan stays listed so its subscriber history keeps its reference.
- **The last active plan is deactivated.** Premium disappears from the learner side — plans page, trial start and the locked-screen links — while running trials keep their expiry and running subscriptions are untouched (which is why they blocked the deactivation). The admin sees plan management with the path to turn Premium back on.
- **An admin edits a live plan inside the seven-day renewal window.** Refused until that subscriber's renewal has passed, so nothing changes and nobody is notified; the change is made against the next cycle instead, where an accepted edit notifies every renewing subscriber.
- **An admin renames a plan subscribers hold.** The catalogue shows the new name to shoppers; each subscriber's invoice, agreement and history keep the name they bought.
- **An active plan has no Stripe price.** The catalogue shows it to learners as unavailable rather than sending them to a broken checkout, and the admin screen flags it; saving the plan on `/admin/plans` creates its Stripe product and price.
- **A plan's price changes while subscribers are on the old price.** The new price is saved at once, renewing subscribers are moved in the background with no proration or invoice for the current period, and the old price stays valid and linked until the last renewing subscriber moves.
- **A renewal payment fails.** `invoice.payment_failed` records the event and notifies the learner; access follows Stripe's dunning state rather than a local guess.
- **Stripe retries the same unpaid invoice.** Each failure is emailed, but the pinned banner collapses to one per invoice through its `alert_key`, and dismissing it clears every copy so the same alert cannot return.
- **A billing write is rolled back.** The notice is queued after the commit, never inside the transaction, so a failed upgrade, cancellation or plan save notifies nobody about work that did not happen.
- **A learner dismisses a pinned alert without following it.** The notice stays in the inbox marked as read — the record of what they were told outlives the banner.
- **The queue is stalled.** Ordinary notices wait for the worker, but the day-5 trial sweep and the administrator price-sync failure send during the run that produces them; a trial account is only stamped as notified after a successful send, so a failure is retried rather than lost.
- **An account has years of notices.** The inbox pages and the bell previews six rows, so opening the shell never fetches the whole history.
- **A webhook arrives twice.** The stored event ID and the `(type, stripe_ref)` unique index make the second delivery a no-op.
- **A webhook arrives out of order.** Credits are granted on `invoice.paid`, not on a timer, and the latest subscription state is read from Stripe.
- **Two AI calls start with the last credit.** Row locking lets one proceed within the limit and records the true cost for the other; the displayed balance clamps at 0.
- **A call overshoots because output ran long.** It finishes, the real cost is recorded, and the balance shows 0 rather than a negative number.
- **A grant expires while credits remain.** The balance drops; top-up credits expiring at period end are treated the same way.
- **A learner hits 0 credits mid-session.** AI features stop with a top-up prompt; recording, notebooks and the rest of the free app keep working.
- **A refund or dispute arrives after the month is aggregated.** It is written as an outcome transaction and reflected in the next aggregation and reconciliation, never by editing history.
- **A canceled subscriber is still in its grace period.** The directory keeps them under _Current_ with the "ends on …" date until premium access actually ends, then moves them to _Ended_.
- **A trial-only learner has no subscription row.** They appear under _Trial_ with their trial credits, balance and expiry, and under _All history_ once the trial ends.
- **A re-subscriber has past subscription rows.** The row uses the current (or latest) subscription for status, plan and dates; _All history_ and the detail timeline show the earlier periods.
- **A financial transaction has no user link.** It is excluded from per-subscriber income rather than guessed, and stays visible to reporting and reconciliation.
- **A deleted (anonymized) account had subscriptions.** The person is no longer in the directory — the link is gone by design — while their financial rows remain in the finance reports against the anonymized reference.
- **Local state lags Stripe between webhooks.** The directory shows the local state and corrects on the next webhook; it never fetches Stripe to render the list.
- **A provider price changes.** A new `ai_models` row is inserted; old usage keeps its original rate.
- **The pricing sync fails or sees a large jump.** It logs and notifies, and leaves the old rates in place.
- **An admin tries to select a model with no active price.** Refused; only priced models are selectable.
- **The learner closes the tab during checkout.** The webhook, not the browser, decides whether the subscription exists.
- **The learner closes the role-play modal before finishing.** The answer stays on the card and no feedback is generated.
- **The learner edits an answer after feedback was generated.** Generate Feedback returns so the new answer can be marked; replacing the existing feedback asks for confirmation and warns that it will use extra credit.
- **Feedback generation fails or is already running.** The answer stays in place, the modal stays open while finishing role-play, and the learner can retry; only one generation call runs at a time.
- **The learner unlocks an AI-written question.** A warning explains their edits become their own words; the question and feedback become editable while the answer was always editable, and Lock restores the protection.
- **The avatar GLB or its licence is unavailable.** The text role-play still works; the avatar is a swappable enhancement, not a hard dependency.
- **The browser has no usable TTS boundary events.** The timing fallback keeps the word highlight and visemes roughly in step.
- **The learner denies microphone access.** Speaking is unavailable, typing still works, and the reason is explained once.
- **The Whisper model is still downloading.** Progress is shown and the text answer path stays available.
- **An account with financial history is deleted.** The user link is anonymized and the financial rows remain for reporting and audit.
- **Stripe is temporarily unreachable.** Checkout and webhook handling fail calmly; no subscription, credit or financial row is fabricated.

## Technical

This is a high-level implementation sequence, not a final file or schema design.

1. **Configure Cashier and Stripe.** Install `laravel/cashier`, configure keys, add the webhook endpoint, let the app create and manage each plan's Stripe product and monthly price, and add the generic-trial support on the user model. Confirm the installed Cashier version against the Laravel version before writing code.
2. **Add the subscription schema and actions.** Migrations for Cashier's subscription tables, `pending_plan`, `user_agreements`, and the plan configuration. Actions for starting a trial, checkout, upgrade, downgrade and cancel, each behind a FormRequest and an authorising policy.
3. **Add webhooks.** One signed, idempotent endpoint that verifies Stripe's signature, stores processed event IDs, and dispatches the subscription, invoice and checkout events to actions. Grant credits and expire old grants on `invoice.paid`.
4. **Add the credit ledger and usage schema.** `ai_models`, `credit_grants`, `usage`, `feature_ai_settings` and their ownership rules. Keep every read owner-scoped, as [Multi-user](feature-Multi-user%20authentication%20and%20accounts.md) requires.
5. **Build `AiGateway`.** One service that checks the balance, locks the grants, calls the SDK, records `usage`, deducts credits and clamps the displayed balance. Add the cost calculator as a pure support class so it can be unit-tested.
6. **Add feature gating.** A premium-access check (subscribed or on generic trial) and policies for Review, Progress and AI Mode. Lock those screens calmly when access has ended. Export stays ungated for portability; only its admin-backup sibling remains admin-only.
7. **Add admin settings and pricing.** `feature_ai_settings`, selectable priced models, cached settings with invalidation, audit rows for every change, and the `ai:sync-pricing` command with its scheduler entry and failure notification.
8. **Add finance and audit.** Install `spatie/laravel-activitylog`, bind it to `App\Models\AuditLog` on the `audit_logs` table with the `actor_type` extension and append-only guards, then add `financial_transactions`, `daily_financials`, the nightly aggregation, the daily reconciliation job, and the finance dashboard, margin, credit-health, risk, audit-viewer and CSV screens.
9. **Add the user's billing and credit history.** Cashier invoices, top-ups, plan changes, grants, usage by feature and expiry, in the existing Settings patterns.
10. **Prototype the avatar path.** Prove TalkingHead + `speechSynthesis` word timing and the fallback in a small spike before committing to AI Mode. This can run in parallel with the earlier steps.
11. **Build AI Mode.** Topic suggestion, role-play question generation, avatar speech and word highlighting, typed and spoken answers, structured autofill including overall feedback, and question/field locking with explicit unlock and re-lock controls.
12. **Add the Subscribers directory.** A query class, a FormRequest for the filters, a resource and a policy-protected Inertia page over the existing subscription, plan, credit, usage and financial tables — no new schema. Reuse the finance overview computations for MRR and per-subscriber income, and follow the existing guard-and-audit pattern for the CSV export.
13. **Add billing notifications.** Publish Laravel's `notifications` table, replace the three mail-only billing classes with one `BillingNotice` that mails and databases from the same content builder, add the remaining event triggers to the existing actions and webhook handlers, then read the table back through one query class (`NotificationInbox`) with a page, a summary/preview/read API, a variant-filtered inbox, a bell and pinned alerts.
14. **Verify and sync.** Test the webhook idempotency, credit races, expiry, overshoot, gating and reconciliation through the routes a learner and an admin use, then update the design documents and run the full checks.

### Data this feature adds

| Data                       | Owner       | Rule                                                                                                                                                                                                  |
| -------------------------- | ----------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `subscription_plans`       | system      | admin-managed plan rows; the starter set is seeded deactivated by migration; integer-cent price, credit value, Stripe product ID, current price pointer, sync-failure fields, active flag, sort order |
| `subscription_plan_prices` | system      | every Stripe price a plan has been sold at, with amount, currency, cadence and archived mark; superseded prices stay linked for subscribers, invoices and reports                                     |
| `plan_features`            | system      | ordered feature rows; a null plan link marks the common-benefits list; learner display follows the saved order                                                                                        |
| `subscriptions`            | the learner | Cashier's table; one active subscription per learner                                                                                                                                                  |
| `users.trial_ends_at`      | the learner | generic trial; once per account, never cleared to grant a second trial                                                                                                                                |
| `users.pending_plan`       | the learner | a scheduled downgrade applied at renewal                                                                                                                                                              |
| `user_agreements`          | the learner | version, accepted-at and IP; append-only acceptance record                                                                                                                                            |
| `ai_models`                | system      | historical rates per provider/model; a new row when a rate changes                                                                                                                                    |
| `credit_grants`            | the learner | ledger rows by type with remaining credits, dollar value and expiry                                                                                                                                   |
| `usage`                    | the learner | one row per AI call with tokens, charges, credits and period                                                                                                                                          |
| `feature_ai_settings`      | system      | provider/model, `max_tokens` and optional temperature per feature; audited writes                                                                                                                     |
| `financial_transactions`   | system      | append-only income/outcome rows; unique `(type, stripe_ref)`                                                                                                                                          |
| `daily_financials`         | system      | nightly aggregate by date, plan, feature and model                                                                                                                                                    |
| `audit_logs`               | system      | append-only `activitylog` rows + `actor_type`; no update/delete path                                                                                                                                  |
| processed webhook ids      | system      | one row per handled Stripe event, so retries are no-ops                                                                                                                                               |
| `notifications`            | the learner | Laravel's standard table; one row per billing notice with its `BillingEvent` type, variant, alert flag and `alert_key` in `data`, and `read_at` when acknowledged. Never deleted by the learner.      |
| AI lock on a question      | the learner | `practice_questions.ai_filled_at` / `ai_unlocked_at`; text only, never audio                                                                                                                          |
| Subscribers directory      | system      | read-only view over the tables above; adds no schema and writes only audit rows for views and exports                                                                                                 |

## Implementation Steps

These are ordered, reviewable phases, aligned with the suggested phases in the product requirements. The tests are acceptance requirements, not evidence that a phase is implemented.

### Phase 1: Foundations

**What it delivers:** Cashier, plans, the agreement, webhooks, the trial and premium access.

- A learner can start the card-free trial once, and a second attempt is refused.
- A subscription can be started, upgraded, downgraded and cancelled under the stated rules; the downgrade applies at renewal.
- The agreement must be accepted before the trial and checkout, and acceptance stores version and IP.
- Webhooks are signed and idempotent; a replayed event changes nothing.
- Premium access is granted only while subscribed or on trial, and locks when the trial ends.

### Phase 2: Ledger and AiGateway

**What it delivers:** The credit ledger, cost calculation, enforcement and top-ups.

- Grants are recorded and drawn in the stated order; expired grants are excluded.
- The cost calculator matches the formula and is unit-tested.
- `AiGateway` records one usage row per call and deducts the right credits under concurrent calls.
- Overshoot is recorded truthfully and the displayed balance clamps at 0.
- At 0 credits, only AI features lock and a top-up is offered when the plan limit is hit.

### Phase 3: Admin and pricing

**What it delivers:** Per-feature model settings and the daily pricing sync.

- An admin can choose a priced model per feature, set `max_tokens`, and edit rates.
- Every change is cached with invalidation and audited.
- The sync inserts a row only on a real change, and a failure or large jump logs and notifies without overwriting.

### Phase 4: Audit and finance

**What it delivers:** Audit logs, transactions, daily aggregates, reconciliation, reports and the learner's history.

- Billing, agreement, credit and admin events each write one audit row with old and new values.
- Audit rows are `spatie/laravel-activitylog` records on the `audit_logs` table, written only through `RecordAudit`; update and delete are refused in code.
- `financial_transactions` is append-only and idempotent on `(type, stripe_ref)`.
- `daily_financials` reflects the nightly aggregate; no per-call transaction row exists.
- The daily reconciliation flags a missing or mismatched Stripe entry.
- The learner sees invoices, top-ups, plan changes, grants, usage, expiry and balance, but not the platform-charge split.
- Every finance and audit screen is policy-protected.

### Phase 5: Avatar prototype

**What it delivers:** A de-risking spike for TalkingHead with `speechSynthesis` word timing.

- The avatar speaks a fixed sentence with lip-sync and facial expressions.
- Word highlighting follows `boundary` events where available and the character-count/rate fallback where they are not.
- The prototype records which browsers and voices behave which way before AI Mode depends on it.
- Two styles are available — `human` and a full-body `anime` — and the prototype switches between them, since each needs its own camera framing and stage shape.
- The style is a stored preference: the learner chooses in Settings, and an admin sets the installation default from the AI settings screen.

### Phase 6: AI Mode

**What it delivers:** Topic suggestion, role-play, autofill and locking.

- Topic suggestion returns N structured topics and fills the field on selection; usage is recorded.
- The role-play button is enabled only with a filled topic and opens a modal; each question is generated without repeats, lands on its own card locked immediately, and is spoken and highlighted.
- The modal answer and the card answer stay in sync, and the learner can type or speak an answer in either place; closing the modal keeps the answer and generates no feedback.
- Finish Conversation (shown only with a non-empty answer) and each card's Generate Feedback share one generation path: duplicate calls are prevented, failures keep the answer for retry, and success focuses Overall feedback scrolled to the top.
- The AI fills the question's feedback fields, including overall feedback, as structured JSON, and the fields lock until an explicit unlock with a warning. Generate Feedback hides after success and returns when the answer is edited; replacing existing feedback warns that it will use extra credit.
- The lock is kept on the saved question, so a reload reads the marking back as the AI's words. A locked field renders as reading text with nothing to type into, the answer stays editable, and unlocking is only offered behind the warning. An unlocked question offers Lock to restore protection, and both controls explain themselves with tooltips.
- A card whose session has not reached the server yet keeps its boxes locked for the visit and says that the lock only holds there, rather than promising one a reload would drop.
- Audio is never uploaded or stored; only text is saved.
- The on-device model id is configurable (`VITE_WHISPER_MODEL`), defaults to an English-only Whisper model, and leaves the bundle alone when the learner is not in AI Mode.
- Lazy loading means a free learner never downloads the avatar or Whisper bundle.

### Phase 7: Subscription plan management

**What it delivers:** Plans move from the `config/billing.php` catalogue (and the `Plan` enum built on it) to admin-managed records, and Premium availability follows them.

- Migrations create the `subscription_plans` and `plan_features` tables, seed Starter, Plus and Pro with their agreed prices, credits, credit values, descriptions and ordered feature lists, seed the nine common benefits, and leave every seeded plan **deactivated**; optional legacy `STRIPE_PRICE_*` values become the initial price pointers, while new plans provision their Stripe product and price on creation.
- Plan saves mirror to Stripe: creating provisions the product and price, name/description edits update the product, price edits create a new price and queue a no-proration move for renewing subscribers, old prices are archived after the last renewing subscriber moves, and deleting a subscriber-free plan archives its Stripe prices and product.
- Every read of the plan catalogue — the learner Plans page, checkout, the credit ledger's plan references and the billing overview — goes through the plan records instead of config.
- An admin plan-management screen offers create, edit, the two sortable feature lists, shadcn switch activate/deactivate and delete, all behind policies and audited with old and new values.
- Delete and deactivate refuse while an active subscription uses the plan; live-plan edits refuse inside the seven-day renewal window.
- While no plan is active, Premium is disabled and hidden from learners — plans page, trial start, and the locked-screen links — and the admin sees plan management with the path to activate a plan.
- The learner Plans page renders the active plans, the common benefits in saved order, and the shared-benefits blurb with plan names fetched from the backend instead of hard-coded.
- Subscriber notification of a plan change is not part of this phase; it is delivered by **Phase 10: Billing notifications**.

### Phase 8: Subscribers directory

**What it delivers:** A policy-protected, read-only admin view of who is subscribed, on what plan, for how long, and what each has netted.

- The directory lists current subscribers by default and filters to trial, active, past due, grace-period, ended and all history; search, plan, period, duration and triage filters and every sort work from the URL query string.
- Per-subscriber net income matches the finance ledger: linked subscription and top-up income minus refunds and disputes; unlinked transactions are excluded, not guessed; period figures appear beside lifetime ones.
- The detail view shows subscription periods, plan changes, credit grants and balance, and the transaction timeline; no screen in the directory exposes study content.
- The CSV export covers the filtered list; views and exports are audited with the applied filters, and non-admin roles are refused by policy, not by hidden navigation.
- The summary cards agree with the finance dashboard for the same period, and the page works on phone, tablet and desktop in light and dark mode.

### Phase 9: Reviews, Progress and hardening

**What it delivers:** The premium gating of the study features, plus the full verification pass.

- Review and Progress are available with premium access and refuse calmly without it; the Home streak and activity chart follow the same gate.
- Export remains available to every learner and is not gated; the admin backup stays admin-only.
- The free recording, notebook, library and collections experience is unchanged.
- Stress tests cover webhook idempotency, credit races, expiry and overshoot.
- The full suite, Rector, Pint, PHPStan, `npm run check` and `npm run types:check` pass, and the design documents match the build.

### Phase 10: Billing notifications

**What it delivers:** Every billing event reaches the learner by email **and** inside the app, classified by severity, filterable, with the events that must not be missed pinned above every screen. This closes the plan-change notice deferred out of Phase 7.

- The standard `notifications` table is published; the event's variant, alert flag, `alert_key`, lines and action live in `data`, so no second schema or DTO is introduced.
- `BillingEvent` and `NotificationVariant` hold the fixed value sets and the wording/behaviour (`title()`, `variant()`, `isAlert()`, `isAdminNotice()`); one `BillingNotice` builds the content once and hands it to both the mail and database channels, replacing the mail-only `PaymentFailed`, `TrialEndingSoon` and `PlanPriceSyncFailed` classes.
- Triggers sit on the paths that already write: `StartTrial`, `ChangePlan`, `CancelSubscription`, `ResumeSubscription`, the webhook handlers for `invoice.paid`, `invoice.upcoming`, `invoice.payment_failed`, `customer.subscription.deleted` and `checkout.session.completed`, `NotifyTrialsEndingCommand`, the exhausted `MovePlanSubscribersToCurrentPrice` job, and `UpdateSubscriptionPlan` once `PlanChangeDiff` finds a material change for the accounts named by `PlanChangeRecipients`.
- Delivery is queued after commit; the trial-ending sweep and the admin price-sync failure send with `Notification::sendNow` so a stalled worker cannot lose them, and the trial stamp is written only after a successful send.
- Reads go through one `NotificationInbox` query and two resources, exposed as the `/notifications` page plus summary/recent/read/read-all endpoints behind `auth` + `verified`, with the variant filter validated by a FormRequest rather than ignored.
- The UI is one variant-aware `NotificationAlert` reused everywhere: `success`/`warning`/`error` cva variants on the shared Alert, a polling bell with a six-row preview in the phone header and sidebar footer, the filterable inbox with global counts, unread markers, pagination and mark-all, and pinned `NotificationAlerts` above the page slot that follow the learner across Inertia visits.
- Verification is a component/page test for each surface plus feature tests through the learner's own routes; the live phone-width light/dark pass is the remaining sign-off.

## Out of scope for now

Multiple currencies, tax/VAT handling, annual plans, coupons, and refunds from the UI (handled in Stripe). Notification preferences (per-event opt-outs, a do-not-email setting) and push/SMS delivery are out of scope: billing notices are always emailed and always recorded in the inbox. The Subscribers directory is read-only: subscription changes stay on the learner's side and in Stripe, and no live Stripe fetch powers the list.

## Open Questions

1. **Tax/VAT.** Decide before selling in a real jurisdiction; Stripe Tax may be the right tool.
2. **Export form for portability.** Export is confirmed to stay free, but the exact machine-readable form it must take (for example JSON versus the existing spreadsheet) depends on the target jurisdiction.
3. **Retention value.** The retention period is a configurable setting whose default is 7 years; confirm that default against local law.
4. **Auditor role and hash chaining.** Both are deferred; revisit only if a real person or a compliance rule needs them.
5. **Stripe products, prices and webhook endpoints.** To be created and mapped to the plan records.
6. **Plan-change compliance.** Confirm the required notice period and consent handling for price and name changes against the jurisdictions actually sold into; the seven-day edit window is a floor. The notice itself is delivered — email plus a pinned in-app alert with the `old → new` lines and the renewal it applies from — so what remains open is the length of notice and whether a price increase also needs an explicit consent step.

## Related document updates

These documents share the Premium integration requirements. Keep their descriptions aligned with this specification while preserving the distinction between planned behaviour and verified implementation.

| Document                                                                                          | Required coordination                                                                                                                                                                                       |
| ------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| [spec.md](../spec.md)                                                                             | Replace the app-wide "no AI" decision with the free-core/Premium split, add premium screens and journeys, record the premium decisions, and add the **Notifications** inbox and its pinned-alert behaviour. |
| [features.md](../features.md)                                                                     | Add Premium mode to the summary with its own section; mark Review and Progress as premium, keep Export free; update the tech stack and the "not included" list.                                             |
| [Review and re-practice](feature-F4-Review%20and%20re-practice.md)                                | State that the feature is premium-gated and cross-link this document.                                                                                                                                       |
| [Progress and motivation](feature-F5-Progress%20and%20motivation.md)                              | State that the Progress page is premium-gated and cross-link this document.                                                                                                                                 |
| [Export and backup](feature-F7-Export%20and%20backup.md)                                          | State that the learner export stays free for portability while the admin backup remains admin-only.                                                                                                         |
| [Admin account management](feature-Admin%20account%20management.md)                               | Note the new premium admin finance/audit area — including the read-only subscribers directory, which stays billing-only and exposes no study content — and that roles stay Learner and Admin.               |
| [Admin overview dashboard](feature-F18-Admin%20overview%20dashboard.md)                           | Record the `/admin` landing overview built on these finance screens; the screen in item 1 above is named **Finance dashboard** so the two are never confused.                                               |
| [Multi-user authentication and accounts](feature-Multi-user%20authentication%20and%20accounts.md) | Note that subscriptions, credits, agreements and financial rows are owned per learner.                                                                                                                      |

Existing quality reports remain historical evidence. Do not rewrite their results to imply that Premium behaviour has been verified; add new evidence after implementation.
