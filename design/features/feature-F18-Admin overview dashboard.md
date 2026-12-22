# Admin overview dashboard

## Summary

The person running the app opens the admin area at `/admin` and lands on one **overview** instead of a table: how the installation is doing financially, what needs attention, what changed recently, and where to go next. It is an operator console — scannable on a phone, calm on a desktop, and honest when there is nothing to report.

The dashboard **only summarises and links**. Every figure comes from a query an existing admin screen already owns, and every number opens the screen that shows its rows, already narrowed to match. It adds no new admin capability: acting on an account, a plan, a credit balance or an export still happens on the screen built for it.

The line this feature never crosses is the same one [F16](feature-Admin%20account%20management.md) draws. The dashboard reads identity, status, billing, subscription and audit metadata only. It never reads, counts or renders another learner's sessions, notebooks, collections, reviews or progress, and it does not use the usage-spike list.

**Status:** shipped — implemented and verified by the backend and frontend test suites, static analysis and the production build. A live browser sign-off on phone and desktop remains a visual check; no behaviour described here is pending.

**Relationship to other features:** it builds on the admin gate and account list from [F16](feature-Admin%20account%20management.md) and the finance, subscribers and audit screens from [F17](feature-F17-Premium.md). It moves the account list from `/admin` to `/admin/accounts` without changing its route name or behaviour, and groups the admin links in navigation. It adds no tables, roles or packages.

### Decisions

- **The overview is the `/admin` landing page.** The account list moves to `/admin/accounts` and keeps its route name (`admin.accounts.index`), so existing links and actions are unaffected. There is no redirect alias for old `/admin?page=…` bookmarks: `/admin` still exists and now opens the overview, ignoring the old list query.
- **Admins land on `/admin`.** After any sign-in, an admin lands on the overview, and opening Home or a guest screen as an admin also sends them to `/admin`. A safe remembered address still wins, so a guest sent to sign in from a deeper screen returns there. Learners keep Home as their landing page.
- **One window everywhere: Last 30 days.** Finance pulse, subscriber counts and every attention link use the directory's own Last 30 days window (`SubscriberPeriod::Last30`), so the dashboard and the filtered screens it opens use the same dates. Finance totals use the shared Finance overview query, including today's recorded AI usage and nightly income and fees. The overview displays money in cents.
- **Gated and audited like the money screens.** Opening the overview asks the same finance-view policy as the other finance reports, not only the admin middleware, and writes one `finance.report.viewed` audit row with report `admin_dashboard` and window `last30`. No new audit action case is added. A refused request writes nothing, and nothing else on the read path writes.
- **Recent activity shows changes, not views.** The activity feed excludes read-only report-view events (`FinanceReportViewed`, `FinanceSubscribersViewed`), so the dashboard's own view rows — and those from opening Finance or Subscribers — cannot crowd out real changes. The full trail in the Audit log still contains every view.
- **Needs attention is a short, honest queue.** It covers past-due subscribers, canceled-in-grace subscribers, net-negative subscribers over the window, negative-margin accounts over the window, and the live outstanding credit balance. The first four are alerts and appear only when their count is above zero; when all four are zero the card shows a calm all-clear state. The outstanding balance is a neutral informational row and is always shown.
- **Links carry the matching filters.** Net-negative subscribers opens the directory with `status=all&period=last30&net_negative=1`; the directory's default `current` status would omit ended accounts and break the count. Each alert's count must equal what its linked screen lists.
- **Shortcuts are destinations, not actions.** Seven tiles — Finance, Subscribers, Accounts, Plan management, AI settings, Audit log and the existing Settings → Backup screen — each with a one-line description.
- **Admin links live in an Admin group.** The desktop sidebar and the mobile More sheet show an **Admin** heading with Overview first, then the six existing admin screens. Learner navigation, its order and the Settings backup entry are unchanged. Only the most specific matching link is highlighted, so Overview is not current while on `/admin/accounts` or a finance screen.
- **Metadata only.** No study-content counts or rows appear anywhere on the page, and no query joins a learning table.
- **No new packages and no schema changes.** The overview is composed from existing queries, views and components.

### Assumptions

