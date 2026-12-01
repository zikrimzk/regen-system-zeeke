# Admin redesign R1: design system, shell, sign-in, Overview and task surfaces

Status: in progress. Date: 2026-12-01. Follows phase A11 (cutover).

The admin's functions, APIs and permissions are unchanged. This phase replaces how the admin looks and behaves:
one Kerjayaku Admin design system, a new shell, a new sign-in, a new Overview, and no side drawers.

## What changed

**Design system (`public/admin-ui/`)**
- `kerjayaku-tokens.css` (new): every colour, type size, space, radius, shadow, motion and layer as a `--k-*` token,
  designed twice: a light theme and a "wine noir" dark theme built from the brand (crimson action, gold highlight,
  wine stage). Legacy `--kerjayaku-*`, `--color-*` and Bootstrap variables are mapped onto the tokens, so module markup
  inherits the system without per-page styles.
- Typeface: Inter (already shipped in `public/fonts`), tabular numerals for figures and tables.
- `kerjayaku-admin.css` (rewritten): frame, navigation rail, header, menus and the command menu.
- `kerjayaku-components.css` (rewritten): surfaces, buttons, forms, switches, segmented controls, filters, badges,
  callouts, tables (sticky headers; labelled records below 992px), lists, tabs, task surfaces, toasts, skeleton loading,
  charts and every module composition from A2–A11.
- `kerjayaku-overview.css` (new): the Overview command centre.
- YNEX is no longer loaded. `ynex.min.css` (680 KB) was removed from `public/`; Bootstrap 5.3 stays for its grid,
  form and utility classes. The template source in `assets/admin-template/` is untouched.

**Shell (`php/views/admin.html`, `public/js/admin.js`, `public/js/admin-shell-ui.js`)**
- Rail: grouped destinations; sections with several pages (Analytics, User accounts, Pricing, System settings, Email,
  Access) expand in place to list their pages. Only the current section stays open after navigating. The compact rail
  keeps icons with tooltips; a section icon opens its first page.
- Badges come from `/api/admin/work-queues`, scoped server-side to the admin's modules. New real queues: open security
  issues, failed or uncertain emails, and scheduled price changes that failed in the last 7 days (as well as support and
  feedback). Zero hides the badge. Support and security use the gold "urgent" badge; a collapsed section shows the total
  of its pages. Counts refresh on live updates for the support, feedback, security, email and pricing topics.
- Header: breadcrumb (section › page), search, live-update status, appearance menu, notifications.
- Command menu (Ctrl K / ⌘ K, or the search field): pages the admin can open and real actions (appearance,
  language, collapse the rail, sign out). Keyboard: arrows, Enter, Esc. Nothing is listed that the admin cannot open.
- Account menu in the rail footer: My profile, Notifications, language, Sign out.
- Appearance menu: Light, Dark, System. `theme.js` applies it before first paint (no flash). It is remembered on the
  device when preference storage is allowed in the privacy settings (the existing consent design); until then the menu
  says so and offers "Remember on this device", which opens the privacy choices.

**Task surfaces (`sheet()` in `public/js/admin-access.js`)**
Every module opens tasks through one helper. It no longer slides in a side drawer. It picks a presentation by the task:
- compact: a small centred dialog (confirmations, a code, one value);
- dialog: a centred dialog for short forms and summaries (up to 7 fields, no tables or tabs);
- page: a full-window page with a Back button, the section name and a readable column for long forms and rich records
  (package editor, roles, campaigns, broadcasts, email templates, admin details, feature controls, and others).
  Browser Back leaves the page; unsaved changes are never discarded silently (Back, Escape, Close and Cancel all ask).
On phones, dialogs rise from the bottom as sheets; pages fill the screen.

**Sign-in (`admin-login.html`, `admin-login.js`, `kerjayaku-login.css`)**
Wine stage with the brand and what the area is for; a calm form side with step indicator, show/hide password,
Caps Lock warning, field-level validation, a busy state that keeps the button size, a large code field for step 2 that
accepts pasted codes, and the same server responses as before. Both themes; the stage becomes a top band on phones.

