# Multi-user authentication and accounts

## Summary

The app becomes a hosted service with real accounts while keeping the one-person study experience unchanged. Each learner creates an account, verifies their email, signs in with email and password or Google, and manages their profile, password, connected accounts, two-factor authentication, active sessions, data export, and account deletion — with a 7-day window to undo a deletion before it is permanent — from Settings. Every existing feature — practice sessions, Library, Collections, Notebooks, Review, Progress and export — reads and writes only the signed-in learner's rows. A guessed address returns "not found", never another learner's data.

This is an extension, not a rewrite. The existing screens, study rules, scoped identities and export layout stay as they are; they gain an owner. The "one learner" assumption in the older feature documents is superseded: each account now has that same private experience in isolation.

Because a whole-database dump contains every account, it remains an **admin/owner** capability. Regular learners keep the per-learner spreadsheet export defined by [F7](feature-F7-Export%20and%20backup.md). The daily backup schedule, stored copies and their last-run date are system-level and visible only to admins.

Admins also manage accounts themselves — finding an account, changing its role, locking it, and clearing what stops a learner signing in. That is specified in [Admin account management](feature-Admin%20account%20management.md), which narrows what "admin" means here and keeps every study row out of its reach.

A final gate closes the work. Once accounts and the admin tools are built, the whole app is walked on seeded data, measured for speed and accessibility, and every security control is signed off with evidence in `design/quality-reports/` — not inferred from a green test suite.

**Status:** planned. This document defines intended behaviour and acceptance criteria; it is not evidence that authentication or isolation has been implemented.

### Decisions

- **Hand-rolled authentication** on Laravel's built-in `Auth`, password broker, signed email-verification URLs and rate limiter, using the existing Actions, Requests, Queries, Resources and Support layers. Laravel Fortify is not used.
- **Google only** for social sign-in in this iteration, using `laravel/socialite`. The provider list is configuration, so GitHub or Microsoft can be added later without a schema change.
- **Optional TOTP two-factor authentication** with one-time recovery codes. No mandatory enrolment.
- **Cloudflare Turnstile** on public auth forms when configured. It fails closed in production and is explicitly bypassed in local/testing.
- **Email verification is required** before learning data is available.
- **Validation strictness follows the environment.** Production requires a strong, uncompromised password and an email address that is RFC-shaped, spoof-free and backed by an MX record. Local and testing keep the simple rules so the suite runs offline and demo addresses stay usable. One place decides each tier; nothing sets a weaker or stronger bar per screen.
- **Account deletion has a 7-day reversible window.** After re-authentication and typed confirmation the account locks at once and its sessions are revoked; signing in with the correct credentials before the window closes restores everything. A scheduled purge then permanently removes all owned rows after 7 days and frees the email. The learner is offered a final export first and is told that stored admin database copies are point-in-time files and are not retroactively scrubbed.
- **Security notices cover both sensitive changes and new-device sign-ins.** A sign-in from a device new to the account sends a notice; a known device sends none.
- **Admins cannot generate a per-learner export on someone else's behalf.** The whole-database copy is their only read across accounts.
- **Minimum role model:** Learner and Admin. Admin covers the whole-database backup and its schedule, plus the account-status and sign-in-help tools defined by [Admin account management](feature-Admin%20account%20management.md). Admins never browse another learner's study data.
- **A launch quality gate closes the feature.** Speed, clarity, consistency, accessibility and security are checked over the whole app on seeded data after the admin tools land, and each security control is signed off with evidence in `design/quality-reports/` rather than assumed from a passing suite.
- **Dev stage, no backfill:** ownership columns land in a fresh schema; the local database is reset and reseeded. Historical quality reports that describe a single-user app remain historical records.

### Assumptions

- The app is pre-launch; there is no production data to migrate. The user runs the reset (`migrate:fresh --seed`) when applying the schema.
- The existing "one learner" feature specifications describe one learner's experience. Their privacy assumption is replaced here: every learner now has that experience in isolation. The study rules themselves do not change.
- Database sessions are already enabled, so listing and revoking devices needs no new storage.
- Email is delivered by the deployment's mail provider. Locally the `log` mailer is enough to complete verification and reset flows.
- The production deployment can resolve DNS, reach the breach-list service over HTTPS, and run PHP with the intl extension that the spoofing check needs. Local and testing need none of the three, because the strict tier is off there.
- Tests stand in for the network. The framework's own DNS fake and a faked breach-list response cover the production tier, so no test performs a live lookup.
- The deployment's scheduler runs the account purge. If it is off, a due account stays locked and is purged on the next run; it is never deleted early.
- A Google account is trusted only for the email address Google reports as verified. A missing or unverified address cannot take over an existing account.
- The admin account is bootstrapped out of band (seeder or console command), never by self-registration.
- Session word/phrase and mistake identities stay text-derived. Isolation comes from an owner on every identity-keyed lookup and unique index, not from changing the identity strings.
- Child rows (questions, feedback entries, review items, ratings, attempt items) are reached through an owned parent. Only root and identity-keyed tables carry `user_id`.
- One signed-in account per browser session. Multiple tabs of the same account are allowed; "sign out other sessions" ends other devices, not other tabs on this device.
- The app still has no AI and no sharing. This feature adds neither.

### Dependencies

