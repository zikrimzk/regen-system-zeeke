# Admin v3 rebuild plan

Status: complete. Phases A1–A11 are done; each has a report in this folder. Date: 2026-12-01.

Decisions (2026-12-01): pending candidate work committed first (`c906595`); two-factor sign-in is mandatory for every admin; rollout is phase by phase with a review pause after each; YNEX is held under an Extended licence. The purchased template source in `assets/admin-template/` is git-ignored; only files admin uses are copied into `public/admin-ui/`.

## 1. What exists today

The admin is not empty. It has a working backend, but the interface and several domain models stopped growing while the candidate side moved on.

| Area | Current state | Gap |
| --- | --- | --- |
| Shell | One page `php/views/admin.html` (114 lines) driven by `public/js/admin.js` (1,091 lines) and seven helper scripts. Views switch by `?view=` | No real per-module URLs, hard to extend, own CSS, not the purchased YNEX design |
| Access | `AdminAccess` + `AdminRoutes`: `super_admin` or `admin` with `<module>.view/manage/export` capabilities, purpose and expiry | No named roles, no action-level permissions (for example "refund" vs "edit price"), no 2FA, no IP allowlist, no approval for dangerous actions |
| Users | Search, detail, sessions, export, quota reset, package grant, bonus coins | No full account timeline, notes, tags, segments, per-user feature/AI overrides in one place |
| Pricing | `token_packages`, `feature_prices` (mode + token cost), `package_grants`, `package_entitlements` (`included_uses`, grant `expires_at`) | No per-feature validity days, no usage reset period (daily/monthly), no per-template price, no coupons/promo codes, no scheduled price changes, no price history |
| Campaigns | Fixed announcement card with schedule, audience, optional coin reward | No real offers (discounts, bundles, first-purchase), no segments, no performance numbers |
| Email | SMTP config, test send, delivery log, outbox | No editable templates, no preview, no BM/EN versions, no broadcast with segments, no bounce/open view |
| AI and Mochi | Global AI settings, per-user Mochi override, quota windows | No per-account AI limits/model/kill switch screen, no prompt version control, no cost view |
| Features and maintenance | `feature_controls` (enabled, visible, message, downtime window), global `maintenance_controls` | Downtime is one window per feature, no schedule history, no preview of what the user sees, no dependency warnings in the UI |
| Support, feedback | Tickets with attachments and reopen; feedback with review and reward | No SLA, assignment, canned replies, internal notes, priority, tags; feedback has no triage board |
| Reports, analytics | Dashboard, reports export, landing analytics | Numbers are thin, no revenue, funnel, cohort, AI cost or template sales reports |
| Logs | `audit_logs` with actor, event, target, metadata, IP hash | Hard to read: no human sentence, no before/after diff view, no filters by module/actor/target, no request ID link to error logs |

Uncommitted work: about 146 changed files on `main` (candidate side and template images). Commit these before the rebuild starts so admin changes have a clean base.

## 2. Target architecture

Same stack: PHP 8.3, MySQL/MariaDB, server-rendered HTML, browser JavaScript. No framework change.

- **Design.** YNEX (Spruko, Bootstrap 5) becomes the admin design system. Copy only what admin uses into `public/admin-ui/` (Bootstrap CSS/JS, YNEX `styles.min.css`, ApexCharts, Choices, Flatpickr, Quill for email templates). Re-theme YNEX variables to Kerjayaku brand tokens (crimson action colour, neutral surfaces, dark wine sidebar, Kerjayaku wordmark). Remove demo content, switcher panel, flags, fake avatars. Candidate pages stay untouched.
- **Routing.** Real pages at `/admin/{module}/{section}` rendered by PHP. Each module has one page controller, one view folder `php/views/admin/{module}/` and one small script `public/js/admin/{module}.js`. Existing `/api/admin/*` endpoints stay and are reused. Old `/admin?view=x` links redirect to the new URL.
- **Code layout.** `php/src/Admin/` namespace: `AdminRouter`, `AdminLayout`, `Permissions`, and one folder per domain (`Users`, `Billing`, `Promotions`, `Email`, `Ai`, `Mochi`, `Features`, `Support`, `Feedback`, `Reports`, `Logs`, `Security`). Controllers stay thin; services own the rules.
- **Shared admin components.** Data table (server pagination, search, filters, column chooser, CSV export), detail drawer, confirm dialog with typed confirmation, form field partials, status badges, empty/loading/error states, toast, change-diff viewer.

## 3. Security model

1. **Separate surface.** Admin stays on `portal.kerjayaku.my`; candidate deployment keeps rejecting admin routes.
2. **Sign-in.** Password + mandatory TOTP two-factor for every admin (recovery codes, shown once). Rate limit and lockout per account and per IP. Optional IP allowlist per admin or global.
3. **Sessions.** Short idle timeout (30 min) and absolute limit (12 h), bound to user agent, rotate on sign-in and privilege change, list and revoke own sessions. All admin pages and APIs require the session server-side; the HTML shell is never served to unauthenticated requests.
4. **Step-up.** Re-enter password or TOTP within the last 10 minutes for: role changes, refunds, price changes, maintenance on, data export, deletion, email broadcast, API key changes.
5. **Two-person rule (optional per action).** Super admin can require a second admin to approve broadcasts, bulk grants and price drops above a threshold.
6. **Headers.** Strict CSP with nonces, `frame-ancestors 'none'`, `noindex`, same-site strict cookies, CSRF token on every write.
7. **Every action logged** (see section 6). Failed and denied attempts are logged too.

## 4. Roles and permissions

