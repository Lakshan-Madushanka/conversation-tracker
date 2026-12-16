# Admin account management

## Summary

The person who runs the app needs to help individual accounts without becoming a database console. This feature adds a small admin-only area where they can find an account, see its state, change its role, lock it and unlock it, and clear the things that stop a learner from signing in — a lost authenticator, stale sessions, an email that never confirmed.

The line this feature never crosses is study content. An admin sees identity and status: name, address, role, verified, last sign-in, whether a deletion is pending. No admin screen reads, renders, counts or exports another learner's sessions, notebooks, collections, reviews or progress. Those stay private by the same ownership rules that protect one learner from another, and an admin is a learner too when they open the app itself.

Every change an admin makes to someone else's account is emailed to that account at the time it happens. The learner always learns that the person running the service touched their sign-in.

**Status:** shipped. The admin account-management surface (Steps 1–4) is implemented, hardened, and verified by automated tests (gate, list, actions, throttle/CSRF/noindex/privacy guards, and isolation regressions).

**Relationship to [F15](feature-Multi-user%20authentication%20and%20accounts.md):** F15 recorded that an admin's only cross-account capability is the whole-database backup. That decision is narrowed here: an admin also gets account status and sign-in method management. The rest of F15's exclusions stand — no per-learner export on someone's behalf, no browsing another learner's data, no impersonation.

### Decisions

- **Metadata, never content.** The admin surface reads `users` and the per-account sign-in records only. No query in this feature joins from a learning table, and no requirement asks for one. Usage counts, study volume and "is this account active" questions stay out because they are answered by reading a learner's work.
- **One admin area at `/admin`, separate from Settings.** Settings belongs to every learner; putting a management table inside it blurs which screen is whose. The area has its own routes, navigation group and layout heading. Since [F18](feature-F18-Admin%20overview%20dashboard.md), `/admin` lands on the Admin overview dashboard and the account list lives at `/admin/accounts`; admin links are grouped under an **Admin** heading. The whole-database backup screen stays where F15 puts it (its own Settings page, hidden from learners) in this iteration.
- **Reversible lock, not a delete.** Suspension sets `users.suspended_at`. It revokes sign-in immediately and changes nothing else — no data is hidden, moved or marked for purge, and the 7-day deletion window is neither started nor extended by it.
- **A suspended account is refused after its credentials pass.** The refusal is reachable only by someone who already holds the correct password, so the sign-in screen still never reveals whether an address is registered. The message says the account is not active and names the deployment's configured contact address (`mail.from.address`); it never says why or by whom.
- **Every admin write notifies the account and records the act.** Each action sends one security notice and appends one row to an audit table. A learner can always answer "who changed this, and when?" from their inbox, and the operator can answer it from the database.
- **Admins cannot act on their own account, and the last active admin cannot be suspended or demoted.** Self-service already exists in Settings with the learner's own credentials; keeping admin actions aimed outward means every recorded cross-account change has an actor and a target who are different people.
- **An admin cannot purge an account early.** F15's rule that a deletion is never applied ahead of its window stays with the scheduled command. Inside the window an admin may reinstate the account; that is the only deletion-related action offered.
- **No new roles.** Learner and Admin remain the whole model. There is no moderator, support or billing role. Premium's finance and audit area ([Premium mode](feature-F17-Premium.md)) uses these same two roles; it adds no auditor or billing role and no access to study content.
- **No new packages.** The feature uses the auth primitives, notification and rate limiter that F15 already installed, plus the existing shadcn-vue and Wayfinder conventions.

### Assumptions

- One to three trusted people hold the admin role, on a deployment the owner runs. The admin account is bootstrapped out of band, as F15 assumes; this feature changes nothing about how the first admin arrives.
- The app is pre-launch, so the new columns and table land in a fresh schema. No backfill runs.
- Mail delivery works as it does for the rest of F15. An action commits and queues its notice; a mail outage does not leave a half-applied change or block an operator from undoing a problem.
- Account volumes are small enough that a `LIKE` search over name and email is instant. SQLite and MySQL both fold ASCII case in `LIKE`, which is what the local and target databases use.
- The app has one environment per deployment, so admin actions need no per-site scoping.
- A learner who is locked out contacts the operator by whatever channel the deployment publishes. This feature gives the operator the tools that request needs; it does not build a ticket system.