- Laravel 13 auth primitives: `Auth`, the `Password` broker, `MustVerifyEmail`, signed URLs, CSRF middleware and the database session driver.
- Nothing new for validation. The fluent `Password` and `Email` rules ship with the framework, `egulias/email-validator` is already a dependency, and the PHP intl extension that the spoofing check uses is present.
- New packages, each requiring approval: `laravel/socialite`; a maintained TOTP library (for example `pragmarx/google2fa`); a QR renderer (for example `bacon/bacon-qr-code`). Confirm each supports Laravel 13 before installing.
- Cloudflare Turnstile (external service, no package): site key and secret in configuration and environment.
- The existing Inertia 3 + Vue 3 + shadcn-vue layout, component and test conventions, and Wayfinder for generated route helpers.
- The existing `users`, `password_reset_tokens` and `sessions` tables, and the `Password::defaults()` policy already configured in `AppServiceProvider`.
- Every existing query, action, export and backup path, plus the full Pest suite, which must be brought under authentication.
- The [F7 export and backup contract](feature-F7-Export%20and%20backup.md), amended for multi-user privacy.

### Edge cases

- **A guest opens any app address.** They are sent to sign-in and returned to the intended internal address afterwards. A guest can still open the sign-in, registration and recovery screens and the landing page.
- **A signed-in learner opens another learner's session, notebook, review, custom review, attempt, topic or backup id.** The answer is 404, with no hint that the row exists.
- **A request payload references another learner's id** (topic, source session, notebook, review, item identity). Validation fails or the referenced row is not found; nothing is read or written.
- **Two learners save the same word or the same mistake pair.** They get separate marks, notes, schedules, ratings and export rows. Neither learner sees or changes the other's.
- **An email is registered twice, or Google returns an email that already has an account.** No duplicate account is created and no account is taken over; the learner proves ownership first.
- **Google returns no verified email.** The account is created unverified and must verify by email before using learning features.
- **A learner with 2FA loses their device.** Recovery codes are the only self-service route. Without them there is no bypass; support must not weaken this.
- **A password reset is used while signed in elsewhere.** The other sessions are revoked and the remember token rotates.
- **An email change is requested.** The new address must verify; the old address is notified; the account keeps its old email until confirmation, so a typo cannot lock the learner out.
- **The same email is confirmed for two accounts at once.** The database's unique constraint decides; the second confirmation fails calmly.
- **An account is deleted.** The account locks at once, every session is revoked, and the learner is emailed the date the purge will run. Signing in with the correct credentials before then restores the account and all its data. After the 7-day window the purge removes all owned rows and social links and frees the email. Stored admin database copies keep their point-in-time copy until retention removes them.
- **A learner registers an address whose account awaits deletion.** No new account is created and the pending account is not disclosed; the learner can restore it by signing in.
- **The last admin tries to delete or demote itself.** It is refused so backups stay manageable.
- **Turnstile's secret is missing in production.** Auth submissions fail closed with a calm retry message. In local/testing the bypass is explicit and covered by a test.
- **A rate limit is hit.** The learner is returned to the same screen with a calm retry message — never the framework's error page — and the response never reveals whether an account exists.
- **A password is longer than the cap.** Length is refused before hashing or any remote check, so no request spends effort on an unbounded string.
- **The breach-list service or DNS cannot be answered in production.** Registration and the email change refuse with the calm retry message and create nothing; a sign-in is unaffected, because looking an account up never touches DNS.
- **An account already owns an address the strict rules would refuse.** Stored addresses are never re-validated, so that learner keeps signing in. The strict rules judge only an address that is being entered now.
- **A non-admin or a guessed public id reaches a stored database copy.** The answer is 404/403, never a file.
- **A learner deletes a topic, notebook or session.** Only their own references are checked; another learner's same-named topic or same text is untouched.
- **An account is deleted while an export is being produced.** The export fails calmly with no partial success.
- **A learner signs in from a new device, or a sensitive change is made.** A security notice is sent to the account email; a known device or a repeat sign-in sends none.

### Goals

- Make each account's data private by construction, not by scattered checks.
- Keep the learner's day-to-day screens and study rules unchanged.
- Make sign-in, verification, recovery and account security calm and accessible on phone, tablet and desktop, in light and dark mode.
- Keep the admin surface minimal and honest: the whole-database copy is the only cross-account read, and the account tools around it stay in [Admin account management](feature-Admin%20account%20management.md).
- Leave one ownership rule, one current-learner boundary and one test helper, with no deprecated aliases.

### Requirements

#### Accounts and sign-in

1. The learner can register with name, email, password and password confirmation.
2. Registration enforces the password policy for its environment (requirements 54–55) and hashes passwords with the framework hasher. Plaintext passwords are never stored, logged or returned.
3. The learner can sign in with email and password, choose **Remember me**, and sign out. Sign-in regenerates the session; sign-out invalidates it.
4. Email verification is required before sessions, notebooks, collections, review, progress, export or settings data are available. The verification email can be resent.
5. Password reset works by email. The request answers the same way whether or not the account exists; only an existing account receives a single-use, time-limited link; requests are throttled; a successful reset revokes other sessions and rotates the remember token.
6. The learner can change their name and email. Changing email requires the current password, sends verification to the new address, notifies the old address, and keeps the account on the old address until the new one is confirmed. The new address must be unique across accounts and pass the email rules for an address the account is about to own (requirement 56).
7. The learner can change their password with the current password. A successful change signs out other sessions.
8. The learner can see active sessions with device/browser, IP address, last activity and a "this device" marker, and can revoke one session or all other sessions.
9. The learner can request deletion after re-authentication and an explicit typed confirmation. The account locks immediately, every session is revoked, and they are offered a final export and told the purge date. Signing in with the correct credentials within 7 days restores the account and all its data; a scheduled purge then permanently removes every owned row and frees the email after the window. A stored admin database copy is not retroactively scrubbed.
10. Settings exposes a clear Account area and a clear Security area, and the primary navigation has a user menu with Account, Security and Sign out.

#### Sign-in security

