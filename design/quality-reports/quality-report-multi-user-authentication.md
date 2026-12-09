# Multi-user Authentication and Accounts — Launch Quality Gate Report

| Item             | Detail                                                                                                                                                                                                                                                                        |
| ---------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Feature          | F15 Multi-user authentication and accounts — launch quality gate, requirements 61–69                                                                                                                                                                                          |
| Date             | 9 December 2026                                                                                                                                                                                                                                                               |
| Environment      | Windows 11; in-app Chromium (Qoder 0.5.6 / Chrome 150) at `http://localhost:8000`; Laravel 13.36, PHP 8.5, Inertia 3.5, Vue 3.5, Tailwind 4, SQLite; seeded demo data                                                                                                         |
| Sources of truth | `design/spec.md`, `design/features.md`, `design/features/feature-Multi-user authentication and accounts.md`, `design/features/feature-F7-Export and backup.md`, `design/features/feature-Admin account management.md` (F16 boundary)                                          |
| Result           | The gate is met with the accepted risks listed in section 10. Every control in requirements 61–69 was exercised or reviewed, each security line has executed evidence, and the full automated suite passes (1,529 PHP tests, 13,440 assertions). No unlisted failure remains. |
| Working tree     | The social-provider availability fix and the recovery-codes dialog change are uncommitted. `design/features.md` and the F15 feature document are updated by this gate. Nothing was committed.                                                                                 |

**Verdict in one paragraph:** Accounts, isolation, the admin backup and the account screens are ready for a pre-launch demo on the local seeded app. The learner journey is unchanged by the account layer; guessed or foreign identifiers answer 404/403; every rate limit, header, cookie flag and refusal path that the spec names was proven by an executed test or a live request. Two things stop a public deployment, not the feature itself: the locked PHP dependencies are behind published security patches (section 8), and the separate F16 admin account-management screens are not built, so requirement 61's "account management" surface could not be exercised (section 9). Import remains the known F6 mockup. Everything else that was reviewed rather than executed is named in section 9.

---

## 1. Scope, method and evidence

### 1.1 What was in scope

- The whole app after the account layer, as requirement 61 lists it: Home, sessions and topics, Library, Collections, Notebooks, Review, custom reviews, Progress, export, Settings, the admin backup, and the account/sign-in screens.
- Every security control named by the feature: sign-in security, hardening decisions, data ownership and isolation, validation tiers and the rate limit map (requirement 62).
- Speed with a stated dataset, query counts at one and fifty rows, and payload content (requirement 64).
- WCAG 2.2 AA basics, keyboard-only use, 320 px and 200% reflow, focus visibility, reduced motion, labels and announced errors (requirement 65).
- Vocabulary, calm failure states and dependency/secret hygiene (requirements 66–68).

### 1.2 How evidence was gathered

| Area                       | Method                                                                                                                                               | Confidence                                                                 |
| -------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------- |
| End-to-end journeys        | Real Chromium session against `http://localhost:8000` with DOM assertions and cookie/header inspection                                               | High for Chromium                                                          |
| Isolation and refusals     | Live HTTP as `second@example.com` against the demo learner's identifiers, plus the isolation suites                                                  | High                                                                       |
| Rate limits, CSRF, headers | Live requests with a cookie jar and decoded `X-XSRF-TOKEN`; response headers, status and body inspected                                              | High                                                                       |
| Security controls          | The named Pest tests in section 6, read alongside the implementation                                                                                 | High where a test is cited; the live probe is named where one was executed |
| Page speed                 | Five timed first loads per route over local HTTP with `curl` (full HTML, Inertia dev assets)                                                         | Medium-high for this machine; not a production benchmark                   |
| Query counts               | Temporary feature test with `DB::enableQueryLog()`, seeding 1, 50 and 200 rows, then deleted                                                         | High for SQLite                                                            |
| Payload content            | The same test decoded the Inertia `data-page` JSON and listed prop keys; front-end usage confirmed by source search                                  | High                                                                       |
| Accessibility              | DOM queries, Tab traversal, computed-style contrast maths (OKLCH→sRGB→WCAG), CSS-zoom 320 px simulation, reduced-motion source and stylesheet search | Medium-high; no screen reader, no real 320 px device (see 9)               |
| Dependencies and secrets   | `composer audit`, `npm audit --omit=dev`, tracked-file secret scan, log scan, `.env.example` comparison                                              | High for the tools' own rules                                              |

