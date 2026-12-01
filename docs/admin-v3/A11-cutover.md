# Phase A11: cutover

Status: complete. QA was done signed in on the local development server. Date: 2026-12-01.

The old admin shell is gone. Every admin page now uses the shared Kerjayaku kit (`k-*` components on YNEX), in English and Malay.

## What changed

**Rebuilt pages**

These nine pages and one panel still ran on the old scripts and styles. Each was rebuilt on the kit, with the same API and the same permissions.

| Page | Module | Notes |
| --- | --- | --- |
| System settings → Access & sessions | `admin-settings.js` | App name, sign-up switches, device and record limits, and the shared starter account (with a confirmation) |
| System settings → Attachments | `admin-settings.js` | Upload limits; the effective limit is shown |
| Email → Mail settings | `admin-settings.js` | Server status, the mail-server sheet, a test send, and the last 8 deliveries labelled by purpose, with a link to the delivery log |
| User accounts → Session controls | `admin-settings.js` | Sign out every user, behind a typed phrase and step-up |
| Security monitor | `admin-settings.js` | Issues to follow up (sheet), restricted networks, and events. Events now carry a readable sentence from the activity catalogue |
| Data recovery | `admin-settings.js` | Recovery points, a review-and-restore sheet (typed phrase and password), making a point, and history settings |
| Pricing → Sales and store | `admin-sales.js` | Overview, payment history (filters and pager) and store presentation, as tabs kept in the URL |
| Notifications inbox | `admin-account.js` | Mark read, remove, clear all (with a confirmation) and a pager |
| My profile | `admin-account.js` | Your details and notification settings. The shell still adds the password form and A2's sign-in security |
| User profile → Packages panel | `admin-sales.js` | Grants list, plus Add, Change, Adjust and Revoke sheets |

**Shell (`admin.js`, `admin.html`)**
- The toast, confirmation dialog, loading state, error state, pending-access state, password form, banners and the live-update notice now use the kit.
- Removed:
  - the built-in System, Mail and Sessions pages
  - the old table reflow
  - per-page read-only selectors (each module handles its own permissions)
  - the `admin-charts` pagination
  - the dead `pricing → sales` alias
- Updated headings for the rebuilt pages.
- `admin-kit.js` holds small helpers shared by the three new modules: text, numbers, money, badges, tables, pager, fields, switches, busy state.

**Sign-in page:** a new `admin-ui/kerjayaku-login.css` replaces the sign-in rules from the old `admin.css`. The markup is unchanged.

**Styles**
- The admin page no longer loads `admin.css`, `admin-control-centre.css`, `admin-commerce.css`, `product.css`, `appearance.css`, `payments.css` or `token-store.css`.
- `main.css`, `privacy.css`, `campaigns.css` and `support-attachments.css` stay. They provide fonts and tokens, and the campaign and attachment previews.
- Primary and danger buttons are pinned to the brand colours, because `main.css` gives candidate pages a gradient.
- Dark-mode danger badges use a lighter red, because `main.css`'s `#d93848` reaches only 3.7:1 on its tint.

## Removed
- **Files:**
  - `public/js/admin-charts.js`
  - `admin-insights.js`
  - `admin-maintenance.js`
  - `admin-store.js`
  - `admin-control-centre.js`
  - `admin-user-packages.js`
  - `public/css/admin.css`
  - `admin-control-centre.css`
  - `admin-commerce.css`
- **API routes nothing calls any more**, with their permission rules:

  | Route | Replaced by |
  | --- | --- |
  | `GET /api/admin/dashboard` | Overview |
  | `GET /api/admin/analytics` | `insights/traffic` |
  | `GET /api/admin/operations/health` | `monitoring` |
  | `GET /api/admin/reports` and `/reports/export` | `insights/*` |
  | `GET /api/admin/notifications` | the A7 pages |
  | `POST /api/admin/notifications/campaigns` | broadcasts |

- **Code:** `AdminRepository::metrics()`, `OperationsMonitor::health()` and `analytics()`.
- **Kept:** candidate files the admin no longer loads, such as `commerce-ui.js`, `pdf-pages.js` and `payments.css`. Candidate pages use them.

## Route map (admin pages)