- **Permission = module + action.** Example: `billing.prices.edit`, `billing.refunds.issue`, `users.ai.override`, `email.broadcast.send`. One registry file lists every permission with a label and risk level.
- **Roles are editable records.** Built-in roles (cannot be deleted): Super admin, Operations, Support agent, Finance, Content and marketing, Read-only auditor. Super admin can clone and create custom roles.
- **Per-admin adjustments.** Extra grants or removals on top of the role, with reason and optional expiry (keeps today's `purpose` and `expires_at`).
- **Scope limits.** Support agents see only the user fields they need; private resume content needs an explicit permission and every view of it is logged.
- **Migration.** Today's capabilities map one-to-one into the new registry, so current admins keep exactly their current access.

## 5. Modules and navigation

| Group | Pages |
| --- | --- |
| Overview | Today (pending work, live users, revenue today, incidents, failed jobs) |
| People | Users (list, profile with tabs: summary, packages and usage, AI and Mochi, documents, payments, support, activity, notes), Segments |
| Revenue | Plans and packages, Feature pricing, Template pricing, Promotions and coupons, Offers, Orders and refunds, Coins and bonus ledger |
| Engagement | Campaigns and announcements, Email broadcasts, Email templates, Notifications |
| Product | Feature controls and downtime, Maintenance, Templates (resume, cover letter), AI settings, Mochi settings |
| Care | Support tickets, Feedback |
| Insights | Reports, Analytics (funnel, cohorts, revenue, AI cost, template usage) |
| System | Activity log, Security (blocks, incidents, sessions), Monitoring (health, queues, cron, email, payment, realtime), Recovery, Settings (brand, locale, mail, payment, integrations) |
| Access | Administrators, Roles and permissions, My account (profile, 2FA, sessions) |

## 6. Pricing and entitlement engine (the biggest new domain)

Goal: control every paid thing without code.

- **Plan / package.** Name (BM/EN), description, price, currency RM, compare-at price, status (draft, active, hidden, archived), visibility (store, landing, invite-only), sort order, badge, purchase limit per user, sale window.
- **Entitlement rules per package, per feature.** For each feature: allowed (yes/no), usage limit (number or unlimited), reset period (never, daily, weekly, monthly), validity in days from activation (or until package expiry), template tiers or specific templates unlocked.
- **Feature pricing.** Per feature: package only, coin cost, free with daily limit, or disabled.
- **Template pricing.** Each resume and cover letter template: free, included in tiers, or single price in RM or coins; optional sale price and window.
- **Promotions.** Coupon codes and automatic offers: percent or fixed RM off, free bonus coins, extra uses, extended validity; applies to packages, templates or all; date window; total and per-user redemption caps; first purchase only; segment targeting; stackable or not.
- **Price history and scheduling.** Every change is versioned with who, when and why; prices can be scheduled to start later. Existing purchases keep the terms they were bought with.
- **Enforcement stays server-side** through `PackageAccess` / `FeaturePricing`, extended rather than replaced. The candidate store and studios read the same rules, so admin and user side always agree.
- **Preview.** "Check as user" shows what a chosen user can use right now and why (which package, uses left, expiry).

## 7. Activity log redesign

- Each entry stores: time (UTC, shown in Malaysia time), actor (admin, user, system, webhook), action key, a readable sentence ("Aina changed Pro package price from RM 29 to RM 25"), module, target with link, before/after values, reason, request ID, IP hash, device, result (success, denied, failed).
- Filters: date range, actor, module, action, target, result. Saved filters. CSV export with step-up.
- Diff viewer for before/after. Error log linked by request ID.
- Retention setting and tamper evidence (hash chain per entry).
- Existing `audit_logs` rows remain and display with a fallback sentence.

## 8. Phases

Each phase ships end to end (DB, API, UI, permissions, logs, tests, UI QA) and keeps the old admin working until its replacement is live.

| Phase | Scope |
| --- | --- |
| A1 Foundation | YNEX assets imported and re-themed; new admin layout, sidebar, top bar, page router `/admin/*`; shared components; redirects from old views |
| A2 Security and access | TOTP 2FA, session limits, step-up, IP allowlist, roles and permission registry, administrators and roles pages, My account |
| A3 Activity log | New log writer, readable sentences, diffs, filters, export; all new actions use it |
| A4 Users | User list and full profile with tabs, notes, tags, segments, per-user overrides (AI, Mochi, features, packages) |
| A5 Pricing engine | Packages, entitlement rules, feature and template pricing, history, scheduling, "check as user"; candidate store reads new rules |
| A6 Promotions and campaigns | Coupons, offers, campaigns with segments and results |
| A7 Email | Template editor (BM/EN, preview, variables, test send), broadcasts with segments and step-up, delivery log |
| A8 Product controls | Features and per-feature downtime schedules, maintenance with preview, AI settings and per-account limits, Mochi settings, templates |
| A9 Care | Tickets (assignment, priority, SLA, canned replies, internal notes), feedback triage |
| A10 Insights and monitoring | Overview, reports, analytics, monitoring and health pages |
| A11 Cutover | Remove old admin shell and scripts after sign-off, update release builder and docs |

## 9. Risks

- **Template licence.** Extended licence confirmed by the owner.
- **Template size.** The full template is 130 MB; only the needed files are copied, and the demo HTML stays out of `public/`.
- **Two admins during transition.** Old and new pages share APIs; both must check the same permissions.
- **Pricing migration.** New entitlement fields are additive; current grants keep their behavior.
- **Scale.** This is roughly 11 phases of work. Each phase ends with a report and a pause for review.