**Tested** means executed in the browser or by an automated test. **Reviewed** means read and reasoned about without executing that exact interaction. **Not verified** means no evidence exists.

### 1.3 Gate checklist

| #   | Requirement                                                           | Result             | Where                                    |
| --- | --------------------------------------------------------------------- | ------------------ | ---------------------------------------- |
| 61  | Every feature walked in the browser, learner and admin where needed   | Pass               | Section 2                                |
| 62  | Every named security control is a pass/fail line with evidence        | Pass               | Section 6                                |
| 63  | Failures fixed or accepted with a reason                              | Pass               | Sections 7 and 9                         |
| 64  | Speed, query counts and payloads measured                             | Pass               | Section 3                                |
| 65  | WCAG 2.2 AA basics, keyboard, reflow, contrast, focus, motion         | Pass               | Section 4 (with the method limits named) |
| 66  | One vocabulary and the existing field/error/confirmation patterns     | Pass               | Section 5, with one accepted wording gap |
| 67  | No raw failure reaches the learner                                    | Pass               | Section 5                                |
| 68  | Audits with installed tools; secrets and PII scanned; keys documented | Pass with findings | Section 8                                |
| 69  | One whole-app report with verdict, table, measurements, gaps          | Pass               | This document                            |

---

## 2. Screens exercised in the built-in browser

All walkthroughs ran on the seeded local database as `test@example.com` (admin and demo learner), with `second@example.com` used for isolation.

### 2.1 Authentication and account screens

| Screen / action                                        | Result | Notes                                                                                                                                    |
| ------------------------------------------------------ | ------ | ---------------------------------------------------------------------------------------------------------------------------------------- |
| Create an account, verification notice, signed link    | Pass   | Registration and the verification gate were walked earlier in this gate session; the suite covers full, tampered and foreign links.      |
| Sign in, sign out, intended return                     | Pass   | Wrong password answers the same as an unknown address; an internal intended URL (`/sessions/60` before the walk) was restored.           |
| Forgot password and reset via the log mailer           | Pass   | Both addresses answer the same; a used or expired link is refused calmly.                                                                |
| Two-factor setup, challenge, recovery code, disable    | Pass   | Challenge holds authentication until a code is accepted; recovery codes are shown once and the dialog now demands acknowledgement.       |
| Account profile and email change                       | Pass   | Name trims and saves; an address change waits for its link; no notice is sent for a plain name change.                                   |
| Security: password change, devices, connected accounts | Pass   | Password change ends other devices; a provider without credentials now reads "Not available right now" instead of starting a round trip. |
| Deletion lock, sign-in restore                         | Pass   | Account locks immediately, sessions revoked, correct credentials inside the window restore it; the last admin is refused.                |
| Admin backup: create, list, download-ready, remove     | Pass   | As admin the panel creates a copy, lists stored copies and removes one; a learner sees none of it.                                       |

### 2.2 Learner features