11. Registration, sign-in, password-reset request, reset submission, verification resend, password confirmation, social callbacks and 2FA verification are rate limited by account/email and by IP. Each budget, key and route is the rate limit map below. Hitting a limit returns the learner to the screen they were using with a calm retry message, never the framework's default 429 page, and the response keeps its 429 status. The message names the seconds left to wait and never the number of attempts remaining.
12. Sign-in and password-reset responses are generic, so the screens do not disclose whether an email is registered. Registration handles an existing email without publicly confirming it.
13. Public auth forms use Cloudflare Turnstile when configured. The server verifies the token with the remote IP, fails closed in production, and bypasses explicitly in local/testing.
14. Every state-changing auth request is CSRF-protected. The session id is regenerated on sign-in and privilege changes. Session cookies are httpOnly, sameSite and secure according to configuration.
15. Sign-in returns only to an internal intended address; an external return address is refused.
16. Security notices are sent for password, email, two-factor and connected-account changes, and for a sign-in from a device new to the account.
17. Passwords, two-factor secrets and recovery codes never appear in shared props, logs, exports or backups in readable form.

#### Hardening implementation decisions

- One middleware, `App\Http\Middleware\AddSecurityHeaders`, is the only place the header policy is written, and the exception pipeline applies the same code by hand. A page rendered for an error never comes back up the middleware stack, so without that the refused and missing pages would be the only screens a learner could get framed.
- The policy locks the base tag, form targets and framing, and marks a signed-in page `noindex, nofollow`. It leaves script and style sources to Inertia and Vite, and keeps microphone access allowed because recording is a core part of the product.
- A remembered return address is trusted in exactly one place, `App\Support\SafeIntendedUrl`, and every auth completion reads it through there. Only the path of a same-origin address survives — its scheme and host are discarded — so an address planted in the session can move a learner around the app but never off it. A refused address is still taken out of the session, so it cannot be tried again on the next request.

#### Social sign-in

18. Google sign-in starts with an OAuth redirect carrying state. Denied consent and provider errors return calmly.
19. A Google callback with no matching account creates an account from its verified email. A callback matching an existing account signs that learner in.
20. A guest callback never auto-links Google to an existing account. The learner signs in to the existing account first, then links Google with password confirmation. This prevents a takeover through a matching email.
21. A signed-in learner can connect and disconnect Google. Disconnecting is refused when it is the last usable sign-in method; a social-only learner must set a password first.
22. Providers stay configuration-driven: enabling another provider does not change the schema.

#### Two-factor authentication

23. Two-factor authentication is optional. Setup requires the current password, shows a QR code and secret, and enables only after a valid 6-digit code.
24. Enabling issues one-time recovery codes, shown once in a dialog that offers to copy them, and stored hashed. They can be regenerated with the current password.
25. When 2FA is enabled, a correct password does not complete sign-in. The learner must pass a TOTP or recovery-code challenge before the session is authenticated.
26. The challenge is throttled and never reveals whether a code, account or secret exists.
27. **Remember me** takes effect only after the challenge succeeds.
28. 2FA can be disabled only after re-authentication and a valid current code. A lost device uses recovery codes; there is no weaker bypass.
29. The challenge screen accepts both an authenticator code and a recovery code, with accessible errors and no secret in the page.

#### Two-factor implementation decisions

- The secret is stored with the model's encrypted cast; the recovery hashes are encrypted too. Only the pending setup screen ever receives the secret, grouped in fours, alongside a server-rendered QR code. No later page, shared prop, log or model serialisation carries it.
- Setup issues exactly eight recovery codes in an `XXXXX-XXXXX` format from an unambiguous alphabet (no `0/O`, `1/I/L`). Each is normalised before hashing, shown once and consumed on first use. The set is delivered in a flash and presented in a dialog on the Security screen, because codes shown quietly inside a card are codes never saved: the dialog opens itself, copies the whole set, and closes only on an explicit acknowledgement. Regenerating replaces the whole set immediately.
- TOTP verification accepts one step either side of now and stores the accepted counter, not the wall-clock second, as the replay guard. The code that confirmed setup therefore cannot be reused at the first sign-in.
- The pending challenge lives in the session for ten minutes with a regenerated session id, and holds only the learner id, the remember flag and the restore flag. A wrong code leaves it in place for a retry; only success or expiry clears it. Remember-me and a locked account's restoration are applied at completion, never at the password step.
- Password sign-in, social sign-in and a completed password reset all park at the same challenge. Social callbacks never bypass it, and a locked account reached through a provider is restored only after the code passes.
- Confirming setup ends every other session, because they were opened without the factor; the current session stays.
- Disabling requires the password when the account has one and always a current authenticator or recovery code. Regeneration requires the password, or a current code for a social-only account. Both routes return 404 when two-factor is already off.
- The challenge and management writes share a named limiter of five attempts per minute, keyed by the waiting account and the address. Every failure answers generically, so it never discloses whether an account, secret or code exists.

#### Data ownership and isolation

30. Every app route requires a signed-in, verified learner. Guests are redirected to sign-in; unverified learners are sent to verification.
31. Every root record (topics, sessions, notebooks, review sittings, custom reviews, settings) and every identity-keyed row (marks, review schedules, suggestion declines) has an owner. Social links, sessions and the account itself belong to the user.
32. Every read is constrained to the signed-in learner, including composed queries, raw query-builder reads, aggregates, searches, exports and backups. There is no unscoped web read path.
33. Every write assigns the signed-in learner as owner. Referenced ids must belong to that learner; a cross-learner reference is refused before any write.
34. Route model binding is owner-scoped. A guessed id returns 404, never another learner's row.
35. Per-learner uniqueness replaces global uniqueness where identities collide across learners: topic names, marks, schedules, suggestion declines and settings are unique per owner. Social identities stay unique per provider.
36. Topics remain shared between one learner's sessions and notebooks. Renaming or deleting one affects only that learner's references.
37. Lists, counts, pickers, suggestions, streaks, progress, recent results, review candidates and searches show only the learner's data.
38. Exports are per learner and include only that learner's sessions, notebooks, topics, study state, review history and custom attempts.
39. Deleting an account, notebook, session, review or custom review touches only that learner's data. Same text or same id patterns in another account are untouched.
40. Seeded demo data belongs to a demo learner. A second seeded learner proves isolation locally.
41. Every module has an isolation test that creates two learners with deliberately identical text and asserts no leakage.