### Dependencies

- F15's `UserRole`, the role check on the account itself, and its rule that self-registration never creates an admin.
- F15's `SecurityEvent` enum and `SecurityNotice` notification, which gain new cases here without a schema change.
- `AttemptSignIn`, `SignInWithSocialAccount`, `CompleteSignIn`, the remember-cookie re-hash, and the `password-reset` broker path — every sign-in seam has to honour the suspension flag.
- `RestoreAccount` and the deletion window rules, which already know how to unlock and revive an account inside its window.
- `SessionToken` and `KnownDevice` records, so "revoke every device" is one operation on rows F15 already maintains.
- A new `admin` route middleware alias registered in `bootstrap/app.php`, plus the existing `auth` and `verified` middleware.
- `HandleInertiaRequests`, which already shares the signed-in user and therefore their role; the client uses it for navigation only.
- The existing Inertia 3 + Vue 3 + shadcn-vue component, mobile-first and accessibility rules, and Wayfinder for typed route helpers.
- The full Pest suite: the route-protection test walks every authenticated route, so it has to learn that admin routes answer 403 to a learner.

### Edge cases

- **A signed-in learner opens `/admin` directly.** The answer is 403, never a redirect into a half-rendered table. A guest is sent to sign in and returned afterwards.
- **An admin signs in and opens their own study screens.** They are an ordinary learner there. The admin role grants no read access to anyone else's rows, and no ownership scope is widened for it.
- **A suspended account tries the password form with the right password.** It is refused with the not-active message, its session is not authenticated, and no security notice is sent for the attempt.
- **A suspended account tries Google.** The provider callback completes, the account is still refused, and nothing is linked or created.
- **A suspended account returns with a valid remember cookie.** The cookie is refused; suspension is checked wherever the session is restored, not only on the sign-in form.
- **The last active admin tries to suspend or demote itself.** Refused, so the admin surface can never be locked from the inside.
- **Two admins exist and one suspends the other.** It is allowed. The surviving admin can reinstate them; that is why the rule protects only the last one.
- **An account is already awaiting deletion.** Suspension and role changes are refused — its fate belongs to the deletion window. Reinstatement is the one action offered, and it behaves exactly as the learner's own sign-in restore does.
- **An admin clears two-factor authentication on an account that has recovery codes.** Both the secret and every code are destroyed; nothing about them is read or shown. The learner signs in with their password or provider and re-enrols from Security.
- **An admin sends a reset link to a social-only account.** The link works and gives that account a password, which is the intended support path for a learner who cannot reach their Google account.
- **An admin marks an address verified that another account already holds.** Refused by the unique constraint with a calm message; no account loses its verification.
- **An admin acts on an account with a pending email change.** Allowed. The notice goes to the address currently able to receive it, and the pending change is untouched.
- **The target account's email is later purged.** The audit row keeps the address it acted on, so the record stays readable after the account is gone.
- **An admin repeats an action (suspend an already-suspended account).** The second attempt is refused calmly; the list never shows two states at once.
- **A demotion or suspension happens while the target is signed in.** Their sessions and remember token are revoked, so the change takes effect on their next request rather than at the next sign-in.
- **Rate limits.** Admin writes are throttled by admin and address; the limit is high enough not to interfere with real support work and low enough that a compromised admin session cannot sweep the table. A throttled action reports itself on the account panel as a calm message, never as the framework's default 429 page.

### Goals

- Make the four ordinary support jobs — find an account, change its role, lock it, fix its sign-in — possible inside the app.
- Keep F15's privacy promise intact while doing it: not one new read path reaches study content.
- Make every cross-account change loud to the account it touched.
- Leave one gate, one list, one action per write, and one audit table — a surface small enough to audit by reading it.

### Requirements

#### Reaching the admin area