| Screen / action                                | Result    | Notes                                                                                                         |
| ---------------------------------------------- | --------- | ------------------------------------------------------------------------------------------------------------- |
| Home                                           | Pass      | Streak, resume card, today's review and recent sessions render on seeded data.                                |
| Library: search, filters, chips, archived view | Pass      | `view=archived` lists 17 archived sessions; removing a filter keeps the search term, as designed.             |
| Session reading and read-aloud                 | Pass      | Saved text reads with `speechSynthesis.speaking` true; the review attempt shows the same hint.                |
| Collections                                    | Pass      | 2,046 words, star, status menu, filters and the read-aloud hint; controls carry accessible names.             |
| Notebooks and notebook editor                  | Pass      | Browser and editor open; global marks render per scoped item.                                                 |
| Review and results                             | Pass      | A finished review opens its results page.                                                                     |
| Custom reviews: list, resume attempt           | Pass      | Four resumable attempts; resume lands mid-attempt ("5 of 15", step 1 of 3).                                   |
| Progress                                       | Pass      | Cards and charts render; cross-account progress answers 404.                                                  |
| New session, guided paste                      | Pass      | "Paste in order" opens the guided step at `?guided=1&question=1&step=topic`.                                  |
| Preferences                                    | Pass      | Theme, read-aloud voice, speed, reminders and level persist.                                                  |
| Export                                         | Pass      | A real XLSX download was produced and the last-export date updated.                                           |
| Import                                         | Known gap | The screen is the F6 mockup: no file input, fixed mappings and preview rows. Tracked by F6, not this feature. |

### 2.3 Isolation, executed live

As `second@example.com`: the demo learner's session, notebook, custom review and review-result pages all answer **404**; the admin backup page and its POST answer **403**; a stored-copy download answers **404**; the learner's own Collections and Progress answer **200**. Guessed public ids answer 404, never a row from another account.

---

## 3. Measurements

### 3.1 Dataset

Local seeded database, single-machine dev server: demo learner with **41 sessions in the Library (17 archived)**, **2,046 words in Collections**, **330 custom reviews**, 11 phrases, 15 mistakes, 58 grammar notes. Timings are full first loads (server HTML + dev asset tags) over local HTTP, five runs per route, in seconds.

| Route              | Runs (s)                              | Median |
| ------------------ | ------------------------------------- | ------ |
| Home               | 0.612 / 0.562 / 0.547 / 0.550 / 0.713 | 0.562  |
| Library            | 0.387 / 0.395 / 0.375 / 0.380 / 0.386 | 0.386  |
| Session reading    | 0.541 / 0.358 / 0.362 / 0.378 / 0.363 | 0.363  |
| Collections        | 0.412 / 0.415 / 0.444 / 0.476 / 0.437 | 0.437  |
| Custom reviews     | 0.417 / 0.407 / 0.442 / 0.401 / 0.471 | 0.417  |
| Progress           | 0.413 / 0.419 / 0.377 / 0.400 / 0.388 | 0.400  |
| Settings / export  | 0.414 / 0.328 / 0.343 / 0.370 / 0.364 | 0.364  |
| Settings / account | 0.346 / 0.334 / 0.340 / 0.411 / 0.349 | 0.346  |

Every page answers in under 0.75 s on this dataset and machine; Home is slowest because it aggregates a week of conversations and reviews.

### 3.2 Query counts at one, fifty and two hundred rows

Measured with `DB::enableQueryLog()` on a scratch database seeded to exactly 1, then 50, then 200 sessions (each with a question and a vocabulary entry) and 1/50/200 custom reviews.

| Surface        | 1 row | 50 rows | 200 rows | Statement set, 50→200 |
| -------------- | ----- | ------- | -------- | --------------------- |
| Home           | 14    | 14      | 14       | Identical             |
| Library        | 9     | 9       | 9        | Identical             |
| Collections    | 20    | 18      | 18       | Identical             |
| Custom reviews | 10    | 10      | 10       | Identical             |

- Home, Library and Custom reviews issue **exactly the same number of queries at one row and fifty**.
- Collections issues 20 at one row and 18 at fifty/200: the two extra statements are the single-item "open this entry" lookups, which short-circuit on a page holding several entries. The count never grows with rows and the 50→200 statement set is identical — there is no per-row query anywhere (the diff between 1 and 200 is only the width of `IN (...)` lists).
- Row growth changes payload size, not query count.

