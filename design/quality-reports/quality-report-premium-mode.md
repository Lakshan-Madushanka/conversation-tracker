# Premium Mode — Phase 9 Verification and Hardening Report

| Item             | Detail                                                                                                                                                                                                                                                                                                                                                                                                          |
| ---------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Feature          | F17 Premium mode — Phase 9 (Reviews, Progress and hardening) plus the verification of Phases 1–8 through the routes a learner and an admin use                                                                                                                                                                                                                                                                  |
| Date             | 16 December 2026                                                                                                                                                                                                                                                                                                                                                                                                |
| Environment      | Windows 11; Laravel 13, PHP 8.5, Inertia 3, Vue 3, Tailwind 4, shadcn-vue; SQLite test database; Cashier with Stripe fakes and signed synthetic webhook payloads; TalkingHead/Whisper paths run only through their automated suites                                                                                                                                                                             |
| Sources of truth | `design/spec.md`, `design/features.md`, `design/features/feature-F17-Premium.md`, [F4](../features/feature-F4-Review%20and%20re-practice.md), [F5](../features/feature-F5%20Progress%20and%20motivation.md), [F7](../features/feature-F7-Export%20and%20backup.md)                                                                                                                                              |
| Result           | Phase 9's acceptance bullets are met by the automated suite. The full PHP suite passes: **1,811 tests, 15,360 assertions**; the Premium-focused suites listed in section 3 contribute **238 tests / 1,505 assertions**. Rector, Pint, PHPStan, `npm run check` and `npm run types:check` are clean. Live Stripe credentials and the on-device (phone/browser) sign-offs remain open and are named in section 6. |
| Working tree     | This report and the Phase 9 changes are committed on `premium-mode/phase9-reviews-progress-and-hardening`.                                                                                                                                                                                                                                                                                                      |

**Verdict in one paragraph:** every Premium requirement that can be proven against the local stack is proven: gating is enforced by middleware and policies through the real routes (screens, sub-requests, the no-plan-on-sale branch and the free screens that must stay open), the ledger survives replays, out-of-order webhooks, overlapping draws, expiry and overshoot, the finance aggregates absorb late refunds without rewriting history, and the learner's export demonstrably never locks. One behavioural gap was found and fixed during this pass: Home sent the Premium review-suggestion, streak and activity payloads to free learners and relied on the page to hide them — the server now withholds them entirely. What this report does **not** claim: live Stripe checkout and webhook delivery against real keys, and the physical-device checks (phone-width checkout, real microphone/Whisper, real TTS voices) — those were never part of an automated run and are listed as open in section 6, consistent with the earlier deferrals.

---

## 1. Scope and method

**Tested** means executed by an automated test through the route, command or endpoint a real user reaches. **Reviewed** means read alongside the implementation without executing that exact interaction. **Not verified** means no evidence exists; none of the claims below rely on an unverified item.

Phase 9's own deliverables were:

1. Audit and close the premium-gating gaps for Review, Progress, Home and Export, verified through learner routes.
2. Stress the documented edge cases: webhook idempotency and ordering, credit races, expiry, overshoot, dunning, and late refunds/disputes.
3. Run the full checks (Rector, Pint, PHPStan, the whole suite, `npm run check`, `npm run types:check`).
4. Sync the design documents and record this evidence.

## 2. Gating audit — what was found and what was fixed