1. Every `/admin` route requires a signed-in, email-verified account whose role is Admin. A learner receives 403; a guest is redirected to sign in and returned to the intended admin address afterwards.
2. The admin gate is one route middleware alias. No controller re-implements the role check, and no admin screen is reachable outside the group.
3. Navigation exposes the area only to an admin, grouped under an **Admin** heading ([F18](feature-F18-Admin%20overview%20dashboard.md)). The client reads the shared role for presentation; every route still checks the role on the server.
4. Admin screens are marked noindex and carry none of the learning props a learner's own screens use.
5. Admin write routes share one named limiter of ten attempts a minute, keyed by the acting admin and the request address. The budget is deliberately loose: it exists to slow a hijacked admin session, not to interrupt an operator working through real requests. Exceeding it keeps the admin on the screen they were using with a calm retry message that names the seconds left, never the framework's default 429 page, and the response keeps its 429 status — the same rule F15's rate limit map carries.

#### Finding accounts

6. The list shows 25 accounts per page with name, email, role, verified state, status (active, suspended, or pending deletion), created date and last sign-in.
7. Search matches a case-insensitive substring of the name or the email. Empty search returns every account.
8. Filters narrow by role and by status, and both filters and the search term survive pagination and a page reload.
9. Suspended and pending-deletion accounts appear in the list with their status, including while a learner believes the account is gone.
10. The list shows nothing about what an account contains: no session counts, notebook counts, streaks, activity summaries or study content.
11. Selecting an account opens its actions — suspend or reinstate, change role, send a reset link, mark the email verified, reset sign-in methods. The panel names the account and states what each action does.
12. The area is usable on a phone: the table becomes cards at narrow widths, dialogs are reachable by keyboard, focus is visible, and errors are announced.

#### Changing a role

13. An admin can promote a learner to Admin and demote an Admin to Learner. The change requires the admin's current password when the account has one, and a typed confirmation of the target's email for a demotion.
14. The action is refused when the target is the acting admin, when it is the last remaining active admin, or when it is pending deletion. Each refusal says why.
15. A role change revokes the target's sessions and remember token. A demoted account loses the admin area on its next request, not at its next sign-in.
16. Both directions send a security notice to the affected account.
17. Self-registration can never create an admin; the only routes to the role are this screen, the seeder, or the out-of-band command F15 defines.

#### Locking and unlocking an account

18. An admin can suspend an account with a typed confirmation. Suspension sets the timestamp, revokes every session, known device token and remember token for that account, and takes effect immediately.
19. A suspended account cannot authenticate by password, provider callback, or a previously valid remember cookie. Its unverified-email and password-reset screens stay reachable so the learner can still fix their own state.
20. The sign-in form refuses a suspended account only after the credentials are correct, with a message that the account is not active and names the deployment's configured contact address (`mail.from.address`). The same refusal appears for the same reason on every entry point.
21. Suspension and reinstatement each send a security notice. Suspension never sends a notice for a failed sign-in attempt.
22. Suspension changes no study data, starts no deletion, and does not alter an existing deletion request's purge date.
23. An admin can reinstate a suspended account, restoring sign-in exactly as it was: same password, same providers, same two-factor state.
24. An admin can reinstate an account inside its 7-day deletion window. This is the same restore the learner triggers by signing in, and it does not remove the 2FA gate that F15 places before the restore completes.
25. Suspension is refused for the acting admin's own account, for the last active admin, and for an account already pending deletion.

#### Helping a learner sign in again

26. An admin can send a password-reset link to any account that is not pending deletion. The link uses the existing broker with its single-use token, expiry and throttle; the admin never sees, chooses or sets a password.
27. An admin can mark an unverified address as verified. The action is offered only while the address is unverified, honours email uniqueness, and notifies the account.
28. An admin can reset an account's sign-in state in one action: end every session and known device, rotate the remember token, and remove two-factor authentication with its recovery codes. The action requires the admin's current password when they have one, and a typed confirmation.
29. Removing two-factor authentication destroys the secret and every stored code. Neither is read, rendered, logged or returned by any admin route, and the account is told its second factor was removed.
30. An admin cannot disconnect a learner's connected provider. F15's rule that a provider is disconnected by its owner — after the last-sign-in-method check — stays self-service.
31. No admin action can read a password hash, two-factor secret, recovery code or provider token, and none of them appear in a form, a page, a log line or a notification body.

#### Accountability

