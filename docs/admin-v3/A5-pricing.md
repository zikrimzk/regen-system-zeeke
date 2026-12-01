# Phase A5: pricing engine

Status: complete; QA done signed in on the local development server. Date: 2026-12-01.

## What changed

**Per-feature rules in packages**
- Each feature in a package can have:
  - a use limit (empty means unlimited)
  - a reset period: every day, week or month, measured in Malaysia time, with weeks starting Monday
  - its own validity in days, shorter than the package if needed
- Rules are copied onto each grant at purchase or claim time (`package_entitlements.reset_period`, `expires_at`). Changing a package later never changes what people already own.
- Usage is counted only inside the current reset window. Expired features stop working even while the rest of the package is still valid.
- Existing grants have no rules, so they behave exactly as before.

**Template prices**
- Each design can be:
  - *Standard*: follows its collection (Basic or Premium) and the package rules
  - *Free* for everyone
  - *Sold for Coin* on its own
- Coin purchases use the candidate's existing Coin confirmation dialog. They are idempotent, recorded in the activity log, and the design stays owned when the price changes later.

**Per-account controls** (user profile, Packages tab, new "Feature access" card)
- *Give access*: one feature directly, with uses, reset, days and a reason. It is stored as a manual package so it appears with the account's other packages.
- *Turn off a feature*: the account keeps its packages and Coin but cannot use that feature, either until a date or until it is turned back on. Candidates see "This feature is turned off" with a link to Support; the server refuses the feature everywhere (packages, Coin, per-use and AI reservations, template apply and export).

**Admin pages** (Pricing group in the sidebar)
- *Sales and store*: the existing overview, payment history and store presentation.
- *Packages*: list with price, sale price, what's included (with "per day" or "N days"), validity and status. The create, edit and duplicate sheet has these sections:
  - basics
  - price, sale window and Coin
  - a benefits table (include, limit, reset, valid days, template collections, hidden tools)
  - store presentation and free claims, collapsed by default
- *Feature prices*: how each feature is paid for when no package covers it (packages only, free, one-time Coin unlock, Coin per use where supported). Mochi stays package-only.
- *Template prices*: every design with thumbnail, collection, rule and how many people bought it.
- *Check access*: find an account and see, feature by feature, whether it can be used and why (which package, uses left, next reset, Coin, turned off). It also lists every design, active packages and turned-off features, and the profile links to it directly.

**Recorded changes** (activity log, with before and after values):
- package edits, now including feature rules
- feature price changes
- template price changes
- template purchases
- manual feature access
- features turned off and on

## Files

| Area | Files |
| --- | --- |
| Database | `database/migrations/035_pricing_engine.sql`, `database/schema.sql`, `php/src/SchemaReadiness.php` |
| Domain | `php/src/{EntitlementRules,TemplatePricing,FeatureBlocks}.php` (new), `php/src/Admin/AccessTools.php` (new), `php/src/{PackageAccess,TemplateAccess,FeaturePricing,TokenStore,PaymentOrders}.php`, `php/src/Admin/ActivityCatalogue.php` |
| HTTP | `php/src/Actions/AdminPricingActions.php` (new), `php/src/Actions/CommerceActions.php`, `php/src/Application.php`, `php/src/AdminRoutes.php` |
| Admin UI | `public/js/admin-pricing.js` (new), `public/js/admin-users.js`, `public/admin-ui/kerjayaku-components.css`, `public/js/admin-store.js`, `public/js/admin.js`, `php/src/Navigation.php`, `php/views/admin.html`, `php/src/InterfaceText.php` |
| Candidate UI | `public/js/{feature-access,api,commerce-ui,store,templates}.js` |
| Checks | `scripts/check-pricing-engine.php` (new), `composer.json`, `scripts/build-release.php` |

## Routes

All under `/api/admin`. Every write needs a fresh authenticator code (step-up).

| Route | Access |
| --- | --- |
| `GET /pricing/templates`, `GET /pricing/check?userId=` | `pricing.view` |
| `PUT /pricing/templates/{id}` | `pricing.view` + `pricing.manage` |
| `GET /users/{id}/blocks` | `users.view` |
| `POST /users/{id}/feature-access`, `POST /users/{id}/blocks`, `DELETE /users/{id}/blocks/{feature}` | `users.view` + `users.packages` |

