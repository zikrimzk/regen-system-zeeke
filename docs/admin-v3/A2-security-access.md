# Phase A2: admin security and access

Status: complete; signed-in QA done on the local development server with the owner's authenticator. Date: 2026-12-01.

## What changed

**Sign-in**
- Password, then a 6-digit authenticator code (RFC 6238, implemented in `php/src/Admin/Totp.php`, no new dependency). Codes from the previous or next 30-second step are accepted for clock drift; a used step is never accepted again.
- Two-factor sign-in is mandatory. An admin without it can only reach password change and the setup screen; every other admin API returns `428 ADMIN_TWO_FACTOR_SETUP_REQUIRED`.
- Setup shows a key to type into any authenticator app, with an `otpauth:` link on touch devices. Ten one-time recovery codes are shown once (copy, download, "I have saved these codes").
- Five wrong passwords or codes lock the account for 15 minutes. Unknown emails take the same hashing time as known ones.
- Optional per-admin network allowlist (IPv4/IPv6 addresses or ranges). An admin cannot save a list that excludes their own current network.
- Secrets are encrypted with AES-256-GCM using a key in the shared storage directory (`configuration/admin-secrets.key`), not in the database. Recovery codes are stored as hashes.

**Sessions**
- Admin sessions end after 30 minutes idle or 12 hours in total.
- Each sign-in is recorded in `admin_sessions`; the browser holds a random key whose hash must match an unrevoked row on every request. Sessions are also bound to the browser family and system ("Chrome on Windows"); version updates do not sign anyone out.
- Sessions end on sign-out, password change (other sessions), disable, access change and authenticator reset.

**Step-up**
- Consequential actions need an authenticator code from the last 10 minutes (`AdminRoutes::STEP_UP`): roles and administrator access, admin status, authenticator resets and session revocation, prices and packages, package grants, maintenance, system and email configuration, user export and deletion, global session revocation, recovery restore, broadcasts and data exports.
- The admin sees one compact "Confirm it is you" dialog; the original request then continues. Cancelling changes nothing.

**Roles and access**
- Roles are named capability sets in `admin_roles`. Built-in: Operations, Support agent, Finance, Content and marketing, Read-only auditor (editable, not deletable). Custom roles can be created, duplicated, edited and deleted when unused. Edits use version checks.
- Effective access = role + per-admin grants − per-admin removals, then any change/export without view is dropped. Existing admins' rows are treated as grants, so their access is unchanged.
- Super administrators keep full access and cannot be given a role.

**Screens** (YNEX cards, tables and side sheets; BM and EN)
- Access → Administrators: role, two-factor, status (active, locked, disabled), last sign-in. Manage: access (role, adjustments, responsibility, end date), network restriction, authenticator reset with reason, devices and "Sign out everywhere", disable/enable.
- Access → Roles: permission grid by module, sensitive permissions marked; ticking Change or Export also ticks View.
- My account: two-factor status, recovery codes left and replacement, signed-in devices with sign-out.
- Sign-in page: code step with "Use a different account".
- Side sheets protect unsaved edits ("You have unsaved changes" with Keep editing / Discard changes). Short prompts use a compact centred dialog.
- Below 992px, tables become labelled stacked rows.

**Emergency recovery**: `php _app/jobs/admin-reset-two-factor.php <email> "<reason>"` (or `scripts/` in the repository) asks for `RESET`, clears that admin's authenticator and sessions, and writes an audit entry. Server access is the trust boundary.

## Files

| Area | Files |
| --- | --- |
| Database | `database/migrations/032_admin_access_security.sql`, `database/schema.sql`, `php/src/SchemaReadiness.php` |
| Domain | `php/src/Admin/{Totp,SecretBox,TwoFactorService,AdminSessions,PermissionRegistry,RoleService}.php`, `php/src/AdminAccess.php`, `php/src/AdminRepository.php` |
| HTTP | `php/src/Actions/AdminSecurityActions.php` (new), `php/src/Actions/AdminActions.php`, `php/src/Actions/InsightActions.php`, `php/src/Application.php`, `php/src/AdminRoutes.php`, `php/src/Routes.php`, `php/src/Session.php`, `php/src/Navigation.php` |
| UI | `public/js/admin-access.js` (new), `public/js/admin.js`, `public/js/admin-login.js`, `php/views/admin.html`, `php/views/admin-login.html`, `public/admin-ui/kerjayaku-components.css` (new), `public/admin-ui/kerjayaku-admin.css`, `php/src/InterfaceText.php` (145 BM/EN strings) |
| Operations | `scripts/admin-reset-two-factor.php`, `scripts/build-release.php`, `scripts/check-admin-security.php`, `composer.json` |