#### Whole-database backup (admin)

Only these requirements bind the backup. The admin's account tools — listing, roles, suspension, remote sign-in help and their audit trail — are specified in [Admin account management](feature-Admin%20account%20management.md), which adds no cross-account read of study data.

42. Only an admin can open the whole-database Backup screen, start a copy, list stored copies, download them or change the daily schedule.
43. Non-admins receive 404/403, cannot discover stored copies, and see no backup entry in navigation.
44. The backup remains an unfiltered copy of the whole database, as F7 requires. It is never presented as a per-learner export.
45. The backup schedule, last database-backup date and retention are system-level settings, not learner preferences.
46. The last admin cannot be demoted or deleted while it is the only admin.
47. Admin status is assigned out of band. Self-registration can never create an admin.

#### Account management experience

48. Sign-in, registration, forgot/reset password, verification, password confirmation and 2FA challenge screens follow the existing mobile-first layout, dark mode and accessibility rules: labelled controls, visible focus and announced errors.
49. A guest landing page offers sign-in and registration. Signed-in learners see the existing Home.
50. The user menu and Settings navigation expose Account, Security, Preferences, Import and Export, plus Backup for admins, without crowding the mobile bottom bar.
51. Private pages are marked noindex. Auth pages never include private learning props.
52. Danger-zone actions (disable 2FA, disconnect the last provider, delete account) explain consequences and ask for confirmation.
53. Account screens remain usable with long names and emails, on narrow screens, by keyboard and with assistive technology.

#### Password and email validation

54. Where a learner supplies a password — registration, a reset, a change, and the first password on a social-only account — production enforces at least 12 characters and at most 256, at least one letter, both upper and lower case, at least one number, at least one symbol, and a password that does not appear in a known breach list.
55. Outside production the same fields require only the 8-character minimum, so seeded demo accounts and the test suite stay usable and make no network call.
56. Where a learner supplies an email address that the account is about to own — registration and a new address on the account screen — production requires an RFC-compliant address that is not a homoglyph of another address and whose domain answers for a mail exchanger, beside the existing uniqueness and 255-character rules.
57. Where an address is used only to find an existing account — sign-in, password-reset request and password confirmation — the shape and spoofing checks still apply in production but a DNS lookup never does, so a mail-infrastructure outage cannot lock a learner out of an account they already own.
58. One shared rule builder decides both tiers and the validation requests consume it. No screen names its own strength or email bar, and a new form inherits the tier it belongs to.
59. A remote check that cannot be answered in production is a refusal, never a pass. A breach-list or DNS failure returns the calm retry message and creates no account, no pending address and no notice.
60. Stored values are never re-validated. An address or password accepted earlier stays usable; the strict tier judges only what is entered now.

#### Validation implementation decisions

- Production is the strict tier, recognised the way the password policy and Turnstile already recognise it. A deployment is never asked to opt in to stronger rules; local and testing are what opt out.
- The production floor stays at 12 characters rather than dropping to 8, so accounts created now are not weaker than the ones the current policy already produced. Local and testing keep 8.
- The 256-character cap bounds the hashing work one request can demand. It limits cost, not ambition — a long passphrase still passes.
- Email gets two tiers rather than one. An address the account is about to own is worth a network check because it has to receive a verification link; an address used only to look an account up is not, because a lookup that consults DNS turns a mail outage into a sign-in outage.
- The rule builders live in `App\Support` beside the other shared rules — `PasswordPolicy` for the strength floor and `EmailPolicy` for the address checks — and each returns the rule for the tier it is asked for. Laravel's `Rule::email()` carries no application-wide default, so deciding the tier in one place is what keeps the five existing email fields from drifting apart.
- The spoofing check needs the intl extension, the MX check needs DNS, and the breach check needs outbound HTTPS to the password service. Each is skipped outside production and faked inside a test.
- Laravel's own breach verifier passes a password when the remote list cannot be read, so the app binds its own `App\Support\BreachListVerifier` to that contract for the whole process. An outage refuses with the calm retry message instead, which is what makes requirement 59 true everywhere rather than only where a request remembers to ask.
- Both tiers are covered: the production tier through the framework's DNS fake and a faked breach-list response with the environment forced to production, and the simple tier in the environment every other test already runs in.

#### Launch quality gate

