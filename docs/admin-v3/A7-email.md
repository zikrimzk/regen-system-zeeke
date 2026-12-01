# Phase A7: email

Status: complete. QA was done signed in on the local development server, without sending any email (see UI QA). Date: 2026-12-01.

## What changed

**Email templates** (Email → Email templates)
- Nine emails can be reworded in English and in Malay:
  - verify email address
  - password reset
  - welcome
  - payment receipt
  - announcement
  - support update
  - security notice
  - account update
  - delivery test
- Administrators change text only: subject, opening, section heading, details and button label. The layout, links and footer stay in code, and every value is escaped, so wording cannot inject HTML.
- Variables:
  - Each email lists its own variables ({firstName}, {minutes}, {package}, {title}, {message}). They are inserted where the cursor is.
  - Unknown variables are rejected.
  - Notices must keep {title} in the subject and {message} in the details, so each email still carries its own content.
- Live preview:
  - It is rendered by the server with example values, so it matches what is sent.
  - It shows in a sandboxed frame, at desktop or phone width.
- Other behaviour:
  - Switching language is blocked while there are unsaved changes.
  - "Use built-in wording" restores the original text for one language.
  - Saving checks the version, so two administrators can't overwrite each other.
- "Send test" sends to the signed-in administrator's own address only, at most 5 times in 10 minutes. It is disabled until mail is set up.
- Without any saved wording, every email reads exactly as before, apart from these deliberate changes:
  - The password reset opening no longer says an administrator requested it, so it also fits self-service resets.
  - Emails now carry their language (`lang`), and the footer is translated.

**Language per account**
- New `users.language`. It is saved when a signed-in person switches language, or once per session if it is not set yet.
- Emails use the recipient's language. Accounts without a saved language get:
  - English from the background worker
  - the current page language for emails sent during a request, such as the verification email at registration

**Broadcasts** (Email → Broadcasts; replaces the old Broadcast page)
- A broadcast has:
  - an English title and message, and an optional Malay version (both fields or neither)
  - an audience: all active or verified accounts, optionally narrowed to a saved segment
  - "Also send by email", optional
  - a send time: now, or a time up to 90 days ahead
- Before sending:
  - A live count shows how many accounts it reaches and how many will also get an email (verified, opted in, and announcement emails turned on).
  - A confirmation tick and a fresh authenticator code are required.
  - At most 10 broadcasts an hour per administrator.
- History shows, per broadcast:
  - delivered and read counts
  - email accepted, waiting, failed and not sent
  - status: scheduled, queued, sending, sent or cancelled
- A broadcast that hasn't started can be cancelled.
- The worker:
  - sends each account the version in its language
  - includes only current segment members
  - waits for the scheduled time, and includes accounts created before it sends
- A segment used by an unfinished broadcast cannot be deleted.
- The old `/admin/notifications` address opens Broadcasts.

**Delivery log** (Email → Delivery log)
- Summary:
  - waiting to send
  - accepted and failed in the last 24 hours
  - needs attention
  - when the mail worker last ran
  - a warning when mail isn't set up
- Email channels: turn account, support or announcement email off for everyone. This moved here from the old Broadcast page.
- Needs attention: failed and interrupted emails. Addresses are masked, and failed ones can be retried. Interrupted ones are not retried automatically because they may have arrived.
- History:
  - Filters: kind of email, result, Malaysia date range, and an exact address.
  - The exact address is matched by its hash. It is never stored in plain text, and it is kept out of the page URL.
- The old page listed failed recipients' full addresses; the new page masks them.

**Mail settings**: the existing server settings and delivery test, now under Email → Mail settings. Unchanged.

**Logging**: email wording changed (only the changed fields, before and after), restored, test sent; broadcast queued and cancelled.

**Also fixed**: switches that are on did not show the action colour (from A5). All admin switches now do.

## Files

| Area | Files |
| --- | --- |
| Database | `database/migrations/037_email.sql`, `database/schema.sql`, `php/src/SchemaReadiness.php` |
| Domain | `php/src/{EmailTemplates,EmailBroadcasts}.php` (new), `php/src/{EmailTemplate,EmailVerificationService,EmailDeliveryRepository,NotificationService,Application}.php`, `php/src/Admin/{UserDirectory,ActivityCatalogue}.php` |
| HTTP | `php/src/Actions/AdminEmailActions.php` (new), `php/src/AdminRoutes.php` |
| Admin UI | `public/js/admin-email.js` (new), `public/js/admin.js`, `public/js/admin-control-centre.js` (old Broadcast page removed), `php/src/Navigation.php`, `php/views/admin.html`, `public/admin-ui/kerjayaku-components.css`, `php/src/InterfaceText.php` |
| Checks | `scripts/check-email.php` (new), `composer.json`, `scripts/build-release.php` |

## Routes

All under `/api/admin/email`.

| Route | Access |
| --- | --- |
| `GET /templates`, `GET /deliveries` | `email.view` |
| `POST /templates/{key}/{en\|ms}/preview` | `email.view` |
| `PUT`/`DELETE /templates/{key}/{en\|ms}`, `POST /templates/{key}/{en\|ms}/test` | `email.view` + `email.manage` |
| `GET /broadcasts`, `POST /broadcasts/estimate` | `notifications.view` |
| `POST /broadcasts` | `notifications.view` + `notifications.manage`, fresh code |
| `POST /broadcasts/{id}/cancel` | `notifications.view` + `notifications.manage` |