Pages: `/admin/sales`, `/admin/packages`, `/admin/featureprices`, `/admin/templateprices`, `/admin/accesscheck?user={id}`.

## Migration

`035_pricing_engine.sql` makes these changes. All are additive, and NULL values keep the old behaviour. It has been applied locally and **must be run on deploy**.
- adds `token_packages.feature_rules`
- adds `package_entitlements.reset_period` and `package_entitlements.expires_at`
- adds `user_template_library.source`
- adds the `template_prices` and `user_feature_blocks` tables

## Tests

- `composer check`: all suites pass (exit 0), including the new `check-pricing-engine.php` (14 unit assertions).
- `php scripts/check-pricing-engine.php --integration`: 54 assertions on a disposable database:
  - rule cleaning
  - daily, weekly and monthly windows across Malaysia midnight
  - feature expiry before the package expires
  - rule snapshot at grant
  - template free, Coin and standard decisions
  - idempotent Coin purchase and insufficient balance
  - export of bought designs
  - turning features off: enforcement, expiry and unblock
  - manual access: idempotency and reference reuse
  - access explanation
  - version conflicts
- The user management (29), activity log (513) and admin security (104) integration suites still pass.
- The admin release builds (21.60 MB).
- Not run: `check-account-packages.php`, which needs `APP_ENV=development`; the local `.env` is staging.

## UI QA

| Area | Result | Evidence |
| --- | --- | --- |
| Principles and layout | PASS | One primary action per page; editor grouped into basics, price, benefits, with presentation and free claims collapsed; header descriptions not repeated in the page body |
| Typography and copy | PASS | No clipped select options or placeholders in English or Malay at 360, 768, 1024 and 1440px; no wrapped button labels |
| Responsiveness | PASS | No page overflow on the four pricing pages and the profile Packages tab at 360, 390, 768, 1024 and 1440px; tables stack into labelled rows below 992px; the sub-navigation scrolls inside its own strip |
| Navigation and input | PASS | Each page has its own address; Check access keeps `?user=`; profile and Check access link to each other; feature, uses and reset controls stay in sync (a reset needs a limit) |
| States and feedback | PASS | Empty states (no packages, no matches, nothing turned off); errors shown in the sheet; confirmation before turning a feature back on; toasts after saves |
| Accessibility and privacy | PASS | Labelled fields, including hidden labels for each rules-table input; real radios and switches; text contrast at least 4.5:1 in light mode on all four pages; dark mode checked visually |
| Visual and functional | PASS | On local data: package saved unchanged (all fields kept); a daily reset and 7-day rule saved, listed and reverted, with before and after values logged; Classic sold for 5 Coin and set back to Standard; PDF downloads turned off, Check access showed "blocked", then turned back on; manual AI review access (3 a day, 1 day) gave 3 uses with a reset at Malaysia midnight |

Fixed during QA:
- Missing layout styles (three-column grid, switches, rules table, sticky save bar).
- A legacy `.admin-page input` rule turned radios into tall ovals and switches into checkboxes in every admin dialog. This also fixes the radios in the A4 profile dialogs.
- Two-part table cells split apart in stacked rows.
- Disabled selects looked enabled.
- Intro lines that repeated the page header.
- Malay text clipped in reset selects and placeholders.

## Remaining issues

- Scheduling future price changes moves to A6 (promotions and campaigns), alongside sale windows.
- The package grants panel in the user profile still uses the older visual style.
- Template decision labels in "Check access" and feature names come from the server in English only (as elsewhere in admin).
- The QA test account (#210) keeps a 1-day manual AI review grant created during QA; it expires on 2 Dec 2026.

## Manual QA checklist

1. Create a package with AI review limited to 3 uses that reset every day and a 7-day PDF export. Claim or grant it to a test account, use AI review three times, and confirm the fourth attempt shows "Your allowance comes back on …".
2. Set a Premium design to "Sold for Coin" at 5 Coin. As a candidate with no Premium package, apply it, confirm the Coin dialog, then export.
3. Turn off PDF export for a test account for 1 day. The candidate sees "This feature is turned off"; Check access shows the reason; turn it back on.
4. Give a test account unlimited Cover letter for 30 days. It appears under packages as "Manual access: Cover letter".
5. Each change above appears in the activity log with before and after values.

## Next phase

A6 (promotions and campaigns): scheduled price changes, discount codes, campaign windows, announcements to segments.
