# Phase A6: promotions and campaigns

Status: complete. QA was done signed in on the local development server, except the candidate checkout screen (see UI QA). Date: 2026-12-01.

## What changed

**Promotions** (Pricing → Promotions)
- Two kinds:
  - *Codes* that people type at checkout. Codes are not case-sensitive and can be generated randomly.
  - *Automatic offers* that apply on their own and show on package cards.
- Benefits can be combined:
  - a discount: 1–90% off, or a fixed amount in RM
  - bonus Coin
  - extra validity days, for packages that have an expiry
- A discount never takes a price below HitPay's minimum charge (RM 0.30).
- Targeting:
  - all paid packages or chosen ones
  - everyone or a saved segment (from A4)
  - first purchase only
- Timing and limits:
  - start and end time in Malaysia time
  - a total use limit and a per-account limit
  - Limits count paid orders and checkouts that are still open, so an abandoned checkout frees its place when its payment link expires.
- One promotion per order: the code the person entered, otherwise the best automatic offer. The best offer is the lowest price; on a tie, more bonus Coin wins, then more days.
- Results per promotion: paid uses, revenue after refunds, discount given, and checkouts in progress.
- Safeguards:
  - A code that has been used cannot be renamed.
  - The total limit cannot drop below the uses so far.
  - Saving checks the version, so two administrators can't overwrite each other.
  - A segment used by a promotion or campaign cannot be deleted. Otherwise the offer would silently widen to everyone.

**Checkout**
- The server works out the price again inside the checkout transaction, with the promotion row locked so limits can't be overrun. The quoted price must match.
- Each order records:
  - the price before the promotion
  - the discount
  - the promotion used, with a redemption row
- Bonus Coin and extra days are added to the package snapshot that is granted after payment.
- Candidates:
  - see automatic offers on package cards: the original price crossed out, the offer name and the extras
  - can enter a code in the checkout dialog ("Have a code?"), with a clear reason when a code can't be used
- The code check is limited to 20 attempts per 10 minutes per account.

**Scheduled changes** (Pricing → Scheduled changes)
- Change a package price (and optionally its original price), a feature's price rule, or a template's price rule at a set Malaysia time, between one minute and one year ahead.
- Scheduled changes can be cancelled before they run. History shows each change as applied, failed (with the reason) or cancelled.
- Due changes run from the background worker and, cheaply, before any store or pricing read, so a sale starts on time even without cron. Only one runner works at a time.
- A change whose scheduling administrator no longer exists fails instead of running without an owner.

**Campaigns** (the Announcements page, rebuilt)
- An announcement can:
  - target a saved segment; only current members receive it, see it, open it or claim its reward
  - link a promotion; while the promotion is live, its code shows on the banner and in the detail view
- The list shows:
  - who it reaches: the segment and the number of accounts
  - delivered, dismissed and rewarded counts
  - paid uses and revenue of the linked offer
- The editor:
  - has the same sections as the other new pages, plus a dashboard preview
  - publishing needs a confirmation tick
  - new announcements start as drafts
- The old announcements page (`admin-campaigns.js`) has been removed.

**Permissions and logging**
- New permission module *Promotions*, with view and change:
  - Finance: view and change
  - Content and marketing: view only, to link offers
  - Read-only auditor: view only
  - Migration 036 updates the built-in roles.
- Creating or changing a promotion and scheduling a price change ask for a fresh authenticator code.
- Recorded in the activity log:
  - promotion created and changed (before and after)
  - price change scheduled, cancelled, applied (before and after) and failed

## Files

| Area | Files |
| --- | --- |
| Database | `database/migrations/036_promotions.sql`, `database/schema.sql`, `php/src/SchemaReadiness.php` |
| Domain | `php/src/{Promotions,PriceSchedules}.php` (new), `php/src/{PaymentOrders,TokenStore,CampaignService,NotificationService}.php`, `php/src/Admin/UserDirectory.php`, `php/src/Admin/{ActivityCatalogue,PermissionRegistry,RoleService}.php`, `php/src/AdminAccess.php` |
| HTTP | `php/src/Actions/AdminPromotionActions.php` (new), `php/src/Actions/{PaymentActions,CommerceActions,AdminPricingActions}.php`, `php/src/Application.php`, `php/src/AdminRoutes.php` |
| Admin UI | `public/js/admin-promotions.js` (new), `public/js/admin.js`, `public/js/admin-control-centre.js`, `public/js/admin-campaigns.js` (removed), `php/src/Navigation.php`, `php/views/admin.html`, `public/admin-ui/kerjayaku-components.css`, `php/src/InterfaceText.php` |
| Candidate UI | `public/js/{store,commerce-ui,campaigns,api}.js`, `public/css/k-store.css` |
| Checks | `scripts/check-promotions.php` (new), `composer.json`, `scripts/build-release.php`, `scripts/check-release-templates.php` |

## Routes