- A small operator team runs one installation, as [F16](feature-Admin%20account%20management.md) assumes. Account, audit and transaction volumes are small enough that the fixed set of summary queries stays quick; the query count must not grow with rows.
- Today's income and fees may not yet appear in the nightly statement. Today's AI usage is included through the shared Finance query. The Finance screen can show fractional-cent costs from recorded usage.
- The existing subscriber, finance, risk and credit queries are the source of truth for their measures. The overview reuses them instead of defining parallel formulas.
- Report views are informational, not changes. Treating them as activity-feed noise is a presentation choice; the audit trail remains complete.

### Dependencies

- The `admin` middleware alias, account-list route, `AdminAccounts` query and `AdminAccountResource` from [F16](feature-Admin%20account%20management.md).
- Finance figures and subscription measures from `FinanceOverview`, and the negative-margin computation from `FinanceRisk`, as used by the finance screens in [F17](feature-F17-Premium.md).
- Subscriber headcounts and net-negative counting from the directory's own status predicates and filter query in `AdminSubscribers`.
- The live credit balance from `CreditHealth`, and the audit trail listing plus resource from the audit viewer.
- The `FinanceReportViewed` audit action and the transaction policy that guards finance reports.
- `SubscriberPeriod::Last30` for the shared window.
- The existing Inertia 3 + Vue 3 + shadcn-vue components, mobile-first, dark-mode, accessibility and Wayfinder conventions.

## Goals

- Answer "how is the installation doing, and what needs action?" in one glance when an admin opens `/admin`.
- Make every number on the page agree with the screen it opens, under the same window and filters.
- Keep the metadata-only boundary visible in the payload, not just in the copy.
- Stay quick and predictable: a fixed set of summary queries that does not grow with account or audit volume.
- Work comfortably on a phone, in light and dark mode, with keyboard and assistive technology.

## Requirements

### Landing and access

1. `/admin` renders the Overview dashboard for a verified admin. `/admin/accounts` renders the account list; its route name and every account write route stay unchanged.
2. Every access rule from [F16](feature-Admin%20account%20management.md) holds: a signed-in learner receives 403, a guest is sent to sign in and returned to `/admin`, an unverified admin is sent to verification, a suspended admin is refused, and admin pages carry `noindex`.
3. The overview is protected by the finance-view policy on the server, never only by hidden navigation.
4. Opening the overview appends exactly one `finance.report.viewed` audit row naming the acting admin, with properties `report` = `admin_dashboard` and `window` = `last30`. Refused requests append none.
5. The page performs no database writes other than that audit row.

### Finance pulse

6. Five stat tiles sit at the top: **MRR**, **Active subscribers**, **Trials running**, **Income · last 30 days** and **Net profit · last 30 days**.
7. The figures use the same Finance overview query for the same window. Income and fees come from nightly statements, while today's AI usage contributes to outcome and net. MRR, active subscribers and trials running come from the finance overview's subscription measure. MRR is computed once per request.
8. The window is named on the page with its dates, and the section links to Finance.
9. A negative net profit is shown as a negative value with destructive styling; no state relies on colour alone.

### Needs attention

10. The queue offers four alert rows and one informational row:
    - **Past-due subscribers** → Subscribers `?status=past_due`.
    - **Canceled with access (grace)** → Subscribers `?status=grace`.
    - **Net-negative subscribers · last 30 days** → Subscribers `?status=all&period=last30&net_negative=1`.
    - **Negative-margin accounts · last 30 days** → Finance risk `?days=30`.
    - **Outstanding credits** → Credit health `?days=30`.
11. An alert row appears only when its count is above zero and shows that count. When all four counts are zero the card shows an all-clear state instead of empty rows; the outstanding-credits row stays visible.
12. Each alert's count equals the number of matching rows on the screen its link opens, for the same window and filters.
13. The net-negative count covers every eligible account (active or ended) the directory's `status=all&period=last30&net_negative=1` filters list: a subscription or trial that started in the last 30 days whose linked income minus refunds and disputes is below zero in that window. The overview counts it through the same directory query so the alert and its rows cannot drift apart.
14. The negative-margin count matches the risk list for 30 days: accounts that paid something and whose attributed AI cost exceeds that revenue, excluding trial acquisition cost as [F17](feature-F17-Premium.md) defines.
15. The outstanding credit balance is the live sum of spendable, unexpired grants across all accounts, formatted in credits, and is presented as information rather than an alarm.

### Recent activity