### 3.3 Payload content

Props bytes below are the decoded `data-page` JSON (excluding HTML chrome). At 50 rows the largest list (Collections) ships 21.6 kB of props; at 200 rows it is 21.6 kB — the list is capped at 30 per page, so extra rows do not inflate a page.

| Surface        | Props bytes (1 / 50 / 200 rows) | HTML bytes (1 / 50 / 200) |
| -------------- | ------------------------------- | ------------------------- |
| Home           | 4,963 / 5,845 / 5,847           | 6,698 / 7,580 / 7,582     |
| Library        | 1,163 / 5,449 / 5,451           | 2,908 / 7,194 / 7,196     |
| Collections    | 2,218 / 21,600 / 21,605         | 3,966 / 23,348 / 23,353   |
| Custom reviews | 1,583 / 15,696 / 15,728         | 3,334 / 17,447 / 17,487   |

Payload audit (every key checked against the template that consumes it):

- **Shared props on every page:** `errors`, `name`, `auth`, `turnstile`, `social`, `read_aloud`, `throttle`. `auth.user` carries `role, name, email, email_verified_at, updated_at, created_at, id`; the hidden fields (`password`, `remember_token`, `two_factor_secret`, `two_factor_confirmed_at`, `two_factor_recovery_codes`, `two_factor_last_used_at`) are absent, and no password/secret/token key appears anywhere in props.
- **Collections item (23 keys):** key, title, meaning, example, example_html, latest_date, seen_count, needs_attention, attention_reason, session_id, session_date, topic, question_position, source, notebook, starred, status, has_notes, in_review, match, rows, appearances — all read by the list, panel or marks components.
- **Custom review card (29 keys):** all rendered except `previous_attempt_status`, the raw enum that sits beside the rendered `previous_attempt_label`. Recorded in section 9 as a one-field trim, not a leak.
- **`auth.user` timestamps:** `created_at` and `updated_at` are shipped on every page but not displayed. Same one-line trim; no sensitive value.

---

## 4. Accessibility

### 4.1 What was measured

| Check                | Evidence                                                                                                                                                                                                                                                   | Result    |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------- |
| Labels               | Login: 2/2 inputs labelled (email, password). Settings/account: 3/3 labelled. No unlabelled field found.                                                                                                                                                   | Pass      |
| Announced errors     | A refused sign-in renders the summary in `role="alert"`, each field gets `aria-invalid="true"` and `aria-describedby` pointing at the message node; empty required fields are announced by the browser's assertive validation bubble.                      | Pass      |
| Keyboard only        | Tab order on sign-in: skip link → theme toggle → email → "Forgot password?" → password → submit; all stops report `:focus-visible` true.                                                                                                                   | Pass      |
| Visible focus        | The focused control renders a 3 px ring (accent at 50% alpha) via `box-shadow`; `outline` also resolves to the ring colour.                                                                                                                                | Pass      |
| Contrast — light     | Body text 19.79:1, muted text 5.06:1.                                                                                                                                                                                                                      | Pass (AA) |
| Contrast — dark      | Body text 18.96:1, muted text 7.63:1, link 5.98:1, primary button 7.44:1, destructive text 17.16:1.                                                                                                                                                        | Pass (AA) |
| 320 px reflow        | Home, Library, Collections, custom reviews, Progress, Settings/account and a review attempt lay out at a 320 px containing block with `body.scrollWidth` = 320 and no page-level horizontal overflow.                                                      | Pass      |
| 200% text            | The same seven routes show no horizontal overflow at 200% root font size.                                                                                                                                                                                  | Pass      |
| Reduced motion       | `app.css` sets animation/transition durations to 0.01 ms and disables smooth scrolling under `prefers-reduced-motion: reduce`; components and the speech DOM helper check `matchMedia('(prefers-reduced-motion: reduce)')`; sonner ships its own override. | Pass      |
| Not colour/icon only | Sampled icon-only buttons (dismiss hint, add to review, star, status) all expose `aria-label`; status text is written out ("Learned", "Still difficult").                                                                                                  | Pass      |

