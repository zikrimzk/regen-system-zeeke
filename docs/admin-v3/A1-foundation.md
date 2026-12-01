# Phase A1: admin foundation

Status: complete; visual QA done with an owner sign-in on the local development server. Date: 2026-12-01.

## What changed

- **YNEX design system.** Only the files the shell uses are copied into `public/admin-ui/`: `bootstrap.min.css` (5.3.2), `ynex.min.css` (template styles, Google Font imports removed so CSP and privacy hold), plus two Kerjayaku files: `kerjayaku-admin.css` (brand tokens mapped onto YNEX/Bootstrap variables, shell layout) and `admin-shell.js` (mirrors light/dark appearance onto `data-theme-mode` and `data-bs-theme`). Bootstrap JS, chart libraries and icon fonts come in with the phases that use them.
- **Shell.** `php/views/admin.html` now uses YNEX structure: dark sidebar (`app-sidebar`), sticky header (`app-header`), content area (`app-content`). Sidebar groups use sentence-case category labels, an active indicator, work-queue counts, compact rail on desktop and an off-canvas panel under 992px with focus trap, Escape and scrim. The account stays in the sidebar footer.
- **Real module URLs.** Every module and section has its own page, for example `/admin/users`, `/admin/pricing`, `/admin/maintenance`. Sidebar items are links, so open-in-new-tab works. Reload and back/forward restore the same module. The address bar always shows the module actually displayed (a group such as `/admin/insights` resolves to its first allowed section).
- **Old links.** `/admin?view=users` redirects (302) to `/admin/users`. Only views in `Navigation::adminViews()` are accepted.
- **Security.** Unchanged permissions: signed-out requests to any `/admin/*` page redirect to `/admin/login` (303) before any shell HTML is sent; unknown admin paths return 404; every API call still goes through `AdminAccess::allows()`. Admin pages are `no-store` and never valid candidate return targets.
- **Existing module screens** (users, pricing, support, and so on) render inside the new shell unchanged. Each one is rebuilt in its own later phase.

## Files

| File | Change |
| --- | --- |
| `php/src/Routes.php` | `page()` resolves `/admin/{view}`; `adminViewRedirect()` for old links; maintenance and no-store policy use `page()` |
| `php/src/Application.php` | Admin pages served through `Routes::page()`; old `?view=` redirect after the session check |
| `php/src/DeploymentSurface.php` | Candidate deployment redirects `/admin/{view}` to the portal; portal serves it |
| `php/src/Navigation.php` | `adminViews()` allowlist; YNEX sidebar markup with real links |
| `php/src/PageRenderer.php` | Content-hash versions for `/admin-ui/` assets |
| `php/views/admin.html` | New YNEX shell |
| `public/js/admin.js` | Path-based routing, link navigation, renamed shell hooks, 992px breakpoint |
| `public/admin-ui/*` | New design system files |
| `scripts/build-release.php` | Admin build includes and versions `admin-ui/` |
| `scripts/check.php`, `scripts/check-page-assets.php`, `scripts/check-phase01.php` | Asset checks cover `admin-ui/`; 97 new route assertions |
| `docs/regen-v2/01-route-map.md` | Admin URL row updated |
| `.gitignore` | `/assets/admin-template/` (licensed source) |

No database migrations.

## Tests

- `composer check`: all 11 suites passed.
- `php scripts/check-phase01.php`: 228 assertions passed (was 131), including every module URL, old-link redirect, 404 for unknown/nested/uppercase paths, allowlist on `?view=` and no candidate return to admin pages.
- Local HTTP (dev router, port 8080): `/admin/users` signed out → 303; `/admin?view=users` signed out → 303; `/admin/unknown` → 404; `/admin/login` → 200; `/admin-ui/*.css` → 200.

## UI QA

Rendered on `localhost:8080` (dev router, local database) after the owner signed in. Automated in-page sweeps visited all 25 module pages.

| Area | Result | Evidence |
| --- | --- | --- |
| Principles and layout | PASS | One shell for all 25 module pages; sidebar groups, header, page title and section tabs in a consistent reading order |
| Typography and copy | PASS | System font stack (no external fonts); sentence-case category labels; no wrapped button or link labels on any page at 360 and 1440px, light and dark |
| Responsiveness (360/390/768/1024/1440) | PASS | No horizontal overflow on any page at 360 or 1440px, or on Overview at 390, 768 and 1024px; sidebar becomes a slide-in menu below 992px; compact rail on desktop |
| Navigation and input | PASS | Sidebar links have real URLs; back/forward, reload and old `?view=` links tested; menu opens with Enter, Tab and Shift+Tab stay inside it, Escape closes it and focus returns to the menu button |
| States and feedback | PASS | All 25 module pages loaded without the error state; read-only, loading and live status reuse the existing renderers |
| Accessibility and privacy | PASS | Shell text ≥4.5:1 in light and dark (after fixing the selected tab); 44px icon buttons; skip link, landmarks, `aria-current`, labelled icon buttons; no external requests (Google Font imports removed); no console errors |
| BM and EN | PASS | BM labels fit at 360px with nothing clipped after the phone wordmark size change |
| Visual and functional tests | PASS (shell) | `composer check` passes; save actions inside module screens were not exercised, to avoid changing local data. Their APIs and handlers are unchanged |

Fixed during QA:
- Light mode sidebar showed YNEX's navy menu colour: brand tokens now outrank YNEX theme presets.
- YNEX colours (cyan secondary buttons, teal, purple, orange) remapped to Kerjayaku success, warning, danger and neutral tokens; secondary buttons restored to the Kerjayaku neutral style.
- Selected section tab was 3.5:1 in dark mode: now uses the accent token (passes).
- Sidebar logo and close button were hidden on phones by a YNEX `!important` rule: restored, and focus now moves to the close button when the menu opens.
- Admin label overlapped the close button at 360px, and BM "Pentadbiran" was cut off: brand area now shrinks and the phone wordmark is smaller.
- Purple second chart series in the old admin CSS replaced with the brand neutral.
- Google Font imports were still in the minified YNEX file (blocked by CSP but noisy): removed.

## Manual QA checklist

1. Sign in at `/admin/login`; land on the first allowed module and see its URL in the address bar.
2. Click each sidebar item; reload; use back and forward.
3. Ctrl+click a sidebar item: it opens in a new tab on the same module.
4. Visit `/admin?view=support`: arrives at `/admin/support`.
5. Collapse the rail on desktop; reload: stays compact.
6. At 390px: open menu, Tab cycles inside the panel, Escape closes and returns focus.
7. Switch to dark appearance: sidebar, header and content stay readable.
8. Sign in as a delegated admin with few modules: only those items appear; typing another module URL shows the first allowed module.
9. Users, pricing, support and maintenance screens still load and save.

## Remaining issues

- Existing module screens keep their older styling inside the new frame until their phases.
- Bootstrap's `.btn` and the existing `.btn` styles both load. They render correctly now; the conflict goes away as each module moves to YNEX components.
- Save flows inside the existing module screens were not exercised in this phase (no data changes made).

## Next phase dependencies

A2 (security and access) builds on this shell: TOTP setup and challenge pages, roles and permission registry pages, My account.
