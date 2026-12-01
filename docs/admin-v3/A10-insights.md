# Phase A10: insights and monitoring

Status: complete. QA was done signed in on the local development server. Date: 2026-12-01.

## What changed

**Overview** (`/admin/overview`)
- **Needs attention:** one list, sorted Urgent → Check → For you. It only shows items for pages this admin can open. Each item links to the page that fixes it:
  - support requests past target, waiting for a reply, or assigned to you
  - new feedback
  - failed emails, or emails stuck because the mail worker hasn't run
  - failed scheduled price changes, stuck checkouts
  - maintenance on or scheduled, features down
  - missing database changes, failed requests
- **Today** (since midnight, Malaysia time): active accounts, new accounts, revenue (needs Pricing access), AI uses, support requests (needs Support access).
- **14-day charts:** active accounts, new accounts, and net revenue (needs Pricing access). In test payment mode, revenue is labelled "Test payments".

**Reports** (`/admin/reports`)
- Tabs: Growth, Revenue (needs Pricing access), Usage, Retention, Care.
- Period: 7, 30 or 90 days, or your own dates, up to one year. The report, period and dates are kept in the address bar.
- **Growth:** new and active accounts, average active per day, verified share. Funnel: registered → verified → made a resume → downloaded a PDF → bought a package.
- **Revenue:** net revenue after refunds, orders, average order, buyers, refunds, discounts. Breakdown by package and by promotion. Only orders in the current payment mode are counted.
- **Usage:**
  - AI uses by tool (AI review, Refine, Assist me, AI letter drafting)
  - PDF downloads
  - resumes and cover letters created
  - designs chosen
  - what Coin is spent on
- **Retention:** weekly sign-up cohorts (weeks start Monday), with the share active in weeks 1–4. Weeks still to come are blank, not 0%.
- **Care:** rating, responses, share rated 4–5, the rating distribution, results by area, support volume, typical first reply, and first-reply and resolution on-time rates.
- **Export CSV** needs `reports.export` and a fresh authenticator code. Each export is logged as `admin.report_exported`.

**Traffic** (`/admin/analytics`): visitors, page views, new accounts and the share of visitors who registered. Same period control and export as Reports.

**Health** (`/admin/health`)
- An overall state, then checks grouped by area: platform, background work, email, payments and live updates, requests in the last 24 hours, and what people can use.
- Each check is OK, Check, Failed or Unknown, explained in one sentence, with an Open link when something needs fixing.
- Failed requests and slow responses list their top paths, with ids replaced by `{id}` and order references by `{order}`.

**Charts:** one series each, drawn at the real width and redrawn on resize. A tooltip appears on hover and with the arrow keys, Home and End. Every chart has a "Show as table" view.

All dates are Malaysia days (UTC+8). All text is in English and Malay.

## Files
- New:
  - `php/src/Admin/Insights.php`
  - `php/src/Admin/Monitoring.php`
  - `php/src/Actions/AdminInsightActions.php`
  - `public/js/admin-reports.js`
  - `scripts/check-insights.php`
- Changed:
  - `php/src/AdminRoutes.php`: permissions, plus step-up for exports
  - `php/src/Application.php`
  - `php/src/InterfaceText.php`: `ins.*`
  - `public/js/admin.js`: built-in overview removed, module registered, headings updated
  - `public/admin-ui/kerjayaku-components.css`
  - `php/views/admin.html`
  - `scripts/build-release.php`
  - `composer.json`
- Removed old pages: the Service quality report (`admin-insights.js`), Traffic analytics and Server status (`admin-control-centre.js`), and the built-in Overview.

## Routes (all GET)

| Route | Needs |
| --- | --- |
| `/api/admin/insights/overview` | `overview.view` |
| `/api/admin/insights/traffic` | `analytics.view` |
| `/api/admin/insights/{growth\|revenue\|usage\|retention\|care}` | `reports.view` (revenue also needs `pricing.view`) |
| `/api/admin/insights/{kind}/export` | `reports.view` + `reports.export` + step-up |
| `/api/admin/monitoring` | `operations.view` |

No migrations. Everything is read from existing tables.

## Tests
- `scripts/check-insights.php` passes 34 unit assertions and 63 integration assertions on a disposable database. It covers:
  - Malaysia day boundaries; invalid, reversed and over-a-year periods
  - route permissions and step-up
  - empty data
  - revenue refused without Pricing access
  - AI review counted on POST only
  - the funnel; test payments not counted as purchases
  - cohorts with weeks still to come
  - export rows
  - health statuses and path masking
- `composer check` passes. These integration suites pass: care, product controls, email, promotions, admin security.
- `php scripts/build-release.php` builds the release package.

## Limits to know
- **Activity counts come from the request trail, which keeps 90 days.** Reports that start earlier show a notice.
- **Mochi chats can't be counted.** Successful Mochi calls aren't written to the request trail.
- **Missing column locally:** Health flags `campaigns.action_target` on the local database. Apply the pending migration before release.
- **Local warnings:** the mail worker has never run here, and mail isn't configured (166 emails waiting). Health and Overview report both correctly.

## UI QA
| Area | Result |
| --- | --- |
| Principles and layout | PASS: Overview, all five Reports tabs, Traffic and Health rendered and inspected |
| Typography and copy | PASS after fixes: singular wording ("1 database change has…"), axis labels that showed "0, 0, 0" and "0.5", Care chart grouped by Malaysia day |
| Responsiveness | PASS: 360, 390, 768, 1024 and 1440px on every page. No page overflow, clipped cells, wrapped buttons or overlapping axis labels |
| Navigation and input | PASS: tabs, period buttons and custom dates kept in the URL. Reversed dates show an error. CSV export downloaded and was logged (`admin.report_exported`, 30 rows) |
| States and feedback | PASS: empty data, test-payments notice, 90-day trail notice. Health shows the real local failures (missing column, mail worker, mail settings) |
| Accessibility and privacy | PASS: chart tooltips work with the pointer and arrow, Home and End keys; every chart has a table view. Contrast checked in light and dark mode: retention cells at least 7.5:1 in light and 8:1 in dark (the tint was capped after white text measured 2.6:1); chart colour 7.5:1 in light and 4.9:1 in dark. Ids are masked in Health |
| Malay | PASS: every page at 360px in Malay with no raw keys; dates are in Malay ("1 Dis") |

Not checked in the browser: the step-up prompt on export (your code was still fresh). The route tests cover it.