16. The activity list shows up to eight recent audit change events, newest first, excluding read-only report-view events. Each row names what happened, who did it (or "System" when there is no account) and when, with a link to the Audit log.
17. The newest-accounts list shows up to five most recently created accounts with name, email, joined date and status when the account is not active, with a link to Accounts.
18. Both lists have a calm empty state.
19. The dashboard's own view audit row never appears in its activity feed, while remaining visible in the Audit log.
20. Neither list carries study content.

### Shortcuts

21. A shortcut grid offers seven destinations, each with a label and a one-line description: Finance, Subscribers, Accounts, Plan management, AI settings, Audit log and Database backup (the existing Settings screen).

### Navigation

22. For an admin, the sidebar and the mobile More sheet show an **Admin** group labelled "Admin" with Overview first, followed by Accounts, AI settings, Plan management, Finance, Subscribers and Audit log. The group appears only for an admin.
23. Learner destinations, their order, the Settings navigation and the admin-only Backup entry keep their present behaviour. Navigation is presentation only; every route still checks access on the server.
24. Only the most specific matching link is current: Overview on `/admin`, Accounts on `/admin/accounts`, Finance on `/admin/finance` and its sub-reports, and so on. The More sheet applies the same most-specific rule across its whole list rather than testing each link on its own.
25. In the collapsed desktop sidebar the group is separated visually and its links stay reachable as icon-only links with accessible names and titles; expanded, the group heading is visible.

### Experience and privacy

26. The layout is mobile-first: one column on a phone, the pulse two-up on small screens and five-up on wide ones, activity and newest accounts side by side on desktop, and no sideways scrolling at 320px.
27. Headings run h1 for the page and h2 for each section; icons are hidden from assistive technology; links have visible keyboard focus; counts and states are expressed in text, not colour alone; semantic theme tokens carry light and dark mode.
28. The payload and every query behind it are metadata only: no session, notebook, collection, review or progress rows or counts, and no usage-spike rows.
29. The number of queries the page runs stays constant as accounts, audit rows and transactions grow.

## Edge cases

- **A fresh installation.** With no statement days, subscribers, risk rows or audit changes, the pulse shows zero values, the card shows its all-clear state, and both activity lists show their empty states. Nothing is blank or broken.
- **Every alert is zero but credits are outstanding.** The all-clear state appears for the four alerts; the outstanding-credits row still reports the live balance.
- **Net profit is below zero.** The net tile reads as a negative amount and uses destructive styling; the value is still formatted in the installation's currency.
- **A subscriber is both past due and net-negative.** They appear in both rows; each row describes its own condition and makes no de-duplication promise across rows.
- **Outstanding credits are zero.** The balance row shows zero credits rather than disappearing.
- **An admin opens the dashboard repeatedly.** Each view adds its audit row, but view rows are excluded from the activity feed; the Audit log still shows them.
- **An old `/admin?page=2` bookmark.** It opens the overview; the stale query is ignored. No redirect is kept for the former account-list address.
- **A learner or guest opens `/admin`.** The learner receives 403; the guest signs in and lands on the overview.
- **Today's statement has not run yet.** Income and fees cover the days already aggregated. Today's AI usage contributes to outcome and net through the shared Finance query, with the overview displaying whole cents.
- **A count and its linked list look different.** They must not. A mismatch is a defect in the link filters or the shared computation, not an accepted rounding difference.
- **Data grows.** More accounts and audit rows change the values, never the number of queries.

## Technical

This is a high-level implementation sequence, not a final file or schema design.

