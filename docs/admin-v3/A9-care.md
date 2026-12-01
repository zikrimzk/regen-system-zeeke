# Phase A9: care (support and feedback)

Status: complete. QA was done signed in on the local development server. Date: 2026-12-01.

## What changed

**Support queue** (People and support → Support)
- Queues with live counts:
  - **Needs a reply:** open or in progress, where the requester spoke last
  - **Mine:** open requests assigned to you
  - **Unassigned:** open requests with no owner
  - **Missed target**
  - **Waiting on user**
  - **Done:** resolved or closed
  - **All**
- Filters: search (subject, name, email or #number), priority, category, assignee.
- Sort: due soonest (default), recently updated, oldest first.
- Each row shows the requester, category and "replied 3 h ago" when the requester spoke last, plus priority, status, response target and owner.

**Response targets (SLA)**
- Each priority has two targets: the first reply the requester can see, and resolution. Defaults:

  | Priority | First reply | Resolution |
  | --- | --- | --- |
  | Urgent | 1 h | 8 h |
  | High | 4 h | 24 h |
  | Normal | 24 h | 72 h |
  | Low | 48 h | 120 h |

  The existing single response target carries over as Normal's first reply.
- Every request shows its state: on track, due soon, missed, met or late, with due times.
- New `first_response_at` and `resolved_at` record when the requester first saw a staff reply and when the request was resolved or closed:
  - Internal notes never count as a reply.
  - Reopening clears the resolution time.
  - The migration fills both for existing requests.

**Request page**
- Conversation shows who replied. Internal notes are clearly marked with the author's name, and requesters never see notes or staff names.
- Reply box:
  - saved replies, with the requester's language first and `{firstName}` / `{ticket}` filled in as a draft to check before sending
  - an internal-note switch
  - "status after sending" (defaults to Waiting on user)
  - an unsent draft is kept through live updates, and a sent reply is cleared
- Details:
  - status, priority, assignee, plus "Assign to me"
  - a live update never discards changes to the details
- Requester panel: language, link to their account, device and screen when they wrote, recent sign-ins.
- Closed requests are read-only, with a Reopen action.

**Support settings**
- Response targets per priority, validated (resolution can't be shorter than the first reply).
- The Support page welcome message.
- Up to 50 saved replies, each with a language (previously 20, English only).
- Saving checks the version, and the activity log records only what changed, before and after.

**Assignees fixed**
- The assignee list and its server-side check used per-admin permission rows from before A2, so administrators who get Support access through a role (for example Support agent) were missing.
- Both now use the same role-based permissions as the rest of administration. View-only administrators can't be assigned.

**Conversation text fixed**
- Support messages, saved replies and review notes used the resume text cleaner. That cleaner removed blank lines and stripped list markers such as "1." and "-", so numbered steps and paragraphs were lost.
- They now use `MessageText::clean`, which keeps both. Output is still plain text, escaped when shown.

**Feedback triage** (People and support → User feedback)
- Status tabs (New, Reviewed, Planned, Resolved, All) with counts.
- Filters: area, rating band (1–2, 3, 4–5 stars), and text (comment, name or email).
- The list covers the last 12 months.
- Review sheet:
  - the full comment with detailed ratings
  - status picker and internal note (paragraphs kept)
  - review history with reviewer names
  - version check
- Feedback settings (collection, download prompt, reward Coin, reward limit): the activity log records only what changed, before and after. Previously the raw request was logged.

**Removed**: the old support queue and ticket page in `admin-control-centre.js`, and the old feedback page in `admin-insights.js`.

## Files

| Area | Files |
| --- | --- |
| Database | `database/migrations/039_care.sql`, `database/schema.sql`, `php/src/SchemaReadiness.php` |
| Domain | `php/src/{SupportSla,MessageText}.php` (new), `php/src/{SupportRepository,SupportConfiguration,FeedbackRepository}.php` |
| HTTP | `php/src/Actions/{ControlCentreActions,InsightActions}.php` |
| Admin UI | `public/js/admin-care.js` (new), `public/js/{admin,admin-control-centre,admin-insights}.js`, `php/views/admin.html`, `public/admin-ui/kerjayaku-components.css`, `php/src/InterfaceText.php` |
| Checks | `scripts/check-care.php` (new), `scripts/build-release.php`, `composer.json` |

## Routes

No new routes. These existing routes keep their permissions:

| Route | Change |
| --- | --- |
| `GET /api/admin/tickets` | With `queue`, returns the new queue (filters, counts, targets); without it, the older list |
| `GET /api/admin/tickets/{id}` | Adds targets, requester language and staff names |
| `PATCH /api/admin/tickets/{id}` | Records the first reply and resolution times |
| `GET`/`PUT /api/admin/tickets/configuration` | Adds `sla`, reply `language` and `version`; still accepts the older `responseHours` |
| `GET /api/admin/feedback` | Adds `area`, `rating`, `search` and status counts |

## Migration

`039_care.sql` makes these changes. All are additive. It has been applied locally and **must be run on deploy**.
- adds `support_tickets.first_response_at` and `resolved_at`
- adds an assignee/status index
- fills both times for existing requests

## Tests

- `composer check` passes (exit 0), including the new `check-care.php` (8 unit assertions). The unit checks cover:
  - conversation text keeps paragraphs and numbered steps
  - target states: due soon, missed, met, late, closed without a reply
  - the next due time after a first reply
- `php scripts/check-care.php --integration`: 37 assertions on a disposable database:
  - **Settings:** older settings carried over, validation, version conflicts, before/after log with only changes, older clients
  - **Assignees:** role-based, with view-only administrators refused
  - **Request lifecycle:**
    - steps kept in requests
    - an internal note is not a reply
    - the Mine, Unassigned, Needs a reply and Waiting queues
    - a user reply puts the request back in Needs a reply
    - the first reply time is kept
    - resolution time is recorded on resolving and closing, and cleared on reopening
  - **Queue:** missed target with due-soonest sorting, search and filters
  - **Detail:** staff names and language, and nothing private shown to requesters
  - **Feedback:** filters, counts, reviewer names, kept steps, stale review rejected, policy log
- The control-centre suite (57, including support ownership; run with `REGEN_HTTP_FIXTURE_CONFIG`) and the product controls, email, promotions, pricing, user management, activity log and admin security integration suites pass. Launch delivery and HitPay pass with the development configuration.
- The admin release builds (21.67 MB).
- Not run: `check-feedback-and-access.php`, which reads the project's own `.env` (staging).

## UI QA

| Area | Result | Evidence |
| --- | --- | --- |
| Principles and layout | PASS | Queue tabs with counts and filters; request page with the conversation and reply on the left and details, targets and requester on the right (stacked below 1200px); feedback list with a review sheet |
| Typography and copy | PASS | No clipped options or placeholders and no wrapped buttons in English or Malay at 360, 768, 1024 and 1440px; count-safe wording ("Requests: 1") |
| Responsiveness | PASS | No page or sheet overflow on the queue, settings, request page, feedback and both feedback sheets at 360–1440px |
| Navigation and input | PASS | Request address `/admin/support?ticket=N`; back to the queue; account link; saved-reply insert; Assign to me |
| States and feedback | PASS | Empty queue messages; inline errors (shorter resolution target, incomplete reply); confirmation before reopening; toasts |
| Accessibility and privacy | PASS | Labelled fields (hidden labels for target inputs); star ratings with text labels; notes marked in text, not colour alone; requesters never see notes or staff names; text contrast at least 4.5:1 in light mode (stars fixed from 1.33 to 6.07) |
| Visual and functional | PASS | With one QA request on the QA test account (deleted afterwards with its notifications): assigned to me, internal note (first reply time unchanged), reply with numbered steps (first reply time set, target met), resolved (resolution time set); saved reply added, inserted with name and number filled in, then removed (settings back to no replies); feedback sheet with history opened (not saved) |

Fixed during QA:
- After a note was sent, the reply form came back with the note switch on, so the next reply was sent as a note. Sent forms are now cleared; only unsent text is kept.
- Notes were unreadable in dark mode.
- Queue counts used the notification badge style.
- The star colour failed contrast.
- The Malay search placeholder was clipped.

## Remaining issues

- Administrators still can't attach files to replies. Requesters' attachments are shown. This is unchanged from before.
- Targets count calendar hours. There are no business hours or holiday calendar, and waiting on the user does not pause the clock.
- The request status notification to the requester is in English.
- `admin-insights.js` still contains the old support settings dialog and saved-reply helper, which nothing calls. They will be removed in A11.
- Local data: support settings were saved once during QA. They now store the default targets explicitly (same values) and have no saved replies.

## Manual QA checklist

1. As a candidate (Malay), open a support request with steps "1. … 2. …". In admin it appears in Needs a reply with a target; the steps are intact.
2. Add an internal note, then reply with a Malay saved reply. The candidate sees only the reply, with their name filled in; the target shows Met.
3. Give a delegated administrator the Support agent role. They appear in the assignee list and can be assigned.
4. Lower Urgent's first reply target to 1 hour and leave an urgent request unanswered. After an hour it appears in Missed target.
5. Filter feedback to 1–2 stars, mark one as Planned with a note. The status tab counts update and the history shows your name.

## Next phase

A10 (insights and monitoring): overview, reports, analytics, monitoring and health pages.
