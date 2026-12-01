# Phase A3: activity log

Status: complete; QA done signed in on the local development server. Date: 2026-12-01.

## What changed

**Two views of one log**
- *Activity*: what people did, as sentences such as "Aina updated role Support agent" (English and Malay). About 110 event types are described in `php/src/Admin/ActivityCatalogue.php` with an area (module) and an outcome (Done, Refused, Error). Events added later without a description still show a generated sentence.
- *Request records*: the automatic per-request trail (method, path, status, duration). On the local database this is about 90% of all rows, which is why the old log was hard to read.

**Filters** (all kept in the address bar, so a filtered view can be shared, bookmarked or reloaded)
- Search by name, email or event; From and To dates in Malaysia time; quick ranges (Today, 7 days, 30 days); Who (everyone, administrators with a named administrator, users, visitors, system); Area; Outcome.
- Link-only filters (one user, one request, one affected item) show as a note with "Show everything".
- "View activity" from a user's account or support ticket opens `/admin/audit?actor=user&actorId={id}`.

**Entry details** (side panel): sentence, outcome, when (Malaysia time and UTC), who, affected item, area and event key, device, a one-way network reference (never the IP), a before/after table of what changed, other recorded details, and "Show records from this request".

**Tamper evidence**
- Each new activity entry stores the previous entry's hash and an HMAC-SHA256 over its own content. The key is in protected storage (`configuration/activity-chain.key`), not the database.
- "Check for tampering" walks the chain and reports an edited entry, a missing entry or missing newest entries, with a link to the entry. Each entry's panel shows "Unchanged since recorded", "Changed after recording" or "Recorded before protection" (entries before migration 033).
- Request records are not chained, so ordinary page traffic never waits on the chain lock.

**Export**: CSV of the current filters, newest 10,000 rows, with Malaysia and UTC times, the readable sentence, area and outcome. Requires the export permission and a fresh authenticator code. The export itself is recorded.

**Retention**: activity and request records have separate periods (defaults 180 and 90 days). Super administrators (`system.manage`) change them on the page with a fresh code; activity is kept at least 90 days. The notification worker removes expired rows in batches.

## Files

| Area | Files |
| --- | --- |
| Database | `database/migrations/033_activity_log.sql`, `database/schema.sql`, `php/src/SchemaReadiness.php` |
| Domain | `php/src/Admin/{ActivityCatalogue,ActivityChain,ActivityLog}.php` (new), `php/src/AuditLogger.php`, `php/src/AdminRepository.php`, `php/src/NotificationService.php` |
| HTTP | `php/src/Actions/AdminActivityActions.php` (new), `php/src/Application.php`, `php/src/AdminRoutes.php` |
| UI | `public/js/admin-activity.js` (new), `public/js/admin.js`, `public/js/admin-access.js`, `public/js/admin-insights.js` (old log screen removed), `php/views/admin.html`, `public/admin-ui/kerjayaku-components.css`, `php/src/InterfaceText.php` (89 strings) |
| Checks | `scripts/check-activity-log.php` (new), `composer.json`, `scripts/build-release.php` |

## Routes

All under `/api/admin`.

| Route | Access |
| --- | --- |
| `GET /audit/entries` (filters, `before` for paging) | `audit.view` |
| `GET /audit/entries/{id}` | `audit.view` |
| `GET /audit/integrity` | `audit.view`, rate limited |
| `GET /audit/export` | `audit.export`, fresh code |
| `GET /audit/retention` | `audit.view` |
| `PUT /audit/retention` | `system.manage`, fresh code |

The older `GET /audit` and `GET /audit/search` endpoints remain for compatibility; no screen uses them now.

## Migration

`033_activity_log.sql` is additive: `request_id`, `chain_prev`, `chain_hash` columns and two indexes on `audit_logs`, and the one-row `audit_chain` table. Applied locally. On large production logs the `ALTER TABLE` may take some time; run it in a quiet period.

## Tests

- `composer check`: all suites pass; new `check-activity-log.php` (442 unit assertions) checks every event the code records has an area, outcome and both sentences with matching placeholders, filter validation and change extraction.
- `php scripts/check-activity-log.php --integration`: 461 assertions on a disposable database: request IDs, chaining, rollback safety, search by area, outcome, request, name and Malaysia dates, export, detail integrity, detection of an edited, deleted-middle and deleted-newest entry and of a wrong key, and split retention.
- `php scripts/check-admin-security.php --integration` still passes (104) with chained writes inside transactions.
- Admin release builds (17.45 MB).

## UI QA

| Area | Result | Evidence |
| --- | --- | --- |
| Principles and layout | PASS | Activity and request views, filters, list, detail panel and retention card rendered signed in |
| Typography and copy | PASS | Sentences in plain language; no wrapped buttons; no dropdown option clipped in English or Malay |
| Responsiveness | PASS | 0px overflow at 360, 390, 768, 1024 and 1440px, light and dark, both views; filters in two rows on desktop, stacked on phones; detail panel full screen at 360px |
| Navigation and input | PASS | Filters survive reload; view switch; "Show older entries" moves focus to the first new row; Escape closes panels; keyboard-operable row buttons |
| States and feedback | PASS | Empty state with guidance; integrity result shown inline; export asked for a fresh code (real server refusal) and cancel left nothing behind |
| Accessibility and privacy | PASS | Labelled filters, live count, `aria-pressed` view switch; IP never shown; secrets redacted as before. Contrast flags during the sweep were the 180 ms colour transition; settled colours measured about 17:1 |
| Visual and functional | PASS | No server errors since the change |

Fixed during QA: six filters crammed into one row clipped "Administrators and roles"; replaced with a two-row layout sized for the longest label in either language.

## Remaining issues

- Entries recorded before this phase show "Recorded before protection"; the chain starts with the first entry after migration 033.
- Older handlers record some changes without before/after values, so their detail shows recorded details only. Each module phase (A4+) will record proper before/after values.
- Error stack traces are not shown; the request ID links activity to the request record and to server logs.

## Manual QA checklist

1. Change a setting, then open its entry: the before/after table shows only what changed.
2. Click "Check for tampering": it reports the protected entries checked.
3. Filter by Area and Outcome, reload, copy the URL to another tab: same results.
4. Export CSV: a code is requested if your last one is older than 10 minutes; the file opens in Excel with Malay characters intact.
5. Change retention to 365/60 days: the card updates and the change appears in the log.

## Next phase

A4 (users): full user profile with tabs, notes, tags, segments and per-user overrides, recording before/after values for every change.