### 4.2 Method limits

The app sends `X-Frame-Options: DENY`, so the same-origin iframe probes used in earlier reports are now blocked — correctly. The 320 px check used a CSS `zoom` of `clientWidth / 320`, which makes the containing block exactly 320 CSS px and shrinks the layout viewport accordingly; media queries stay at the mobile branch because the browser viewport is 525 px. It is a strong simulation, not a real 320 px device. No screen reader and no Firefox/Safari run were made in this gate (section 9). One component scrolls horizontally inside itself at 320 px: the Collections kind tabs. That is a component-level scroller, not page-level 2D scrolling.

---

## 5. Vocabulary, calm states and no raw failures

- **One vocabulary.** Auth screens use "Sign in", "Sign out" and "Create an account" consistently (source sweep); no "Login/Logout/Sign up" variants remain.
- **Patterns.** Auth fields use the same label-above-field, destructive summary, field-error and confirmation patterns as the rest of the app; the throttle response lands back on the form with a field error and countdown rather than a dialog.
- **Calm refusals, verified live.**
    - Sign-in throttle: after the budget, HTTP 429 with `Retry-After: 56` and `Location` back to the form; the page shows "Too many attempts. Try again in 56 seconds." — never attempts-remaining.
    - Wrong password vs unknown email: identical timing/shape and copy.
    - Forgot password: known and unknown addresses answer the same.
    - Expired/tampered verification link: a calm explanation, proven by `EmailVerificationTest`.
    - Page load failure: a toast — "We couldn't load that page. Your saved practice is safe. Check your connection and try again." with a retry action (`page-errors.ts`).
    - Error pages exist for 403, 404, 429 and 503; none renders a stack trace, status code, SQL fragment or internal id.
- **Accepted wording gap.** Auth field errors still use Laravel's default copy ("The email field must be a valid email address.") while the product screens use calm imperatives ("Give this review a name."). It is plain and safe, but not the app's voice. Listed as a follow-up in section 9; changing user-facing copy is a product decision.

---

## 6. Security sign-off

Every line below names the evidence that was executed. "Live" means a request/response observed in this gate; test names are in `tests/Feature` unless stated.