61. Accounts are not released on the strength of the new screens alone. Every feature — Home, sessions and topics, Library, Collections, Notebooks, Review, custom reviews, Progress, export, Settings, the admin backup and account management — is exercised end to end in the built-in browser against the running app, on seeded demo data, as a learner and, where a screen differs for them, as an admin.
62. Security is confirmed, not assumed. Every control in Sign-in security, the hardening decisions, Data ownership and isolation, the validation sections and the rate limit map is a pass/fail line in the report, each with the evidence that shows it holding: the test that proves it, or the request and response that do.
63. A failed control blocks the release. It is fixed before sign-off, or written into the report as an accepted risk with its reason and who accepted it. No control is left unlisted, and no failure is left implied.
64. Speed is measured rather than described: a page answers in a stated time on a stated dataset, a list issues the same number of queries at one row and at fifty, and a screen's payload carries nothing it does not render. A measured regression is fixed or recorded as a budget the release accepts.
65. Every screen this feature adds or changes meets WCAG 2.2 AA and can be completed by keyboard alone: it reflows at 320 px and 200% zoom without loss, contrast meets the AA ratio, focus is always visible, motion honours the reduced-motion preference, fields have labels, errors are announced, and no control is understood only by its colour or icon.
66. One word means one thing across the app. Each task — create, rename, archive, delete, confirm, undo — looks and reads the same wherever it appears, and the auth screens, Settings and the admin area use the existing field, error and confirmation patterns rather than inventing their own.
67. A learner never meets a raw failure. Empty, refused, throttled, expired and error states say what happened and what to do next, in the calm voice the rest of the app uses, and no stack trace, status code, SQL fragment or internal identifier reaches them.
68. The release adds no dependency to check itself. Audits use what is installed: `composer audit`, `npm audit`, and a scan for secrets and personal data across the repository, logs, exports, stored backups and shared props. Every environment key the feature added is documented where the others are.
69. The gate ends in one report under `design/quality-reports/`, covering the whole app rather than one module: a verdict, the security table, the screens exercised in the built-in browser, the measurements behind every budget, the fixes made, what was reviewed rather than executed, and the evidence gaps named. A privacy or security claim in the product spec is true only if a line in that report proves it.

## Technical

This is a high-level implementation sequence, not a final file or schema design.

1. **Approve and configure dependencies.** Add Socialite and the TOTP/QR libraries. Configure Google and Turnstile credentials and document the environment keys. Confirm each package supports Laravel 13 before installing.
2. **Add the auth foundation.** Register, sign-in, sign-out, verify, resend, forgot/reset and password-confirmation routes; the matching Actions, Requests and notifications; named rate limiters; Inertia auth pages and a guest layout; `auth`, `verified` and `guest` middleware groups; protection for every existing app route.
3. **Add ownership at the schema level.** Add `user_id` to root and identity-keyed tables; add `social_accounts` and per-account device records for new-device notices; split per-learner `settings` from system settings; replace global unique indexes with per-owner ones; add `role`, the optional two-factor columns, the pending-email column and the deletion-request timestamp to `users`.
4. **Add one current-learner boundary.** A request-scoped resolver supplies the signed-in learner. Root and identity models gain an owner relation, a creating hook, an owner scope and owner-scoped route binding. A missing learner fails closed on web reads.
5. **Scope each module.** Sessions and topics; Library and bulk actions; Collections and marks; review candidates, sittings, ratings, schedules and declines; custom reviews and attempts; Notebooks and their candidates; Home and Progress; export. Every raw read joins from an owned root or filters by owner; owner indexes are added where reads need them.
6. **Build account management.** Account (name, email), Security (password, 2FA, sessions, connected accounts) and the danger zone (deletion with the 7-day lock, restore and purge window), with re-authentication and security notices, including a notice for a sign-in from a new device. Add the scheduled purge command and register it with the scheduler.
7. **Add Google sign-in.** Redirect/callback, state validation, verified-email rules, linking and unlinking, and tests that never auto-merge a guest.
8. **Add two-factor authentication.** Setup, confirmation, disable, recovery codes and the challenge screen, with throttling and session handling that withholds authentication until the challenge succeeds.
9. **Move the whole-database backup behind the admin role.** Keep F7's dump, storage, retention and schedule behaviour; hide the routes and navigation from learners; keep the export per learner. Add an out-of-band admin command.
10. **Harden.** Turnstile, enumeration-safe responses, security headers and cookies, noindex for private pages, security notifications, the environment tiers for password strength and email validity, and the two account writes the rate limit map now covers.
11. **Migrate the test suite and seeders.** Sign in a test learner by default; make root factories owner-aware; update seeders to demo learners; add the isolation and route-protection suites.
12. **Sync the design documents and verify.** Update the product spec, feature list and every feature assumption that said "one learner"; then run Rector, Pint, PHPStan, the full Pest suite, `npm run check` and `npm run types:check`, and complete an accessible browser pass.
13. **Close the gate.** With accounts and the admin tools built, walk every feature in the built-in browser on seeded data, measure the pages and payloads, confirm each security control with evidence, fix what fails, and write the launch quality report in `design/quality-reports/` beside the design documents.

### Ownership map

| Data                                                                           | Owner column              | Isolation rule                                       |
| ------------------------------------------------------------------------------ | ------------------------- | ---------------------------------------------------- |
| `users`, `social_accounts`, Laravel `sessions`                                 | self / `user_id`          | account-scoped                                       |
| `topics`                                                                       | `user_id`                 | unique per learner and normalised name               |
| `practice_sessions`                                                            | `user_id`                 | root; all child rows joined from an owned session    |
| `practice_questions`                                                           | via session               | never read without an owned session                  |
| `practice_feedback_entries`                                                    | via question or notebook  | never read without an owned parent                   |
| `notebooks`                                                                    | `user_id`                 | root; child entries via notebook                     |
| `collection_item_marks`                                                        | `user_id`                 | unique per learner, kind and item key                |
| `reviews`                                                                      | `user_id`                 | root for review items and ratings                    |
| `review_items`, `ratings`                                                      | via review                | joined from an owned review                          |
| `review_schedules`                                                             | `user_id`                 | unique per learner, kind and identity                |
| `review_suggestion_declines`                                                   | `user_id`                 | unique per learner, kind, identity and status        |
| `custom_reviews`                                                               | `user_id`                 | root for items, attempts and snapshots               |
| `custom_review_items`, `custom_review_attempts`, `custom_review_attempt_items` | via custom review/attempt | joined from an owned parent                          |
| `settings`                                                                     | `user_id`                 | per-learner key/value                                |
| `system_settings` (new)                                                        | none                      | backup schedule, last backup date and retention only |
| `database_backups`                                                             | admin/system              | admin-only routes; optional `created_by` for audit   |