## New routes

All under `/api/admin`. Self = signed-in admin, no module permission. Super = `admins.view`/`admins.manage` (super administrators only). ↑ = step-up.

| Route | Access |
| --- | --- |
| `POST /auth/two-factor` (public, pending sign-in only) | Sign-in code step |
| `POST /auth/step-up`, `POST /two-factor/setup`, `POST /two-factor/enable` | Self |
| `POST /two-factor/recovery-codes` | Self ↑ |
| `GET /account/sessions`, `POST /account/sessions/{id}/revoke`, `POST /account/sessions/revoke-others` | Self |
| `GET /roles`, `GET /permissions`, `GET /admins/{id}/sessions` | Super |
| `POST /roles`, `PUT /roles/{id}`, `DELETE /roles/{id}` | Super ↑ |
| `PUT /admins/{id}/access`, `PUT /admins/{id}/networks`, `POST /admins/{id}/two-factor/reset`, `POST /admins/{id}/sessions/revoke` | Super ↑ |

Pages: `/admin/access` (group), `/admin/admins`, `/admin/roles`.

## Migration

`032_admin_access_security.sql` is additive: new `admin_roles`, `admin_recovery_codes`, `admin_sessions`; new nullable/defaulted columns on `admins` and `admin_permissions`. Applied to the local database. **On deploy, every admin is signed out once and must set up an authenticator at next sign-in.** Make sure at least one super administrator can do this before deploying.

## Tests

- `composer check`: all suites pass (new `check-admin-security.php`: 70 unit assertions).
- `php scripts/check-admin-security.php --integration`: 104 assertions on a disposable database created from `schema.sql` and dropped afterwards. Covers RFC 6238 vectors, replay, drift, encryption at rest, recovery codes, lockout, reset, session keys, roles (seeding, grants, removals, version conflicts, built-in and in-use deletion), and audit events.
- Fresh `schema.sql` imports cleanly (68 tables, role foreign key present).
- Admin release builds and includes the new files and recovery script.

## UI QA

| Area | Result | Evidence |
| --- | --- | --- |
| Principles and layout | PASS | Administrators, Roles, My account, sheets and dialogs rendered signed in; duplicate card headings removed |
| Typography and copy | PASS | No wrapped buttons at 360/390/736/1440px; BM at 360px with nothing clipped |
| Responsiveness | PASS | 0px overflow on all three pages at 360 and 390px, light and dark (phone widths checked in an in-page frame so the session stays valid); tables stack below 992px |
| Navigation and input | PASS | Keyboard: Enter opens, Escape asks before discarding, focus returns to the opener; View auto-ticks with Change |
| States and feedback | PASS | Create and delete role end to end with toasts; wrong code shows an error with the code selected; cancel resolves without changes |
| Accessibility and privacy | PASS | Labelled fields, `role="alertdialog"` discard prompt, visible focus, no secrets in URLs or logs; secrets encrypted |
| Visual and functional | PASS with notes | Step-up dialog verified visually with a stubbed request (the real 10-minute window did not expire during QA); server-side step-up rules covered by tests |

Fixed during QA: cramped tables at tablet width; permission grid spacing; duplicate headings; Escape discarding edits; code prompt wrongly asking to discard; oversized code dialog; long sentence causing profile overflow; exact-version browser binding.

## Remaining issues

- No QR code on the setup screen yet; it needs a small QR library (download needs owner approval).
- Requests made outside the shared `api()` helper (file downloads/uploads in older screens) show the "Confirm it is you" message as an error instead of the prompt. Retrying after any step-up works.
- The older profile and notification forms are English-only.
- Realtime endpoints (`/api/realtime/*`) still accept an admin who has not finished two-factor setup; they expose change notifications only.

## Manual QA checklist

1. Sign in on another browser: password, then code. Wrong code five times locks for 15 minutes.
2. Use a recovery code once; it fails the second time; My account shows one fewer.
3. Wait 10+ minutes, then edit a role: the code dialog appears; cancel changes nothing; a correct code saves.
4. Create a delegated admin with the Support agent role; sign in as them; only Support, Feedback, Users (view) and Overview appear.
5. Add a network restriction that excludes you on another admin; their next request signs them out.
6. Reset another admin's authenticator; they must set it up again.

## Next phase

A3 (activity log): readable sentences, before/after diffs, filters and export for all admin events, including the new `admin.*` security events.