Pages: `/admin/emailtemplates`, `/admin/broadcasts`, `/admin/deliverylog`, `/admin/email`.

## Migration

`037_email.sql` makes these changes. All are additive. It has been applied locally and **must be run on deploy**.
- adds `users.language`
- adds the `email_templates` table
- adds a Malay version, segment, send time and cancellation to `notification_campaigns`

## Tests

- `composer check` passes (exit 0), including the new `check-email.php` (33 unit assertions). The unit checks cover:
  - built-in wording in both languages passing its own rules
  - variables, required variables, subject line breaks
  - escaping and language in the layout
  - each notice kind using its template
  - receipts keeping their rows
  - administrator alerts unchanged
  - Malay preview and footer
  - broadcast language fallback and states
- `php scripts/check-email.php --integration`: 64 assertions on a disposable database, with no email leaving the machine. They cover:
  - saved wording and the other language unaffected
  - version conflict
  - before/after log with only the changed fields
  - listing state
  - the language looked up per account, with first name
  - reset
  - broadcast estimates by verification, segment and opt-in
  - confirmation, Malay pairing, past times
  - segment-only delivery in the right language, email only to opted-in verified members, scheduled waiting
  - results, cancellation (never sent), late joiners included
  - delivery search by hashed address, kind, result and Malaysia dates; partial addresses refused
  - masked needs-attention list
- With a development configuration (`REGEN_HTTP_FIXTURE_CONFIG`), these existing suites pass on the changed mail code:
  - launch delivery (26 assertions, including overlapping workers)
  - admin control centre (57)
  - HitPay (46)
- Promotions (61), pricing (54), user management (29), activity log (551) and admin security (104) integration suites still pass.
- The admin release builds (21.65 MB).
- Not run: `check-feedback-and-access.php`, which reads the project's own `.env` (staging) and cannot take the development configuration.

## UI QA

| Area | Result | Evidence |
| --- | --- | --- |
| Principles and layout | PASS | Template editor next to its live preview (stacked below 1200px); broadcast composer with English first and Malay in a disclosure; delivery summary, channels, attention and filtered history |
| Typography and copy | PASS | No clipped options and no wrapped buttons in English or Malay at 360, 768, 1024 and 1440px; the four-button action bar wraps cleanly on phones |
| Responsiveness | PASS | No page or sheet overflow on the three pages at 360–1440px |
| Navigation and input | PASS | Email group: Broadcasts, Email templates, Delivery log, Mail settings; `/admin/notifications` opens Broadcasts; variable chips insert at the cursor; filters kept in the URL except the address |
| States and feedback | PASS | Mail-not-configured warning; live recipient estimate; inline errors (unknown variable, Malay pair, send time, partial address); unsaved-language guard; confirmations for restoring and cancelling |
| Accessibility and privacy | PASS | Labelled fields and segmented controls; preview frame sandboxed with no scripts; addresses masked; exact-address search by hash and kept out of URLs; text contrast at least 4.5:1 in light mode on all three pages |
| Visual and functional | PASS (no email sent) | On local data: Malay tab, variable insert, invalid variable, Malay wording saved and restored (nothing left saved); broadcast composer validation and estimates (9 active, 8 verified, 1 with email), stopped before sending; delivery filters (3 failed delivery tests), inline address validation. Not done: a test send (mail isn't set up locally) and a real broadcast (the local database has real addresses). |

Fixed during QA:
- The test button was offered without mail being set up.
- Warnings were indented from the cards.
- Switches that are on showed no colour.
- The estimate sentence was ungrammatical.
- A partial address replaced the page with an error.
- The searched address appeared in the URL.
- `/admin/notifications` fell back to Overview.

Fixed during tests:
- The shared text cleaner removed blank lines, which would merge every paragraph in a saved email.
- A customised welcome email lacked the person's first name.

## Remaining issues

- In-app notification text for the welcome and receipt messages is still English; their emails follow the account's language.
- Receipt row labels (Package, Order reference, Total paid) are English in both languages.
- Administrator alert emails stay English and are not editable.
- An account with no saved language gets English email from the worker until it signs in once.
- Open and click tracking is not collected. "Read" counts Notifications messages opened in the app.
- The old `POST /api/admin/notifications/campaigns` endpoint still exists for the old shell; A11 removes it.

## Manual QA checklist

1. With mail set up, open Welcome → Malay, change the subject to include {firstName}, save, then "Send test". The inbox shows "[Ujian] …" with the example name.
2. Switch a candidate account to Malay (`?lang=ms`), then trigger a support reply. The email is in Malay with Malay footer links.
3. Create a broadcast for a small segment with a Malay version and email on, scheduled 2 minutes ahead. Run the worker after the time: members get it in their language; Delivery log shows the accepted emails.
4. Schedule another broadcast and cancel it before its time. Nobody receives it.

## Next phase

A8 (product controls): features and per-feature downtime schedules, maintenance with preview, AI settings and per-account limits, Mochi settings, templates.