| Group | Pages (`/admin/…`) | Module |
| --- | --- | --- |
| Analytics | overview, reports, analytics | `admin-reports.js` |
| People and support | users (+ `/users/{id}`), operations, support, feedback | `admin-users.js`, `admin-settings.js`, `admin-care.js` |
| Product | campaigns, templates, ai, mochi | `admin-promotions.js`, `admin-product.js` |
| Pricing | sales, packages, featureprices, templateprices, promotions, schedules, accesscheck | `admin-sales.js`, `admin-pricing.js`, `admin-promotions.js` |
| System | features, system, maintenance, uploads | `admin-product.js`, `admin-settings.js` |
| Email | broadcasts, emailtemplates, deliverylog, email | `admin-email.js`, `admin-settings.js` |
| Security and records | security, health, recovery, audit | `admin-settings.js`, `admin-reports.js`, `admin-activity.js` |
| Access | admins, roles | `admin-access.js` |
| Own account | profile, alerts | `admin-account.js` (and `admin-access.js` for sign-in security) |

Old `?view=x` links still redirect, and `/admin/notifications` still opens Broadcasts.

## Tests

- **New:** `scripts/check-cutover.php` (135 assertions) is part of `composer check`. It confirms that:
  - the removed files are gone
  - both admin pages load only files that exist
  - the removed routes have no rule
  - the rebuilt pages keep their rules
  - every navigation page has a renderer
- **Updated:**
  - `check-admin-control-centre.php` reads landing counts and health from the replacements.
  - `check-phase01-http.php` reads payment readiness from `/api/admin/monitoring`.
  - `check-admin-security.php` uses the Overview route.
  - The release builder, `check-release-templates.php` and `check-page-assets.php` list the new files.
- **Passing:** `composer check`, plus the integration suites for admin security (104), insights (63), care (37), product controls (42), email (64), promotions (61) and the control centre (57). `php scripts/build-release.php` builds, for the combined, admin and candidate packages.
- **Two older scripts brought up to date after A11:**
  - `check-phase01-http.php` (95 assertions) now enrols its synthetic admins in two-factor sign-in and signs in with generated codes, as every admin must since A2. Its payment checks match the fixture, which runs with HitPay switched off.
  - `check-release-templates.php` takes the expected sample and preview counts from the template catalogue (now 20 templates: 20 PDFs and 60 previews) instead of a fixed 16 and 48. It also names any missing file.

## Limits to know
- Landing traffic is stored per UTC day, so the Traffic page's Malaysia days can be off by up to 8 hours at each end.
- Session controls still uses the English phrase `SIGN OUT ALL USERS` in Malay, because the server checks that exact text.
- The audit page can show a raw target such as `resume_rename` where an event has no catalogue sentence (from A3).

## UI QA
| Area | Result |
| --- | --- |
| Principles and layout | PASS: every rebuilt page rendered and inspected. One dominant action per group; cards only where they group content |
| Typography and copy | PASS after fixes: the shared-account banner restyled, email purposes and security events labelled, the `warning` and `info` severity labels added, and "General rule for each feature" renamed (it was "What this person can use now") |
| Responsiveness | PASS: all 30 admin pages at 360px; the 12 rebuilt views at 390, 768, 1024 and 1440px. No overflow, old classes, wrapped buttons or stuck loading. Sign-in page at 360 and 1024px |
| Navigation and input | PASS: sales tabs in the URL, pagers, and the confirmation dialog (focus on the phrase field, Escape cancels, focus returns). The package Adjust sheet hides limits for unticked features |
| States and feedback | PASS: the toast after a save (attachment limits saved unchanged), empty states, the read-only state on System, and the error and pending shell states |
| Accessibility and privacy | PASS: light and dark contrast on 8 rebuilt views with no failures, after raising the dark danger badge to 7.41:1 and keeping primary buttons at 4.56:1 or above. Network IDs are shortened; recovery and restore keep a typed phrase and password |
| Malay | PASS: all 12 rebuilt views at 360px with no raw keys, plus the sign-in page in Malay |

**Not done in the browser,** to avoid real side effects:
- signing out all users
- restoring a recovery point
- restricting a network
- saving the mail server
- adding or revoking a package

Their forms and validation were checked; the APIs are unchanged and covered by the integration suites.