### Rate limit map

Requirement 11 says what must be limited. This is the budget each one gets, so a change to a limiter is a change to this table as well.

| Limiter               | Budget        | What the key is                                                                                                          | Routes it guards                                                                                                     |
| --------------------- | ------------- | ------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------- |
| `login`               | 5 per minute  | the lower-cased email and the request address                                                                            | `POST /login`                                                                                                        |
| `register`            | 10 per minute | the request address                                                                                                      | `POST /register`                                                                                                     |
| `password-reset`      | 5 per minute  | the reset token when the form carries one, otherwise the lower-cased email; always with the request address              | `POST /forgot-password`, `POST /reset-password`                                                                      |
| `verification-resend` | 2 per minute  | the signed-in account, or the address when there is none                                                                 | `POST /email/verification-notification`, `PATCH /settings/account/email`                                             |
| `password-confirm`    | 5 per minute  | the signed-in account, or the address                                                                                    | `POST /confirm-password`                                                                                             |
| `password-change`     | 5 per minute  | the signed-in account, or the address                                                                                    | `PATCH /settings/security/password`                                                                                  |
| `verification-link`   | 6 per minute  | the signed-in account, or the address; both routes are signed as well                                                    | `GET /email/verify/{id}/{hash}`, `GET /settings/account/email/confirm/{id}/{hash}`                                   |
| `social`              | 10 per minute | the provider and the address, one budget shared by both legs of the round trip                                           | `GET /auth/{provider}/redirect`, `GET /auth/{provider}/callback`, `GET /settings/security/social/{provider}/connect` |
| `two-factor`          | 5 per minute  | the account waiting behind the challenge — the pending id from the session, else the signed-in account — and the address | `POST /two-factor-challenge`, and the two-factor setup, confirm, disable and recovery-code writes                    |

Two keys carry the intent rather than the mechanics. The email sits in the `login` key so one address cannot spend every learner's budget, and the address sits beside it so one mailbox cannot be probed from everywhere at once. The `two-factor` key is the account behind the challenge, never just the address, so a shared network cannot exhaust a learner's attempts. Every limiter that names an account builds its key in one place, `App\Support\AuthThrottleKeys`, so two limiters that mean the same account cannot drift into two different budgets.

A limit is answered inside the screen the learner is already using, not with the framework's error page. Where the learner was filling a field — sign-in, registration, a reset, the email change, a password change or confirmation, the second-factor challenge — the message returns as that field's error, so the form re-renders with the sentence where it belongs and nothing they typed comes back. Where the route has no form behind it, a signed verification link or a provider redirect, the message returns as a status on the screen they came from. One shared response callback, `App\Support\ThrottleFeedback`, makes that choice from the route name and is attached to every limiter in the map, so no limiter can fall through to the default page on its own. The response keeps its 429 status either way, so a client that distinguishes "try later" from "that failed" still can, and the client-side handler follows a refused form back to the screen it was submitted from rather than leaving it on a dead page.

**The wait is counted, and it is counted honestly.**

- The message names the seconds left, taken from the limiter's own retry window rather than an invented figure: "Too many attempts. Try again in 42 seconds." A message that only says "try again later" leaves the learner guessing whether to wait or start over.
- The time is shown; the number of attempts left never is. A retry-after is the same for anyone who hits that limit, while "3 attempts remaining" tells a guessing attacker exactly how much budget is still theirs to spend.
- The screen counts the seconds down and re-enables the form at zero, as a convenience rather than a gate. The server stays the authority: submitting early is refused again with the time that actually remains, and a wrong client clock can neither shorten the wait nor extend it.
- A refused attempt does not push the window back. The limit is checked before the counter is incremented, so hammering a locked form cannot turn a 42-second wait into a permanent one, and each refusal reports the same countdown the first one started.
- The countdown is quiet for assistive technology. The message is announced once when it appears; the ticking number is not a live region, and a re-render reports the time only when it reaches a new minute.
- A successful sign-in clears its own counter. A learner who waited out the window and got in has proved they own the account, and should not be punished at the next screen for the retries that got them there.

Two writes joined the map during hardening. Requesting an email change shares the `verification-resend` budget, because what it sends is a message, and the password change carries its own `password-change` budget, because an unthrottled current-password check lets a borrowed session guess it. Sign-out, provider disconnect, the deletion confirmation and the first password on a provider-only account stay unthrottled on purpose: each needs an already-authenticated session, and most undo nothing an attacker could not do once inside.

## Implementation Steps

These are ordered, reviewable stages. The tests are acceptance requirements, not evidence that a step is already implemented.

### Step 1: Auth foundation and protected routes

**What it delivers:** A learner can register, verify their email, sign in, sign out, recover a password and confirm their password. Every existing app screen requires authentication.

#### Tests

- A guest opening each app GET route is redirected to sign-in and returned to the intended internal address afterwards.
- Registration creates an account with a hashed password, sends a verification email, and refuses a weak password, a duplicate email and a missing Turnstile token with calm messages.
- An unverified learner is sent to the verification screen; the signed link unlocks the app; an invalid or expired link fails calmly.
- Sign-in works, rotates the session id, honours **Remember me**, and sign-out invalidates the session and clears the remember cookie.
- Forgot-password answers identically for known and unknown emails, sends only to a known account, and the token works once before expiry.
- Reset revokes other sessions and rotates the remember token.
- Auth forms are usable on phone, tablet and desktop, in dark mode, by keyboard, with labelled fields and announced errors.
- Auth submissions are throttled.