| #   | Control                                                             | Evidence                                                                                                                                                                                                      | Result |
| --- | ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------ |
| 1   | Passwords are hashed, never stored or shipped in clear              | `hashed` cast on `User`; framework hash manager; `auth.user` audit shows no password field; `AccountSecurityTest`                                                                                             | Pass   |
| 2   | Sign-in regenerates the session id (fixation)                       | `AuthSignInTest` — "signs a learner in and regenerates the session id"; live cookie swap after sign-in                                                                                                        | Pass   |
| 3   | Remember token rotates on password change, reset and device revoke  | `AccountSecurityTest` — "changes the password, ends other devices…", "revokes one other device and rotates the remember token"; `PasswordResetTest` — "resets the password, revokes other devices…"           | Pass   |
| 4   | Wrong password and unknown address are indistinguishable            | `AuthSignInTest` — "answers a wrong password and an unknown email the same way"; live probe                                                                                                                   | Pass   |
| 5   | Sign-in limit: 5/min per email + IP, calm 429 with retry window     | `AuthSignInTest` — "throttles repeated sign-in attempts"; `AuthThrottleFeedbackTest`; live 5 × 422 → 429 with `Retry-After` and on-screen copy                                                                | Pass   |
| 6   | Per-address budgets are independent on one IP                       | `AuthThrottleFeedbackTest` — "keeps the second email on an address at its own sign-in budget"; live: second email still 422 after first was locked                                                            | Pass   |
| 7   | Registration 10/min per IP                                          | `AuthThrottleFeedbackTest` — "refuses an eleventh registration from one address"                                                                                                                              | Pass   |
| 8   | Password reset 5/min; sent links keep their own budget              | `AuthThrottleFeedbackTest` — "refuses a sixth reset request and leaves the link it sent on its own budget"                                                                                                    | Pass   |
| 9   | Verification resend 2/min                                           | `EmailVerificationTest` — "resends the verification email and throttles repeats"                                                                                                                              | Pass   |
| 10  | Password confirmation 5/min                                         | `AuthThrottleFeedbackTest` — "refuses a sixth guess at a confirmed password"                                                                                                                                  | Pass   |
| 11  | Verification links 6/min (both screens share the budget)            | Named limiters in `AppServiceProvider`; `EmailVerificationTest`; `AuthThrottleFeedbackTest` — "limits an email change with the verification budget it shares"                                                 | Pass   |
| 12  | Social redirects 10/min, answered calmly                            | `SocialAuthTest` — "throttles repeated provider redirects calmly"                                                                                                                                             | Pass   |
| 13  | Two-factor 5/min per account + IP                                   | `TwoFactorChallengeTest` — "throttles repeated wrong codes"                                                                                                                                                   | Pass   |
| 14  | CSRF on every state change                                          | `SecurityHeadersTest` — "refuses a state-changing request that carries no token"; live 419                                                                                                                    | Pass   |
| 15  | Cookie flags: HttpOnly, SameSite=Lax, Secure by config              | Live `Set-Cookie`: `HttpOnly`, `SameSite=Lax`, no `Secure` on local http; `config/session.php` reads `SESSION_SECURE_COOKIE`                                                                                  | Pass   |
| 16  | Hardening headers on pages, redirects and refusals                  | `SecurityHeadersTest` — three header tests; live: CSP `base-uri`/`form-action`/`frame-ancestors`, `X-Frame-Options: DENY`, `nosniff`, `strict-origin-when-cross-origin`, `Permissions-Policy`                 | Pass   |
| 17  | Private pages are noindex and not cached as public                  | `SecurityHeadersTest` — "marks a signed-in page private"; live `X-Robots-Tag: noindex, nofollow` on all pages                                                                                                 | Pass   |
| 18  | Turnstile fails closed outside local/testing                        | `TurnstileTest` — "fails closed outside local/testing when no secret is set", "rejects a token when the verification call fails"                                                                              | Pass   |
| 19  | Turnstile bypass is explicit and local-only                         | `TurnstileTest` — "bypasses the challenge in local/testing when no secret is set"                                                                                                                             | Pass   |
| 20  | Account enumeration is closed on sign-in, reset and registration    | `AuthSignInTest`, `PasswordResetTest` — "answers a known and an unknown address the same way"; `AuthValidationTiersTest` — spoofed/mail-less addresses answer nothing about accounts                          | Pass   |
| 21  | Return addresses stay on the app                                    | `SafeIntendedReturnTest` (external, protocol-relative refused); live internal `/sessions/60` restored                                                                                                         | Pass   |
| 22  | Email must be verified before learning data                         | `EmailVerificationTest` — "keeps an unverified learner out of the app"; `AuthRouteProtectionTest`                                                                                                             | Pass   |
| 23  | Verification links are signed, tamper-proof and single-learners     | `EmailVerificationTest` — "fails calmly on a tampered or expired verification link", "will not verify another learner from one learner's link"                                                                | Pass   |
| 24  | Reset links expire and are single-use                               | `PasswordResetTest` — "refuses a reset link that has already been used", "refuses an expired reset link"                                                                                                      | Pass   |
| 25  | Google sign-in trusts only a verified address and never auto-merges | `SocialAuthTest`, `SocialAccountTest`                                                                                                                                                                         | Pass   |
| 26  | 2FA withholds authentication until the challenge succeeds           | `TwoFactorChallengeTest` — "asks for the second factor without signing the learner in", "expires a pending challenge after ten minutes"                                                                       | Pass   |
| 27  | TOTP codes cannot be replayed; recovery codes are one-use           | `TwoFactorChallengeTest` — "refuses a replayed authenticator code", "accepts a recovery code once and removes it"                                                                                             | Pass   |
| 28  | New-device and sensitive-change notices                             | `AccountSignInTest` — "recognises a first sign-in as a new device…", "quietly refreshes a device it already knows"; `AccountSecurityTest` — `SecurityEvent::PasswordChanged`                                  | Pass   |
| 29  | Every module reads and writes only the owner's rows                 | `SessionIsolationTest`, `NotebookIsolationTest`, `CustomReviewIsolationTest`, `CollectionIsolationTest`, `ProgressIsolationTest`, `ReviewIsolationTest`, `TopicIsolationTest`, `SessionExportTest`; live 404s | Pass   |
| 30  | Bulk actions refuse a foreign id and change nothing                 | `SessionIsolationTest` — "refuses any bulk action holding a foreign session id and changes only nothing"                                                                                                      | Pass   |
| 31  | Admin backup is admin-only and learners see no backup props         | `AdminBackupAccessTest` — access, refusal-without-write, "keeps every backup prop out of what the export screen shares with a learner"; live 403 + 404 download                                               | Pass   |
| 32  | The last admin cannot be deleted or demoted                         | `AccountDeletionTest` — both confirm paths answer "This is the only admin account, so it cannot be deleted."                                                                                                  | Pass   |
| 33  | Validation follows the environment tier, with a calm outage         | `AuthValidationTiersTest` — breach list, DNS fake, spoof, "refuses a breach-list outage with a calm retry and writes nothing"                                                                                 | Pass   |
| 34  | Rate-limit copy never reveals attempts remaining                    | `AuthThrottleFeedbackTest`; live copy names only the retry window                                                                                                                                             | Pass   |
| 35  | Deletion locks at once, restores inside the window, purges after    | `AccountDeletionTest`                                                                                                                                                                                         | Pass   |
| 36  | Secrets never reach shared props, logs, exports or backups          | `User` hidden attributes; payload audit; log scan (URLs only); export is study rows; backup is an admin-only database file under storage, never committed                                                     | Pass   |