32. Every admin write against another account appends one row recording the acting admin, the target's id and email at the time, the action and the moment. The row stores no request body and no study data.
33. Audit rows survive the target's purge: the account references are nullable and the address is stored with the row, so history stays readable after an account is gone.
34. Each action sends exactly one security notice to the affected account, queued after the change commits so a notice never describes a change that failed.
35. The first version has no screen for browsing audit rows. The table exists so the operator and the notice agree when a dispute is raised.
36. Nothing in this feature signs an admin in as a learner, generates a login link for them, or opens their screens. There is no impersonation path.

#### Excluded from this feature

37. Reading, searching, exporting or editing another learner's sessions, notebooks, collections, reviews, progress or settings — including through the whole-database backup, which remains F15's point-in-time file and never a browsing tool.
38. An admin generating a per-learner F7 export for someone else.
39. Purging an account ahead of its deletion window, or deleting an account on its owner's behalf.
40. Additional roles, per-account quotas, and a support ticket queue. Billing and finance reporting belong to [Premium mode](feature-F17-Premium.md), the overview dashboard to [F18](feature-F18-Admin%20overview%20dashboard.md), not this feature.

## Technical

This is a high-level implementation sequence, not a final file or schema design.

1. **Add the gate.** An `EnsureUserIsAdmin` middleware, registered as the `admin` alias, wrapping an `/admin` route group behind `auth` and `verified`. Admin links grouped under an **Admin** heading, shown from the shared role.
2. **Add the schema.** `users.suspended_at`, and an append-only `admin_account_actions` table holding the actor, the target id and email, the action, and the timestamp. Additive migration; the local database is reset and reseeded as F15 assumes.
3. **Read accounts in one place.** A query class owns search, filtering and pagination over `users` with the last sign-in derived from the existing known-device row. A resource decides the row shape, which carries only the columns Requirement 6 lists. Nothing else in the app reads `users` across accounts.
4. **One action per write.** Suspend, reinstate, change role, send reset link, mark verified, reset sign-in methods — each an Action that authorises the actor, applies its change, revokes sessions and tokens where required, appends the audit row, and queues its notice after commit. Validation lives in a FormRequest per action: conditional current-password rule, typed confirmation, and the shared admin limiter, whose response callback returns the calm message to the panel instead of a bare 429 page.
5. **Make the refusal real at every seam.** `AttemptSignIn`, the social callback, `CompleteSignIn` and the remember-cookie re-hash all stop a suspended account after credentials verify, using one shared message. The locked-account restore path stays as F15 built it.
6. **Build the screens.** An accounts list page with search, filters and pagination; an actions dialog per account with its consequence copy and confirmations; types in `resources/js/types/admin.ts`; Wayfinder helpers for the routes.
7. **Extend the notices.** New `SecurityEvent` cases for suspension, reinstatement, role change, second-factor removal and manual verification, each with calm subject lines and body lines in `SecurityNotice`.
8. **Test and verify.** Feature tests through the routes a learner and an admin actually use, a unit test for the query's search and filter behaviour, then Rector, Pint, PHPStan, the full Pest suite, `npm run check` and `npm run types:check`, and an accessible browser pass on phone and desktop widths.

### Data this feature adds

| Data                    | Owner            | Rule                                                                                         |
| ----------------------- | ---------------- | -------------------------------------------------------------------------------------------- |
| `users.suspended_at`    | the account      | reversible lock; never a delete; never a purge trigger                                       |
| `admin_account_actions` | the acting admin | nullable actor/target references plus the address snapshot; no study data, no request bodies |

## Implementation Steps

These are ordered, reviewable stages. The tests are acceptance requirements, not evidence that a step is already implemented.

### Step 1: Admin gate and account list

**What it delivers:** An admin can find accounts and see their state. No admin route is reachable by a learner, and no study content appears anywhere in the area.

#### Tests

- A guest is sent to sign in and returned to the admin list; a verified learner receives 403 on every admin route, GET and write.
- An unverified admin is sent to verification; a suspended admin cannot reach the area.
- The navigation entry appears only for an admin, and removing the role server-side hides it without any client state.
- The list paginates 25 per page and shows name, email, role, verified state, status, created date and last sign-in — including suspended and pending-deletion accounts.
- Search by a partial name or email matches case-insensitively; role and status filters combine with search and persist across pages.
- No admin response contains session, notebook, review or progress rows, counts or identifiers.
- The list page is usable at phone width, by keyboard, in dark mode, with announced empty and error states.