| Boundary                                                                                                                           | Before this pass                                                                                                                                                                                                                 | Now                                                                                                                                                                                                                                      |
| ---------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Review screens and every review sub-request (`review.store`, `rate`, `undo`, `finish-early`, suggestions, results, custom reviews) | All inside the `premium` middleware group; page-level refusal tested in `PremiumAccessTest`; JSON refusal tested only for AI endpoints                                                                                           | Added: JSON refusal of `POST /review` for a free learner returns the calm `premium_required` shape and starts no `Review` row; the no-plan-on-sale branch answers 403 with `plans_url: null` and redirects browsers home                 |
| Progress                                                                                                                           | Gated; page refusal tested.                                                                                                                                                                                                      | Unchanged — confirmed through the learner route.                                                                                                                                                                                         |
| Home surfaces (streak, today's review suggestion, daily activity chart)                                                            | **Gap found:** the controller sent all three payloads (and ran their queries) for free learners; the page merely hid two of them and always rendered the review-suggestion card.                                                 | Fixed: the server sends `premium: false` with `progress`, `todayReview` and `dailyActivity` as `null` for learners without access; the page renders the suggestion and chart only when the data is present. Verified by tests both ways. |
| Data export                                                                                                                        | Ungated by placement outside the premium group; `settings.export` proven open in `PremiumAccessTest`.                                                                                                                            | Confirmed: free download path covered by `AllDataExportTest` (18 tests); admin whole-database backup admin-only per `AdminBackupAccessTest` (20 tests).                                                                                  |
| Plans/agreement path back                                                                                                          | Open to ended subscribers and guests-then-login; tested.                                                                                                                                                                         | Unchanged.                                                                                                                                                                                                                               |
| Access control beyond hiding                                                                                                       | Policies protect the admin finance, audit, plan and subscribers screens (`AdminFinanceReportsTest`, `AuditLogViewerTest`, `AdminPlanManagementTest`, `AdminSubscribersTest`); the gate itself is the middleware, not navigation. | Confirmed.                                                                                                                                                                                                                               |

## 3. Requirement-to-evidence map (F17 numbered requirements)

Each suite below passed in full on this branch.

| Area                                   | Requirements      | Evidence (tests / assertions)                                                                                                          |
| -------------------------------------- | ----------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| Checkout                               | 1–4               | `CheckoutTest` 6/23 — agreement gate, Stripe modes, one-subscription refusal                                                           |
| Card-free trial                        | 7–11              | `TrialStartTest` 8/30, `TrialEndingNoticeTest`, `AgreementAcceptanceTest` 4/27 — once-per-account, blocklist, throttle, verified email |
| Webhooks                               | webhook section   | `StripeWebhookTest` 8/28, `FinancialWebhookTest` 5/30                                                                                  |
| Credit ledger, drawing, overshoot      | 15–22, 25         | `CreditGrantTest` 6/27, `CreditSpendTest` 10/43, `CreditTopupTest` 6/20                                                                |
| AiGateway and model binding            | 23–26             | `CreditSpendTest`, `AiModeTest` 16/75                                                                                                  |
| Model config and pricing sync          | 27–30             | `AdminAiSettingsTest` 9/52, `PricingSyncTest` 6/19                                                                                     |
| Premium gating of F4/F5 and Home       | 31–34             | `PremiumAccessTest` 12/52 plus the review and progress suites                                                                          |
| AI Mode                                | 35–42             | `AiModeTest`, `AiModeAvailabilityTest` 4/14, `AiQuestionLockTest` 5/41, `AvatarPrototypeTest` 3/11, `AvatarPreferenceTest` 12/114      |
| Learner billing and credit history     | 43–45             | `BillingHistoryTest` 3/60                                                                                                              |
| Audit, income, outcome, reconciliation | 46–51             | `FinancialLedgerTest` 8/43, `FinanceReconciliationTest` 3/15, `AuditTrailTest` 6/32, `AuditLogViewerTest` 5/68                         |
| Admin pages and policies               | 52–53             | `AdminFinanceReportsTest` 10/130, `AdminPlanManagementTest` 13/114, `AdminSubscribersTest` 13/101                                      |
| Plans as admin-managed records         | decisions section | `PlansPageTest` 9/133, `AdminPlanManagementTest`, `SubscriptionChangeTest` 10/34                                                       |
| Subscribers directory                  | 61–68             | `AdminSubscribersTest` 13/101                                                                                                          |

## 4. Edge-case ledger (F17 "Edge cases", this pass)

| Edge case                                   | Evidence                                                                                                                                                                                              |
| ------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Webhook delivered twice                     | `StripeWebhookTest` replay no-op; `CreditGrantTest` same-invoice grant once under a fresh event id; `FinancialWebhookTest` and `FinancialLedgerTest` unique `(type, stripe_ref)`                      |
| Webhook arrives out of order                | **New:** `customer.subscription.deleted` ends premium through the real screen; a later-arriving `invoice.paid` still funds the paid period's 500 credits yet does not reopen Review                   |
| Renewal payment fails                       | **New:** `invoice.payment_failed` notifies and leaves access exactly as Stripe left it — no local dunning guess                                                                                       |
| Two calls contend for the last credits      | **New:** overlapping `DrawCredits` calls on two grants meter both in full (`0.15 + 0.15` against `0.2`), the debt lands on the last-drawn grant, displayed balance clamps at 0                        |
| Overshoot / grant expiry / plan no-rollover | `CreditSpendTest` overshoot and expired-grant exclusion; `CreditGrantTest` renewal expires the old allowance                                                                                          |
| Second trial attempt; subscribing on day 3  | `TrialStartTest` once-per-account refusal; **new** `CreditGrantTest` case: the first subscription invoice expires the whole untouched trial grant the same day and grants the plan's 500 in its place |
| Late refund after aggregation               | **New:** the refund joins the day it occurred on the next `finance:aggregate` run; the previously aggregated day and both transaction rows stand untouched                                            |
| Unreachable provider                        | `CreditSpendTest` records no usage and draws nothing                                                                                                                                                  |

## 5. Checks run

| Check                                    | Result                                |
| ---------------------------------------- | ------------------------------------- |
| `composer rector`                        | Clean — no changes required.          |
| `vendor/bin/pint --dirty --format agent` | Clean (one import-order fix applied). |
| `composer types:check` (PHPStan)         | No errors.                            |
| `php artisan test --compact` (full)      | 1,811 passed, 15,360 assertions.      |
| `npm run check`                          | 438 files formatted, no lint errors.  |
| `npm run types:check` (vue-tsc)          | Clean.                                |

## 6. Not verified in this pass — open items

These are honest gaps, not failures. None contradicts a claim above.

1. **Live Stripe round-trip.** Checkout with a real test card, 3-D Secure, and real webhook delivery against the dashboard-created products, prices and endpoint (F17 open question 5). All webhook behaviour here used signed synthetic payloads through the real endpoint.
2. **Physical-device sign-offs.** Phone-width checkout, real `speechSynthesis` voice behaviour across browsers, and on-device Whisper capture. The automated contracts exist (including the boundary-event timing fallback); the browser matrix was deferred, as it was for Phase 6.
3. **Retention configuration against local law** and the tax/export-form open questions (F17 open questions 1–3) remain product decisions, not code states.
4. **Audit-table database privileges** (no `UPDATE`/`DELETE` rights for the production database user) are a deployment step, recorded in the spec; the code-level guards are tested.
5. **Scheduler presence** for `finance:aggregate`, reconciliation and `ai:sync-pricing` on a production host is an environment concern; each command's behaviour is tested.

## 7. Design documents synced by this pass

- `feature-F17-Premium.md` — status moved from _planned_ to implemented-with-evidence, pointing at this report.
- `features.md` — F17 marked shipped; the Notebook/Premium "planned behaviour" preface corrected.
- `spec.md`, F4, F5, F7, F15, F16 and the Notebook documents already carried the Premium decisions and cross-links; verified consistent with the build and left intact.