1. **Compose the read, do not add formulas.** One composed read gathers the window, finance pulse, attention counts, recent change events and newest accounts from the existing query classes. Shared computations are extracted inside their owning queries — subscriber window counts, directory status counts, negative-margin count, outstanding balance, recent change events, recent accounts — so the overview and the detailed screens run the same code. Subscription measures are computed once.
2. **Make the landing page the overview.** The admin group registers `/admin` for a single-action dashboard controller and `/admin/accounts` for the existing account controller. The controller authorises the finance-view policy, builds the snapshot, records the dashboard-view audit row, and responds with a resource carrying the window, currency, finance, attention, activity and newest-accounts sections. Wayfinder helpers are regenerated after the route move.
3. **Keep labels and links in the presentation layer.** The server returns metrics and rows; the Vue page maps attention counts to labels, icons and filtered Wayfinder links, and owns the shortcut list. Presentation helpers hold the zero-drop and all-clear rules so they can be unit-tested without mounting the page.
4. **Group admin navigation.** The navigation model gains optional sections; existing flat helpers stay available for active-link matching and current callers. The sidebar and More sheet render section headings, the collapsed sidebar renders a separator, and the More sheet picks one most-specific current link across its whole list.
5. **Verify through the routes and the screen.** Feature tests cover access, the route move, figure agreement with the existing queries and linked screens, the healthy state, privacy, the audit row and a constant query budget. Frontend tests cover the attention mapping, active-link rules and page rendering. A browser pass covers phone and desktop, light and dark mode, keyboard focus and console errors. The feature's status flips to shipped only when that evidence exists.

### Data this feature adds

None. The overview reads existing accounts, subscriptions, plans, financial summaries, credit grants and audit rows; it adds no table, column or stored aggregate.

## Implementation Steps

These are ordered, reviewable stages. Tests are acceptance requirements and are not evidence that a stage is built.

### Step 1: Read model and query extensions

**What it delivers:** every number the overview shows can be read from one composed query without duplicating SQL or formulas.

- Subscriber window counts are shared between the directory summary and the overview; directory status counts, negative-margin count and outstanding balance are readable from their owning queries; recent change events exclude report views; newest accounts keep the last-sign-in aggregate its resource expects.
- Tests cover each extended read against the fixture it summarises and confirm the directory's existing figures are unchanged.

### Step 2: Routes, controller and payload

**What it delivers:** `/admin` serves the overview payload to an authorised admin, and `/admin/accounts` serves the account list as before.

- Access, route-move, audit-row, privacy and query-budget tests pass; the existing admin account tests still pass through their route names.
- The payload contains the window, currency, finance pulse, attention metrics, recent change events and newest accounts, and nothing from a learning table.

### Step 3: Overview screen

**What it delivers:** the ops-console page with the finance pulse, attention queue, activity lists and shortcut grid.

- Attention rows appear only when non-zero, the all-clear state shows when all four alerts are zero, and the outstanding-credits row stays visible.
- Every attention link opens the matching filtered screen, and its rows agree with the count shown.
- Unit and page tests cover formatting, links, healthy and empty states; the page passes the phone, desktop, light, dark, keyboard and noindex checks.

### Step 4: Admin navigation grouping and full verification

**What it delivers:** the Admin heading in the sidebar and More sheet, with the most-specific active link, and a verified build.

- Admin-only grouping, ordering, collapsed-sidebar behaviour and most-specific highlighting are covered by tests; learner navigation is unchanged.
- Rector, Pint, PHPStan, the full Pest suite, `npm run check`, `npm run types:check`, the frontend tests and `npm run build` pass.
- This document, [spec.md](../spec.md), [features.md](../features.md), [F16](feature-Admin%20account%20management.md) and [F17](feature-F17-Premium.md) describe the feature as built, and this document's status is updated.

## Out of scope

- Trend charts and period switching on the overview — the Finance screen owns income, outcome and net trends by day, week and month.
- Inline write actions (suspend, adjust credits, change plans, export). Each row links to the screen that owns the action.
- Customisable widgets, layouts or a user-chosen date range on the overview.
- Any study-content metric — sessions, notebooks, reviews, progress, streaks or activity — and the usage-spike list.
- New roles, new audit action cases, new tables, live Stripe calls, or moving the Backup screen out of Settings.

## Related document updates

| Document                                                            | Required coordination                                                                                                                           |
| ------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| [spec.md](../spec.md)                                               | Add **Admin · Overview** to Key Screens and record the overview, route move, navigation group and metadata boundary under Decisions Made.       |
| [features.md](../features.md)                                       | Add F18 to the summary and an F18 section; point F16's navigation wording at the Admin group.                                                   |
| [Admin account management](feature-Admin%20account%20management.md) | Note that `/admin` now lands on the overview and the account list lives at `/admin/accounts`; keep the gate, actions and audit rules unchanged. |
| [Premium mode](feature-F17-Premium.md)                              | Name the existing finance screen **Finance dashboard** so it is not confused with the overview, and cross-link this specification.              |

Existing quality reports remain historical evidence and are not rewritten.