**Overview (`admin-reports.js` → `overview()`)**
Greeting and Malaysia date, a live status line computed from the attention list, shortcuts to pages the admin can open,
today's figures with 14-day sparklines and totals, the active-accounts trend, the prioritised attention queue, new
accounts and net revenue (if the admin has Pricing), and recent administrator activity (if the admin has the activity
log). All numbers come from `/api/admin/insights/overview` and `/api/admin/audit/entries`; nothing is estimated.

## Route checklist

| Page | Route | Shell, tokens, components | Task surfaces | Rendered QA |
| --- | --- | --- | --- | --- |
| Sign-in | /admin/login | Rebuilt | n/a | See UI QA |
| Overview | /admin/overview | Rebuilt | n/a | 1440, 390 |
| Reports, Traffic | /admin/reports, /admin/analytics | System | n/a | 1440, 390 |
| Users, profile | /admin/users, /admin/users/{id} | System | Page / dialog | 1440, 390 |
| Sessions | /admin/operations | System | Confirmation | 1440, 390 |
| Support, Feedback | /admin/support, /admin/feedback | System | Page / dialog | 1440, 390 |
| Announcements | /admin/campaigns | System | Page | 1440, 390 |
| Templates | /admin/templates | System | Page (preview) | 1440, 390 |
| Pricing (7 pages) | /admin/sales … /admin/accesscheck | System | Page / dialog | 1440 (editor tested), 390 |
| AI usage, Mochi | /admin/ai, /admin/mochi | System | n/a | 1440, 390 |
| System settings (4) | /admin/features … /admin/uploads | System | Page / dialog | 1440, 390 |
| Email (4) | /admin/broadcasts … /admin/email | System | Page | 1440, 390 |
| Security, Health, Recovery | /admin/security, /admin/health, /admin/recovery | System | Dialog / page | 1440, 390 |
| Administrators, Roles | /admin/admins, /admin/roles | System | Page | 1440, 390 |
| Activity log | /admin/audit | System | Dialog | 1440, 390 |
| My profile, Notifications | /admin/profile, /admin/alerts | System | Dialog | 1440, 390 |

"System" means the page is rendered by its A2–A11 module markup on the new design system: it has new surfaces,
controls, tables, states and task surfaces, but its layout is the module's own.

## UI QA (signed in on the local development server)

| Area | Result |
| --- | --- |
| 1440px, dark | PASS: 25 pages swept (no load errors, overflow or wrapped buttons); Overview, Packages, package editor page, command menu and appearance menu inspected |
| 1024px, dark, Malay | PASS after fixes: all 33 navigation pages swept with no raw keys or wrapped buttons. The fixes: the header pushed its buttons off screen with long Malay breadcrumbs (breadcrumb now truncates; live pill hidden under 1200px), grid columns could not shrink below wide tables, and table cells are tighter between 992 and 1365px |
| 768px, light | PASS: all navigation pages swept; off-canvas rail, Escape and focus return, section tabs, Overview inspected |
| Task surfaces | PASS: page mode (Back, browser Back, unsaved-change guard, Discard, focus return, nothing saved) and dialog mode (feature price, Escape) |
| Sign-in | PASS: 390px and 1440px, light and dark, empty-field validation and focus |
| 736px (phone layout tier, below 768px), dark, Malay | PASS: all 33 navigation pages swept with no errors, clipping, overflow or wrapped buttons. Overview (2×2 shortcuts, two figures per row), labelled-card table rows, scrolling section tabs and the bottom-sheet dialog were inspected. Fixed: a standalone link on the Mochi page was 24px tall and now has a 44px target |
| 360/390px signed in | UNVERIFIED: the browser pane's phone emulation also swaps the user agent, and admin sessions are bound to the user agent, so the server ends the session (correct behaviour). The 599px, 575px and 379px rules (single-column filters, stacked dialog buttons, one figure per row) have not been seen signed in. Check them on a real phone |
| Automated contrast audit | PASS for text: an in-page script checked every visible text element on Overview, Packages, Support, Users (dark) and the same plus Security (light). It found no failures below 4.5:1 (3:1 for large text). The only flags were header and shortcut elements on `color-mix()` backgrounds, which the script could not read; screenshots show they are fine. Non-text contrast (switch tracks over 3:1) was chosen by calculation and not measured |

## R2 refinement (same date)

Feedback: the admin felt chunky, full-page forms were unwanted, the maintenance page did not match, and emails
used the old design.