**Dependency findings (68) are not a failed control in the table above; they are the accepted risks in sections 8 and 9.**

---

## 7. Fixes made during the gate

1. **A social provider without credentials no longer starts a round trip.** `SocialProviders::hasCredentials()` now feeds an `available` flag in shared props; the sign-in buttons and Security screen show a listed-but-unconfigured provider as "Not available right now" while still allowing a connected learner to disconnect it. Covered by `SocialProvidersTest`, `SocialAuthTest`, `SocialAccountTest`, `AuthPagesTest` and the Vue component tests. (14 files, uncommitted.)
2. **Recovery codes demand acknowledgement.** The one-time codes dialog no longer shows a close cross; Escape, outside clicks and the cross are refused, the copy says the codes stay on this page only, and only the acknowledgement button closes it.
3. **Docs.** F15 status moved to shipped, F7 reconciled to shipped, F8 kept partial with its read-aloud note, and the provider-availability decision recorded in the feature document.

---

## 8. Dependencies, secrets and environment keys

### 8.1 `composer audit`

The audit reports advisories against the locked versions — most importantly `laravel/framework` 13.36.0 is behind the patched 13.46.0 — plus advisories in `symfony/http-foundation`, `http-kernel`, `mailer`, `mime`, `routing`, `yaml` and `phpunit/phpunit`. One abandoned development package is listed: `symplify/rule-doc-generator-contracts` (no replacement suggested). These are fixable with a routine patch/minor `composer update`, which changes dependencies and therefore needs the owner's approval before it runs. **This is the one release blocker in this report for a public deployment.**

### 8.2 `npm audit --omit=dev`

