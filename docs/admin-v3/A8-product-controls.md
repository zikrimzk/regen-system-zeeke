# Phase A8: product controls

Status: complete. QA was done signed in on the local development server. Date: 2026-12-01.

## What changed

**Feature availability** (System settings → Feature availability)
- List of all 22 features:
  - grouped by area (documents, AI tools, account and support), with search
  - each feature's state: available, off, hidden, in downtime, or off globally (AI off, registration off…)
  - any running or upcoming downtime
- Feature sheet:
  - **Switches:** "Users can use it" and "Shown".
  - **Dependency warnings:** turning off Resume editing warns that it also stops Resume creation, Template gallery, the AI tools, PDF downloads and others. A feature that needs one which is unavailable says so.
  - **Message:** English and Malay versions, with a preview of what people see.
  - Turning a feature off asks for confirmation and names everything it also stops.
- **Downtime windows** (new): a feature can have several windows.
  - Each window has a start (empty means now), an optional end, and its own English and Malay message.
  - Windows for the same feature cannot overlap, and a window without an end blocks later ones.
  - A running window can be ended early; an upcoming one can be cancelled.
  - History keeps ended and cancelled windows, with who created them.
  - Each feature's downtime list shows windows that are running, upcoming and past.
- People see the message in the language they use Kerjayaku in. The API's `availableAfter` is the end of the running window.
- Changes are logged with before and after values. Previously the raw request body was logged without the earlier state.

**Maintenance** (System settings → Maintenance)
- Rebuilt in the new design. When: keep open, start now, or schedule. You can also:
  - end automatically at a chosen time, with 30 min / 1 h / 2 h / 4 h shortcuts
  - show an expected return time
- New **Malay version** of the title and message (both or neither):
  - People using Kerjayaku in Malay see it, including in live updates on the maintenance page.
  - The page declares its language, and the return time is in Malay.
- Preview: an inline preview with an English/Malay switch, plus "Open full preview" showing the saved page exactly as users see it.
- Applying still asks for confirmation and a fresh authenticator code.
- Changes are logged with before and after values.

**AI settings** (Product → AI usage)
- Rebuilt in the new design:
  - The AI on/off switch asks for confirmation before turning AI off for everyone.
  - Free Coin per account, and renewal every N hours (disabled when renewal is off).
  - A plain-language summary of the policy.
- Links to related settings: per-account limits (account profile), per-tool prices (Feature prices) and turning off one tool (Feature availability).

**Mochi settings** (Product → Mochi)
- Rebuilt:
  - **Status:** availability now, home page visibility, and today's requests against the daily budget.
  - **Settings:** availability and hours, play and reactions, and AI spending.
- Changes are logged with before and after values, only for the settings that changed. Previously every setting was logged without the earlier values.
- Per-account Mochi limits stay on each account's AI and Mochi tab, from A4. The duplicate account search on the old page was removed.

**Resume templates** (Product → Resume templates)
- Rebuilt:
  - **Summary:** designs shown, people using a design, saved resumes.
  - **List:** filter by shown/hidden, with search.
  - **Each design:** thumbnail, collection, shown and Popular badges, display order and usage.
- Actions:
  - **Preview:** the sample in a sandboxed frame.
  - **Settings:** shown, Popular badge, display order.
  - **Saved resumes:** only for administrators allowed to open private resumes.
- Saved resumes are listed with a reminder that they are private. Each opens as a PDF, and the server logs every opening.

**Removed** (replaced by the new module):
- the old features page in `admin-control-centre.js`
- the old maintenance page in `admin-maintenance.js` (support attachments stay there)
- the old AI and Mochi pages in `admin.js`
- `admin-templates.js`

## Files

| Area | Files |
| --- | --- |
| Database | `database/migrations/038_product_controls.sql`, `database/schema.sql`, `php/src/SchemaReadiness.php` |
| Domain | `php/src/{FeaturePolicy,MaintenanceService,MaintenanceController}.php`, `php/src/Admin/ActivityCatalogue.php` |
| HTTP | `php/src/Actions/{ControlCentreActions,AdminActions}.php`, `php/src/AdminRoutes.php` |
| Admin UI | `public/js/admin-product.js` (new), `public/js/{admin,admin-control-centre,admin-maintenance}.js`, `public/js/admin-templates.js` (removed), `php/views/admin.html`, `public/admin-ui/kerjayaku-components.css`, `php/src/InterfaceText.php` |
| Candidate | `public/js/maintenance.js` |
| Checks | `scripts/check-product-controls.php` (new), `scripts/check-admin-control-centre.php`, `scripts/check-page-assets.php`, `scripts/check-release-templates.php`, `scripts/build-release.php`, `composer.json` |

## Routes

All under `/api/admin`. New:

| Route | Access |
| --- | --- |
| `GET /features/{key}/downtimes` | `features.view` |
| `POST /features/{key}/downtimes`, `POST /features/downtimes/{id}/end` | `features.view` + `features.manage` |