### Step 2: Suspension and reinstatement

**What it delivers:** An admin can lock an account out of sign-in and undo it, with the learner told in both directions.

#### Tests

- Suspension requires a typed confirmation, sets the timestamp, revokes every session, known device and remember token, and signs the target out mid-session.
- A suspended account is refused with the password, with a Google callback, and with a valid remember cookie; each refusal appears only after the credentials or token verify and never distinguishes a wrong password from a suspended account for someone who has neither.
- Suspension and reinstatement each send one notice; a failed sign-in attempt sends none.
- Reinstate restores sign-in exactly: same password, same providers, same two-factor state and codes.
- Refused: suspending the acting admin, suspending the last active admin, suspending an account pending deletion, and suspending an already-suspended account.
- Suspending an account with a pending deletion request does not change its purge date; a suspended account still completes the F15 window unchanged.
- An admin can reinstate an account inside its deletion window, and the two-factor gate that F15 requires before a restore still applies.

### Step 3: Roles, credential help, notices and audit

**What it delivers:** The remaining admin actions, each notified and recorded.

#### Tests

- Promote and demote work with the password and typed confirmation, revoke the target's sessions, and notify them. A demoted admin is refused an admin route on the next request.
- Refused: changing the acting admin's own role, demoting the last active admin, and any role change on an account pending deletion.
- A reset link goes through the existing broker — single use, expiring, throttled — and the response is the same whether or not the address exists in the self-service path. A social-only account can set a password from it.
- Mark-verified is offered only for an unverified address, refuses an address held by another account, and notifies the learner.
- Reset sign-in methods ends all sessions and known devices, rotates the remember token, and removes the two-factor secret and every recovery code; no route, page, log or notice body carries a secret, code or hash.
- Each admin write appends exactly one audit row with actor, target id, target email, action and moment, and no request payload. The row survives the target's purge.
- Each write sends exactly one notice, and the notice is queued after the change commits.

### Step 4: Hardening and full verification

**What it delivers:** The area is as guarded as the rest of authentication, and the documents agree with what was built.

#### Tests

- Admin writes are throttled at ten a minute for the acting admin and address; exceeding the limit returns a calm message that names the seconds left and changes nothing, and the message renders on the account panel rather than as the framework's error page.
- Every admin write is CSRF-protected, and a forged or unverified session id cannot trigger one.
- Admin pages send noindex and expose no private learning props; audit rows and suspended accounts never appear in a learner's own Settings.
- Admin status still cannot be obtained through registration, a provider callback or any request body — the role is changed only by this screen, the seeder or the out-of-band command.
- F15's isolation suite still passes with an admin signed in: an admin cannot read another learner's row through any learner route.
- Rector, Pint, PHPStan, the full Pest suite, `npm run check` and `npm run types:check` pass, and [F15](feature-Multi-user%20authentication%20and%20accounts.md), [spec.md](../spec.md) and [features.md](../features.md) describe this feature as built.

## Resolved questions

1. **Where does "contact support" point?** The suspension refusal names the deployment's configured contact address (`config('mail.from.address')`). This is a real destination the operator already controls, and it keeps the message concrete without adding a support system.
2. **Should an admin-initiated reset link count against the learner's own `password-reset` throttle?** Yes. The admin action uses the existing password broker, so it shares the same token, expiry and throttle. The throttle is short (60 seconds) and the admin area is already gated and rate-limited, so sharing it prevents abuse without blocking real support work. The admin action surfaces a throttled response as a calm error instead of pretending the link was sent.
3. **Does the audit table earn a viewer screen later?** Not in this version. The table is the source of record and the email notice is the learner-facing record; add a viewer only if real disputes need an in-app answer rather than a database read.
4. **Should the whole-database backup move into `/admin`?** Not now. The backup is already built and admin-gated in Settings (`/settings/backup`), so moving it would churn routes and links without changing access. Consolidate it under `/admin` only if the admin area becomes the single operator surface in a later iteration.