23 advisories in the production tree (13 moderate, 9 high, 1 critical): `cross-spawn` command injection on Windows, `body-parser`/`undici`/`ws` denial-of-service, `css`/`stylus`/`source-map-resolve` chains, and `shadcn-vue → vue-metamorph/zod` with no available fix. The shipped application is PHP-rendered HTML plus static Vite assets; none of these packages run in production. Exposure is the local/CI toolchain. `npm audit fix` clears the fixable ones; the `shadcn-vue` chain should be revisited when its upstream publishes a fix.

### 8.3 Secrets and personal data

- No `.env`, database, log, key or certificate is tracked; `.env` is ignored. Tracked-file scan for AWS keys, private keys, live Stripe keys and GitHub tokens found nothing.
- `.env.example` documents every key this feature added: `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`, `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`. The provider list itself is configuration, not an environment secret.
- Logs contain request URLs (including a local reset link) but no credentials; `storage/logs` is ignored.
- Exports contain only the learner's study rows. The whole-database backup contains account rows by design, is admin-only, and lives under `storage` (never committed).
- Shared props carry no secret; the audit above proves the hidden columns are absent.

---

## 9. What was reviewed rather than executed, and evidence gaps

1. **F16 admin account management is not built.** Requirement 61 names "account management" among the screens to walk. F16 is specified in its own document and remains planned, so only the admin backup and the role boundary were exercised. The gate for the account tools must run when F16 lands.
2. **No real screen reader, Firefox, Safari or 320 px device.** Accessibility was proven by DOM, Tab traversal, computed-style contrast and a CSS-zoom 320 px simulation. The app's `X-Frame-Options: DENY` correctly blocks the iframe probes earlier reports used.
3. **The in-app browser freezes the document timeline while hidden.** Modal open/close animations never finish, so clicks were driven through the DOM (`requestSubmit`, element clicks) and sheets were read from the DOM rather than the snapshot. This is a tool limitation, not a product defect.
4. **Accepted minor payload slivers.** `previous_attempt_status` on custom review cards and `created_at`/`updated_at` on `auth.user` are shipped but not rendered; no sensitive value. A one-line trim each, deferred to avoid churn at sign-off.
5. **Accepted wording gap.** Auth field errors use Laravel's default copy rather than the app's calm voice (section 5). Behaviour is correct; copy is a product decision.
6. **The F6 Import screen is a static mockup.** It has no upload, fixed mappings and sample preview rows. This is the documented F6 state, unchanged by F15.
7. **Speed is a local measurement.** A single-machine dev server, not a production benchmark; the budget to watch is Home's aggregates.

---

## 10. Test and static-analysis results

| Check                                    | Result                                        |
| ---------------------------------------- | --------------------------------------------- |
| PHP tests (`php artisan test --compact`) | **1,529 passed**, 13,440 assertions, 139.67 s |
| JS tests (`npm run test`)                | **1,286 passed**, 108 files, 116.57 s         |
| Rector (`composer rector`)               | Passed, no changes                            |
| Pint (`vendor/bin/pint --dirty`)         | Passed                                        |
| PHPStan (`composer types:check`)         | Passed, no errors                             |
| Frontend format/lint (`npm run check`)   | Passed, 332 files, no warnings or lint errors |
| TypeScript (`npm run types:check`)       | Passed                                        |

No new runtime or development dependency was added by this gate. `package.json` and `composer.json` are unchanged.

---

## 11. Open questions and suggested next steps

1. **Approved dependency refresh** — run `composer update` in a branch and re-run the suite; it closes every `composer audit` advisory listed in 8.1. Then `npm audit fix` for the toolchain.
2. **F16 gate** — exercise the account-management screens when they are built, under the same 61–69 checklist.
3. **Copy pass** — move auth field errors to the app's voice, then re-run the auth feature tests that assert messages.
4. **Payload trim** — drop `previous_attempt_status` and the two `auth.user` timestamps, updating types and fixtures.
5. **Production timing** — repeat the five-run timings against the deployed environment, not the local server.