- **Density and type.** Tokens moved to `public/css/k-tokens.css` (shared with system pages). Interface text is
  14px (16px on touch screens), page titles 22px semibold, controls 36px, buttons 34px, radius 8/12/14px. Palette
  moved to cleaner neutrals (`#f5f5f6` canvas, `#1c1a1e` ink); dark mode is graphite with wine kept to the rail.
- **Components.** Quieter fields with a soft focus glow, native-style switches, 28px segmented controls, smaller
  badges, tables without a grey header band and ink-coloured record names, native-style menus (highlighted row),
  spring toasts, and a 56px translucent header with a slimmer 15.5rem rail.
- **Modals instead of full pages.** `sheet()` now opens every task as a centred modal sized to it: compact (440px),
  dialog (580px), large (760px) and xl (1080px, editors with a live preview). Cards inside a modal are flattened into
  sections. A single form's closing actions are pinned to the modal's bottom edge. The modal closes with a short
  animation, and a backdrop click closes it only when nothing is unsaved. On phones it rises as a bottom sheet.
- **Maintenance page.** It was rebuilt on the system tokens: correct lockup colours (the old `appearance.css` rule
  painted the whole logo crimson), a wine stage with the brand mark, a status chip, the expected return time, and
  English and Malay copy through interface keys.
- **Email.** `EmailTemplate::html()` was redesigned: the hosted Kerjayaku logo (`/img/brand-wordmark.png` on
  `APP_URL`, with a typeset fallback), a white card with a crimson top edge, 24px title, a 10px-radius button with a
  copy-the-link fallback, a rounded details panel and a quiet footer. The admin template preview inlines the same
  logo, because its sandboxed frame cannot load remote images.
- **Release.** `css/k-tokens.css` is added to the admin-surface style allow-list.

## R3 settings, controls, notifications (same date)

- **Sign-in:** a minimal internal form (one card, logo, "Administration" label, fields). Browser autofill keeps the field colours.
- **Maintenance:** a plain status page. It has a thin "checking" line, a pulsing status, a details list (status,
  expected back, your work) and English and Malay copy. The estimate row now shows only the Malaysia time.
- **Settings layout and controls** (`public/js/admin-enhance.js`, `admin-ui/kerjayaku-controls.css`). These are
  presentation only, so the native controls stay the source of truth:
  - Runs of switches become setting tiles (words left, switch right), 2–3 per row on wide screens.
  - Number fields get − / + steppers that respect min, max, step and disabled.
  - Selects with 2–4 short options get a segmented control that drives the select.
  - Text areas grow with their content and show a count near the limit.
  - Password fields get a show/hide button.
  - On page forms, the save bar floats with "Unsaved changes" once something changes.
- **Table pages:** tables longer than 15 rows are paged on the client (Previous/Next, "1–15 of 22"). Rows a module
  filters out are not counted. Tables the server already pages are left alone. All rows still load on first
  request, so the server payload is unchanged for those tables.
- **Notifications:**
  - The bell opens a live panel with the latest six, mark-all-read and "View all". A new notification rings the bell
    and refreshes an open panel.
  - The inbox is grouped by day, with All/Unread filters, area icons, relative times and hover actions.
  - `GET /api/admin/alerts?filter=unread` is supported, and both counts come from one query.
- **Database:** `040_admin_queue_indexes.sql` (additive) indexes `user_feedback.status` and
  `security_incidents.status` for the navigation badge counts. It is mirrored in `schema.sql`.
  **It must be applied to each database.**
- **QA (signed in):**
  - AI usage, My profile, Mochi, Feature availability (paging with filter), the bell panel and the inbox were
    checked in light and dark. The inbox items were shown with sample data injected in the browser only.
  - All 33 pages were swept at 1024px with no errors, clipping or wrapped buttons.
  - Phone widths remain unverified while signed in. The emulator changes the user agent, which ends the bound
    session.

## Remaining work (next phases)
- Per-module composition passes. Each module still uses its A2–A11 layout. The next passes should redesign them one
  module at a time, in this order: Users and profile, Support, Pricing, Email, System settings, Security and Health,
  then the rest.
- Tables: column visibility, bulk selection and bulk actions are not built. Each one needs server support first.
- Shell copy: the sign-out confirmation and some shell messages are still English-only strings in `admin.js`.
- The command menu searches pages and actions only. It does not search records such as users or tickets yet.