### Step 2: Ownership schema and scoping foundation

**What it delivers:** One ownership rule covers every model, route binding and write. The test suite has a signed-in learner by default.

#### Tests

- Two learners can use the same topic name, word, mistake, mark key and schedule identity without collision.
- A learner's guessed id for another learner's root row returns 404 on every binding.
- Creating a root row while signed in assigns that learner; creating one without a learner fails loudly in web code.
- Owner-aware factories and seeders create data for the test learner; the suite passes with authentication enabled.
- Registration never creates an admin; the admin role can only be set out of band.

### Step 3: Sessions, Library and topics isolation

**What it delivers:** Session editing, autosave, finishing, archiving, restoring, deleting, bulk actions, search, filters and the topic picker are private to the learner.

#### Tests

- Lists, recent sessions, search, filters, counts and topic options show only the signed-in learner's rows.
- Cross-learner show, edit, autosave, finish, archive, restore and delete return 404 or a validation failure and change nothing.
- Bulk actions refuse any id the learner does not own and change only owned rows.
- Two learners can have the same session text and topic name without interference.
- Deleting a topic checks only the learner's own references.

### Step 4: Collections, review state and progress isolation

**What it delivers:** Collections, marks, notes, review candidates, daily/Quick sittings, ratings, schedules, declines, Home and Progress are private to the learner.

#### Tests

- Same-spelling words and mistakes in two accounts produce separate collection items, marks, notes, schedules and ratings.
- A learner's search, star, status and note never read or write another learner's item.
- Daily/Quick review selects only the learner's due and new items; rating and undo change only their schedule.
- Home's recent sessions, streak, practice days and daily activity count only the learner's data.
- Progress totals and review activity count only the learner's data.
- Cross-learner review ids and rating requests return 404.

### Step 5: Notebooks and custom reviews isolation

**What it delivers:** Notebooks, their review candidates, custom reviews, membership, attempts and history are private to the learner.

#### Tests

- Notebook lists, searches, candidates and review creation see only owned notebooks and entries.
- Cross-learner notebook board, autosave, delete and review routes return 404.
- Custom reviews, allowed kinds, attempts, ratings and history are private.
- Adding an item or starting an attempt with another learner's identity or review fails without a write.
- Deleting a notebook or source item prunes only the owner's references and snapshots.

### Step 6: Account management

**What it delivers:** Account and Security screens with profile, email, password, sessions, connected accounts and deletion.

#### Tests

- Name changes save. Email changes require the password, stay unverified until the new address confirms, notify the old address, and reject an email used by another account.
- Password change requires the current password, enforces the policy and revokes other sessions.
- The session list shows this device and other sessions; revoking others signs them out; revoking this device signs out.
- Account deletion requires re-authentication and typed confirmation, locks the account at once, revokes sessions and emails the purge date. Signing in within 7 days restores the account and all data; the purge then removes every owned row and frees the email. The last admin cannot be deleted.
- Registering an address whose account awaits deletion creates no new account and discloses nothing.
- Security notices are sent for sensitive changes and for a sign-in from a new device; a known device sends none.

### Step 7: Google sign-in

**What it delivers:** Google redirect/callback, account creation, sign-in to a matching account, and explicit linking/unlinking.

#### Tests

- A new verified Google email creates an account without a password and signs in.
- An existing email through a guest Google callback does not auto-link; the learner signs in first, then links.
- A missing or unverified Google email creates an unverified account and requires email verification.
- Provider errors, denied consent and an invalid state fail calmly.
- Unlinking Google is refused when it is the last sign-in method; a social-only learner can set a password and then unlink.

### Step 8: Two-factor authentication

**What it delivers:** Optional TOTP with recovery codes, a challenge screen, and safe enable/disable/regeneration.

#### Tests

- Enabling 2FA requires the password and a valid code; the secret is stored encrypted and is not returned after setup.
- Recovery codes are shown once, stored hashed, accepted once each, and can be regenerated with the password. The fresh set opens in its own dialog with a working copy-all, never dismissed by the escape key or a click outside, and stays reachable on that page visit after it closes.
- With 2FA on, the password alone does not authenticate; a valid TOTP or recovery code does; wrong codes are throttled.
- **Remember me** applies only after the challenge.
- Disabling requires re-authentication and a valid current code; a lost device cannot bypass recovery codes.
- The challenge screen is accessible and never exposes the secret.

### Step 9: Admin backup and per-learner export

**What it delivers:** The whole-database backup is admin-only; every learner's export contains only their own data.

Admin account management is not part of this step. It follows as its own feature in [Admin account management](feature-Admin%20account%20management.md).

#### Tests

- A learner cannot see or reach backup routes or stored copies; an admin can.
- The backup lives on its own Settings screen, and the Export screen shares none of its props, stored list or schedule control.
- A learner's export records its own last-export date and never moves the system last-backup date; one learner's date never appears on another's screen.
- A learner's export contains only their data across every sheet and scope; another learner's identical text never appears.
- An empty account gets an honest empty export; a failed export reports failure.
- The admin backup is a genuine whole-database copy; schedule, retention and last date behave as F7 describes.
- No learner preference or normal request changes the system backup schedule.

### Step 10: Hardening, documentation and full verification

**What it delivers:** Turnstile, enumeration-safe responses, security headers and cookies, noindex, the validation tiers, and coherent design documents.

#### Tests

