# Phase A4: users

Status: complete; QA done signed in on the local development server. Date: 2026-12-01.

## What changed

**User list** (`/admin/users`)
- Search by name, full name, email, phone or account number. Filters: status, active package (any, none or a specific package), last active (7 days, 30 days, inactive 30+ days, never signed in). "More filters": email verification, tag, joined from/to (Malaysia dates), Google-linked accounts. Sort beside the result count: newest, oldest, recently active, name.
- Each row shows name, email, status, unverified mark, active packages, tags, joined date and last activity ("Today", "3 days ago").
- All filters, the page and the sort live in the address bar.
- Export CSV of the current filters (up to 10,000 rows) with a fresh authenticator code; recorded in the activity log.
- **Segments**: "Save as segment" stores the current filters with a name. Segments appear in a picker with a live count, can be updated or deleted, and are kept for announcements and email (A6, A7).
- "Add user" creates an unverified account and sends the verification email, then opens the new profile.

**User profile** (`/admin/users/{id}`, own address; tabs kept as `?tab=`)
- Header: email, phone, status, verification, Google link, joined date, last activity, account number. Actions: edit details (name, phone, access with an explanation of each status), send password reset, resend verification, sign out everywhere, download data (with password), and delete account (set apart at the end of the row; typed phrase plus password).
- Tabs:
  - *Overview*: counts (resumes, cover letters, open tickets, paid orders, signed-in devices) that jump to their tab, active packages, tags editor, pinned notes.
  - *Packages and Coin*: the existing package grants panel, plus bonus Coin balance, history with paging and adjustment (with reason; needs AI management).
  - *AI and Mochi*: AI allowance used/remaining/limit/bonus, change the daily limit or reset usage; per-account Mochi access (global, play only, off) and daily limit.
  - *Documents*: resume and cover letter titles and dates (never contents), recovery point creation.
  - *Devices*: signed-in devices with paging and single sign-out.
  - *Support and payments*: five recent tickets and payments, with test payments marked.
  - *Activity*: what the user did and what was changed on the account, each linking to the filtered activity log.
  - *Notes*: internal notes for administrators only, pin/unpin, edit own notes, remove. Note text is never copied into the activity log.
- Keyboard: arrow keys, Home and End move between tabs; tab panels are focusable.

**Recorded changes**: tags (before and after), notes (added, pinned, edited, removed, without text), segments (filters before and after), user list export, and per-account Mochi changes now record before and after values.

**Removed**: the old user list and drawer in `admin.js`, the drawer add-ons in `admin-control-centre.js` and `admin-insights.js`, and the drawer element. The package panel is reused unchanged.

**Moved to A5**: switching an individual feature on or off for one person belongs with the pricing and entitlement engine, so enforcement is built once.

## Files

| Area | Files |
| --- | --- |
| Database | `database/migrations/034_user_management.sql`, `database/schema.sql`, `php/src/SchemaReadiness.php` |
| Domain | `php/src/Admin/{UserDirectory,UserProfile}.php` (new), `php/src/Admin/ActivityCatalogue.php`, `php/src/Admin/ActivityLog.php` |
| HTTP | `php/src/Actions/AdminUserActions.php` (new), `php/src/Actions/AdminActions.php`, `php/src/Application.php`, `php/src/AdminRoutes.php`, `php/src/Routes.php` |
| UI | `public/js/admin-users.js` (new), `public/js/admin.js`, `public/js/admin-control-centre.js`, `public/js/admin-insights.js`, `php/views/admin.html`, `public/admin-ui/kerjayaku-components.css`, `php/src/InterfaceText.php` (250 strings) |
| Checks | `scripts/check-user-management.php` (new), `scripts/check-phase01.php`, `composer.json`, `scripts/build-release.php` |

## Routes

All under `/api/admin`.

| Route | Access |
| --- | --- |
| `GET /users/directory`, `GET /users/directory/meta`, `GET /users/{id}/profile`, `GET /segments` | `users.view` |
| `GET /users/export` | `users.view` + `users.export`, fresh code |
| `PUT /users/{id}/tags`, `POST /users/{id}/notes`, `PUT`/`DELETE /users/{id}/notes/{noteId}` | `users.manage` |
| `POST /segments`, `PUT`/`DELETE /segments/{id}` | `users.manage` |

Page: `/admin/users/{id}` (signed out → sign-in; invalid ids 404).

## Migration

`034_user_management.sql` adds `user_notes`, `user_tags` and `user_segments`. Additive. Applied locally.

## Tests

- `composer check`: all suites pass; new `check-user-management.php` and four new route assertions.
- `php scripts/check-user-management.php --integration`: 29 assertions on a disposable database: every filter (search including wildcard escaping, status, verification, active versus expired packages, activity windows, Malaysia join dates, Google, sorting), tags (normalising, limits, no log when unchanged), notes (pinning, version conflicts, ownership by user, soft delete, text not logged), overview, segments (live counts, empty and duplicate rejected, version conflicts) and export.
- Activity log (493) and admin security (104) integration suites still pass.
- Admin release builds (17.47 MB).

## UI QA

| Area | Result | Evidence |
| --- | --- | --- |
| Principles and layout | PASS | List with primary filters and progressive "More filters"; profile with header, separated delete action and eight tabs |
| Typography and copy | PASS | No wrapped buttons or tabs; no dropdown option clipped in English or Malay at 360, 1024, 1300, 1399, 1440 and 1920px |
| Responsiveness | PASS | 0px overflow on the list and four profile tabs at 360, 390, 768, 1024, 1100 and 1440px, light and dark |
| Navigation and input | PASS | Profile URL; sidebar returns to the list; Back returns to the profile; tab state in the URL; keyboard tab switching |
| States and feedback | PASS | All tabs load real data; empty states for notes, payments and tickets; confirmations for removing notes and deleting segments |
| Accessibility and privacy | PASS | Labelled fields and tabs, live result count; note text and document contents stay out of the log |
| Visual and functional | PASS | Notes added, pinned and removed, tags set and cleared, segment saved, updated and deleted on a local test account; no server errors |

Fixed during QA: nine filters in three rows (now four plus "More filters"); a one-row layout that overflowed at 1024px and clipped Malay options at 1300px (now from 1400px); tag save failing silently because the form was read after an await; Notes tab count not updating; delete placed among everyday actions.

## Remaining issues

- Per-user feature on/off is planned for A5.
- The reused package grants panel still has the older visual style; A5 rebuilds it with the entitlement engine.
- Support and payment lists in the profile are summaries; the Support and Pricing modules get their own rebuilds in A9 and A5.
- Opening a private resume's content is not offered here; it stays behind the separate template permission.

## Manual QA checklist

1. Filter users by "Has an active package" and "Inactive for 30+ days", save as a segment, reload: the segment shows the same count.
2. Open a user, add a pinned note, confirm it shows on Overview; remove it.
3. Change a user to Suspended: they are signed out; the change appears in Activity with before and after.
4. Adjust bonus Coin by +5 with a reason: the history and balance update.
5. Export the user list: a code is requested if your last one is older than 10 minutes.

## Next phase

A5 (pricing engine): packages with per-feature usage limits, reset periods and validity days, template prices, price history and scheduling, per-user feature overrides and "check as user".