| Route | Access |
| --- | --- |
| `GET /api/admin/promotions?page=&kind=` | `promotions.view` |
| `POST /api/admin/promotions`, `PUT /api/admin/promotions/{id}` | `promotions.view` + `promotions.manage`, fresh code |
| `GET /api/admin/price-schedules` | `pricing.view` |
| `POST /api/admin/price-schedules`, `POST /api/admin/price-schedules/{id}/cancel` | `pricing.view` + `pricing.manage`; creating needs a fresh code |
| `POST /api/store/promotions/quote` | signed-in candidate, rate limited |
| `POST /api/store/checkout` | now accepts `promotionCode` |

Pages: `/admin/promotions`, `/admin/schedules`, `/admin/campaigns`.

## Migration

`036_promotions.sql` makes these changes. All are additive. It has been applied locally and **must be run on deploy**.
- adds the `promotions`, `promotion_redemptions` and `price_schedules` tables
- adds `promotion_id`, `list_price_minor` and `discount_minor` to `payment_orders`
- adds `segment_id` and `promotion_id` to `campaigns`
- updates the capabilities of the built-in roles

## Tests

- `composer check` passes (exit 0), including the new `check-promotions.php` (12 unit assertions).
- `php scripts/check-promotions.php --integration`: 61 assertions on a disposable database.
  - It runs real checkout reservations and payment confirmations through a fake payment provider.
  - Covered:
    - validation and unique codes
    - draft codes being hidden
    - package targeting and best-offer selection
    - package cards not exposing limits
    - price mismatch refused
    - order and redemption records
    - per-account and total limits, including an expired checkout freeing its place
    - bonus Coin and extra days granted after payment
    - results
    - first purchase only, segments, and blocking segment deletion
    - locked codes, limit floor, version conflict, pausing, before/after log
    - scheduled package and feature changes, cancellation, a failure when the administrator is missing, nothing running early
    - campaign segment visibility, claims and the linked code
- `check-hitpay.php` passes (46 assertions, real HTTP checkout flow) when given a development configuration via `REGEN_HTTP_FIXTURE_CONFIG`. The local `.env` is set to staging.
- Pricing engine (54), user management (29), activity log (531) and admin security (104) integration suites still pass.
- The admin release builds (21.62 MB).
- Two older HTTP suites fail. The causes are unrelated to this phase and were not re-run on the previous commit to confirm:
  - `check-commercial-packages` drops `package_grants`, which a `payment_orders` foreign key from before this phase blocks.
  - `check-account-packages` signs in a delegated administrator without the two-factor step that A2 made mandatory.

## UI QA

| Area | Result | Evidence |
| --- | --- | --- |
| Principles and layout | PASS | One primary action per page; editors grouped into basics, benefit, who, timing and status; a live price example; dashboard preview for announcements |
| Typography and copy | PASS | No clipped options or placeholders, and no wrapped buttons, in English or Malay at 360, 768, 1024 and 1440px; consistent "announcement" wording |
| Responsiveness | PASS | No page or sheet overflow on the three pages at 360–1440px; tables stack below 992px |
| Navigation and input | PASS | Each page has its own address under Pricing; kind filter; package scope, discount type and rule fields show only when relevant |
| States and feedback | PASS | Empty states; duplicate and empty code errors shown in the sheet; step-up prompt before saving; cancel confirmation; toasts |
| Accessibility and privacy | PASS | Labelled fields, real radios and switches; text contrast at least 4.5:1 in light mode on all three pages; candidates never see limits, segments or other accounts' use |
| Visual and functional | PASS (admin) / UNVERIFIED (candidate) | Admin, on local data: created code QATEST10 after your authenticator code, paused it, scheduled a package price change and cancelled it. Candidate cards, the checkout code field and banner codes were not seen in a browser: no candidate test sign-in was available. They are covered by the integration and HitPay suites. |

Fixed during QA:
- The campaigns list made the whole page scroll sideways at 1024px: screen-reader header text escaped its scroll area, and date ranges stayed on one line.
- The dashboard preview had blank icons, because the candidate icon set isn't loaded in administration.
- Mixed "campaign" and "announcement" wording.

## Remaining issues

- One promotion per order. Codes and automatic offers do not stack.
- Promotions apply to paid package checkout only. Coin prices for features and templates are not discounted (use scheduled changes for Coin sales).
- Signed-out visitors on the landing page don't see automatic offers; they appear after sign-in.
- Campaign segment membership is checked when the account opens the app. People who join a segment later receive the announcement then.
- Local data from QA: the code QATEST10 (paused) and a cancelled scheduled change remain in the local database.

## Manual QA checklist

1. Sign in as a test candidate. Create an automatic offer (RM 2 off, +3 Coin) for one package. The store card shows the crossed-out price and the offer name. Pay in HitPay sandbox: the grant includes the bonus Coin.
2. Create a code with a total limit of 1. Start checkout with it in one browser and abandon it. A second account sees "fully used" until the link expires (15 minutes).
3. Schedule a package price change two minutes ahead and wait. The store shows the new price, and the activity log shows before and after.
4. Create an announcement for a segment with a linked code. A member sees the banner with "Use code …"; a non-member does not.

## Next phase

A7 (email): template editor (BM/EN, preview, variables, test send), broadcasts to segments with step-up, delivery log.