- Turnstile blocks a failed challenge when configured and fails closed in production; the local/test bypass is explicit.
- Sign-in and forgot-password responses are indistinguishable for known and unknown emails.
- In the production tier a password that is too short, unbounded in length, single-case, digit-free, symbol-free or known-breached is refused at registration, at a reset, at a change and at the first password on a social-only account; one that meets the policy is accepted.
- Outside the production tier the same four fields accept any password of 8 characters, and completing the suite makes no network call.
- In the production tier an address that breaks the RFC shape, is a homoglyph of another address, or belongs to a domain with no mail exchanger is refused at registration and at an email change, while an address with a plus tag is accepted.
- In the production tier sign-in, the password-reset request and password confirmation accept a valid address on a domain whose MX check would fail, because looking an account up performs no DNS query.
- A faked breach-list or DNS failure in production refuses with the calm retry message and writes nothing: no account, no pending email, no notice.
- Each limiter in the rate limit map refuses the next attempt past its budget, and one learner's traffic cannot spend another's: the second email on the same address keeps its own sign-in budget, and a shared address cannot exhaust the challenge attempts of the account behind one.
- Requesting an email change is limited as though it resent a verification message, and the password-change route is limited while it checks a current password.
- Every limiter answers past its budget with the calm retry message on the screen the learner was using, and no auth route renders the framework's default 429 page. The status stays 429, so the throttle assertions already in the suite keep holding.
- A limit message reads the same whether or not the account exists, quotes nothing the learner typed back at them, and is announced by assistive technology the way any other field error is.
- A throttled response names the seconds left from the window the limiter actually enforced, and a further attempt inside that window reports the time still remaining instead of a fresh or longer one.
- Nothing about a limit discloses attempts remaining, and the ticking countdown is not a live region; a re-render speaks only when the minute changes.
- A sign-in that succeeds after being throttled clears its own counter, so the next mistyped password is refused only past the budget rather than immediately.
- One shared rule builder is the only place a tier is decided; a test that changes it changes every email field at once.
- Cookies are httpOnly, sameSite and secure as configured; a missing CSRF token is rejected.
- An external return address is refused.
- Private pages send noindex; auth pages include no private props.
- Rector, Pint, PHPStan, the full Pest suite, `npm run check` and `npm run types:check` pass.

### Step 11: Polish, quality and security sign-off

**What it delivers:** Every feature re-walked on seeded data, a measured speed and accessibility pass, and a security sign-off that names its evidence. The deliverable is `design/quality-reports/quality-report-security-and-polish.md`.

This step runs after Steps 1–10 and after [Admin account management](feature-Admin%20account%20management.md) is built. It judges the finished app, so it is the last check before release.

The walk is manual in the literal sense: the built-in browser opens the running app, signs in as each account, fills the real forms and reads the screen. A check that was only read in code or inferred from a passing test is not counted as executed.

#### Checks

- Each feature is walked end to end in the built-in browser as a learner — Home, sessions, Library and its bulk actions, Collections, Notebooks, Review, custom reviews, Progress, export and Settings — and the admin screens as an admin, on seeded demo data. Anything that stops, confuses or contradicts itself is fixed here. Where a screenshot does not render the page, the check is read from the browser's snapshot and script evaluation instead of being skipped.
- A second session cannot read, change or be shown another learner's rows from any screen, and every owner-scoped address answers 404 when used directly.
- Each control is recorded pass or fail with its evidence: unauthenticated access refused, verification gated, session rotated on sign-in and revoked on sign-out, CSRF, cookie flags, security headers, noindex, Turnstile failing closed, enumeration-safe answers, every limiter answering in the learner's own screen without disclosing remaining attempts, counters cleared on success, the production password and email tiers including fail-closed remote checks, 2FA withholding access until the challenge passes, social linking rules, the deletion window and purge, admin/learner separation, and no secret in props, logs, exports or backups.
- Speed is measured on the seeded dataset against a stated budget: server time per page, payload size, and query counts that stay flat as a list grows. The numbers go in the report.
- Every new or changed screen is completed by keyboard alone in the built-in browser and has visible focus, meets AA contrast, reflows at 320 px and 200% zoom, labels its fields, announces its errors, and honours reduced motion — in light and dark mode.
- The same words and patterns are used for the same things across the app, and empty, refused, throttled, expired and error states read in the app's voice without exposing anything internal.
- `composer audit` and `npm audit` are clean or every advisory is recorded with a reason, and a scan of the repository, logs, exports, stored backups and shared props finds no secret or personal data.
- The report carries one row per security control with its evidence, the screens opened in the browser pass, the measurements, the fixes by area, what was reviewed rather than executed, and the evidence gaps. A control that failed and was not fixed is an accepted risk with a name against it, not an omission.
- Rector, Pint, PHPStan, the full Pest suite, `npm run check` and `npm run types:check` pass after the last fix.

## Closed questions

These were settled on 6 December 2026, with the last item on 7 December, and are reflected in the Decisions, Requirements and Implementation Steps above.

1. **Account deletion** uses a **7-day reversible window**: the account locks at once, signing in restores it, and a scheduled purge removes it permanently after the window.
2. **New-device sign-in notices are included** beside sensitive-change notices. A known device does not notify.
3. **Admins do not generate per-learner support exports.** The whole-database copy remains their only cross-account read; account status and sign-in help arrived as a separate feature on 7 December 2026, and study data stayed out of it.
4. **Only Google ships** in this iteration; GitHub and Microsoft remain configuration-ready, with no schema change needed to add them.
5. **Strict password and email validation runs in production only.** Production enforces the strong uncompromised policy, the spoofing check and the MX check; local and testing keep the simple rules so the suite runs offline. Sign-in never consults DNS.