Unchanged:
- `PUT /features/{key}`, which now also takes `messageMs`
- `GET`/`PUT /maintenance`, which now take `titleMs` and `messageMs`
- `GET`/`PUT /settings/ai` and `/settings/mochi`
- `GET /templates`, `PATCH /templates/{id}` and the saved-resume routes

## Migration

`038_product_controls.sql` makes these changes. It has been applied locally and **must be run on deploy**.
- adds `feature_controls.message_ms`
- adds the `feature_downtimes` table
- adds `maintenance_controls.title_ms` and `message_ms`
- moves each current or future legacy window into the new table, then clears the old columns so there is one source

Before the migration runs, the old single window is still honoured; afterwards the old columns are never read.

## Tests

- `composer check` passes (exit 0), including the new `check-product-controls.php` (19 unit assertions). The unit checks cover:
  - messages in each language, with fallbacks
  - downtime message precedence
  - dependency map validity
  - Malay maintenance wording
- `php scripts/check-product-controls.php --integration`: 42 assertions on a disposable database:
  - before/after logging and version conflicts
  - windows: past start, inverted dates, overlaps (including open-ended)
  - now-starting window blocks the feature with its Malay message
  - future window not active; ending and cancelling; no double ending
  - history states and who created each window; every action logged
  - scheduled window starts on time
  - legacy columns ignored after migration
  - Malay maintenance pair rule; browser times accepted; maintenance before/after log
- `check-admin-control-centre.php` (57, with a development configuration via `REGEN_HTTP_FIXTURE_CONFIG`) passes. Its downtime steps now use the window API, with the same expectations: active downtime blocks, expired downtime reopens, inverted dates are rejected.
- The email (64), promotions (61), pricing (54), user management (29), activity log (557) and admin security (104) integration suites pass. Launch delivery (26) and HitPay (46) pass with the development configuration.
- The admin release builds (21.65 MB).
- Not run: `check-release-templates.php`. It also fails on the A7 code (checked by stashing A8), because it expects a fixed count of template sample PDFs and images in the release. It is not part of `composer check`.

## UI QA

| Area | Result | Evidence |
| --- | --- | --- |
| Principles and layout | PASS | Features list with state and downtime; feature sheet with availability, message and preview, then downtime; maintenance editor next to its preview; AI and Mochi grouped into small sections |
| Typography and copy | PASS | No clipped options or placeholders and no wrapped buttons in English or Malay at 360, 768, 1024 and 1440px; count-safe wording ("Saved resumes: 1") |
| Responsiveness | PASS | No page or sheet overflow on the five pages at 360–1440px; in Malay at 360px the Features area buttons scroll inside their own strip |
| Navigation and input | PASS | Area filter and search; links from AI settings to related pages; quick durations; preview language switch |
| States and feedback | PASS | Dependency warning; confirmations for turning a feature off, turning AI off, ending or cancelling downtime, and applying maintenance; inline errors (inverted dates, Malay pair, Mochi hours) |
| Accessibility and privacy | PASS | Labelled fields, switches and segmented controls; sandboxed template preview; private-resume reminder, with server-logged opening; text contrast at least 4.5:1 in light mode on all five pages |
| Visual and functional | PASS | On local data: downtime for Resume renaming scheduled, listed and cancelled, and kept in history; dependency warning on Resume editing (not saved); maintenance Malay preview and validation (not applied); AI, Mochi and template settings saved unchanged (values identical); template preview and saved-resume list |

Fixed during QA:
- The toolbar overflowed at 360px in Malay. Toolbars could not shrink inside the page grid, which affected every page with a filter bar.
- A long placeholder in the feature message was clipped.
- "1 designs" wording.

Fixed during tests:
- After a feature's last window ended, the old single-window columns came back into effect.

## Remaining issues

- The maintenance page's fixed labels (for example the clock caption and button text) are still English. The title, message and return time follow the language.
- The standard unavailable page (`unavailable.html`) shows the localised message but has English surrounding text.
- AI cost reporting from the provider is not available (planned for A10 insights).
- QA left one cancelled downtime window in Resume renaming's history (local data).

## Manual QA checklist

1. Schedule a 2-minute downtime for PDF downloads starting now, with a Malay message. A candidate using Malay sees the Malay message when downloading; after 2 minutes downloads work again with no action.
2. Turn off Resume editing: the confirmation lists every dependent feature; candidates see your message in the studio. Turn it back on.
3. Schedule maintenance 5 minutes ahead with a Malay version and automatic end. At the start time candidates (Malay) see the Malay page; it reopens on its own.
4. Change Mochi's daily budget. The activity log shows only that setting, before and after.

## Next phase

A9 (care): tickets with assignment, priority, SLA, canned replies and internal notes; feedback triage.
