# Public experience redesign: report and owner decisions

Scope: landing page, shared public header and footer, template gallery, privacy policy, Terms of Use (new), resume guide, 404, maintenance and the sign-in and sign-up footer. The authenticated workspace and admin are unchanged.

## What changed

| Area | Change |
| --- | --- |
| Design layer | `public/css/premium.css` (`kx-` classes, scoped so the workspace is untouched) and `public/css/public-footer.css`. Brand palette only: paper neutrals, crimson, gold, wine stage. EB Garamond display serif plus Inter. Light and dark themes. |
| Landing | Same six sections (hero, Meet Mochi, features, packages, FAQ, footer). New view `php/views/landing.html`, motion in `public/js/landing-story.js`. |
| Hero | Built in HTML and CSS: a resume that assembles beside a Mochi suggestion card. Plays once (about 4.5 s), then rests. Finished state is the static fallback (no JavaScript, reduced motion). |
| Meet Mochi | Scripted sample chat using the real Mochi art and avatar canvas. Plays once on scroll. |
| Features | Five distinct compositions: Resume Studio (scroll-scrubbed build, reverses on scroll up), Cover Letter (experience and role chips become a letter), Assist Me / Refine Me (accessible tabs), Templates (real catalogue previews, server-rendered), K-Progress (real product screenshot). |
| Packages | Same live data (`/site/pricing.json`) and renderer, restyled on solid surfaces. "Start with what's available to you. Upgrade when you want more." Nothing hard-coded. |
| FAQ | Accessible exclusive accordion, 11 answers, support email block. |
| Footer | Shared by every public page: Instagram, Threads, support email, product, legal and cookie links, legal name and registration number. |
| Template gallery | Larger previews, tier filter, search, live count, empty state, per-design "good for" text (English), JSON-LD ItemList and BreadcrumbList. |
| Legal | Privacy policy restyled (content unchanged). New `/terms` page (draft, see below). Resume guide uses the same legal layout. |
| 404 | Branded, Mochi, recovery links, HTTP 404, `noindex`. |
| Maintenance | Already returned 503 with `Retry-After: 30`; added Mochi. |
| SEO | New title and description, `WebApplication` and `Organization` JSON-LD (offers come from live packages), reciprocal hreflang on landing, gallery, privacy and terms, sitemap with `xhtml:link` alternates, `sameAs` social profiles. |

## Verified

- `composer check`: all suites pass. Assertions in `scripts/check-site.php` were updated to the new structure; the CSS budget moved from 65 KB to 85 KB (about 18 KB gzipped; the bundle is 81 KB) and the "no font preload" rule became "only the display serif".
- `node scripts/check-pwa.mjs` passes. Service worker shell and cache version updated.
- Production-mode probe (real `.env` untouched): robots allows the site and disallows private routes, sitemap lists indexable pages with alternates, landing has one `h1`, canonical, hreflang, valid JSON-LD (Organization, WebSite, WebApplication with 2 offers, WebPage).
- Rendered in the in-app browser at 360, 390, 768, 834, 1024 and 1440 px, light and dark, English and Bahasa Melayu: no horizontal overflow, no wrapped button labels (text-range scan), header fits in the 761–980 px tablet range, hero, Mochi, features, packages, FAQ, footer, gallery, terms and 404 inspected.
- Tabs (click and arrow keys) and exclusive accordion exercised by script.

## Not verified (UI acceptance stays pending for these)

- Maintenance page visually (it redirects when maintenance is off; enabling it is an admin action, so it was not toggled).
- Playwright or screen-reader runs, formal contrast measurement, `prefers-reduced-motion` emulation (the CSS and script paths exist but were not exercised in a browser).
- Core Web Vitals (LCP, INP, CLS) were not measured. The hero uses no large images and the headline font is preloaded; lab numbers still need a Lighthouse or PageSpeed run on the deployed site.
- Local database holds test packages ("Starter : Test 1", "testt"). The Student, Graduate and Professionals names will appear from production data; layout with three cards was not seen.
- Search engines: nothing here guarantees indexing or ranking.

## Owner decisions and legal review (required before release)

1. **Terms of Use is a draft.** `Brand::LEGAL_REVIEWED` is `false`: the page shows a "Draft for review" notice, is `noindex` and stays out of the sitemap. Set it to `true` only after Zeeke Software Solution and qualified counsel approve. Confirm: eligibility and age wording, refund and cancellation policy (current text only says support reviews requests), governing law and courts, liability limits, suspension rules, effective date.
2. **Privacy policy content was not rewritten.** It already matches the system (OpenAI, HitPay, Google, email and realtime providers, 23-hour Mochi chat, deletion). Items for counsel: named retention periods (the policy says "while needed"), PDPA 2010 as amended in 2024 (data protection officer, breach notification, cross-border transfer basis, rights to portability), cookie and analytics wording, whether any non-Malaysian regime (for example GDPR) applies to the intended audience, minimum age.
3. **Legal business name.** The code uses "Zeeke Software Solution" (`Brand::COMPANY`, registration AS0482253-X). The brief says "Solutions". Confirm which is registered.
4. **Registration page** links the Terms of Use and Privacy policy but has no "I agree" checkbox, to avoid binding users to an unapproved draft. Add consent capture (and the server check) after approval.
5. **Social links.** Instagram link was shortened to `https://www.instagram.com/kerjayaku.my` (tracking parameter removed). Threads icon is a generic line "@" glyph, not the Threads logo; replace with the licensed logo if wanted.
6. **Bahasa Melayu copy** was written for Malaysian usage but needs a native reviewer (for example "Cita-cita besar. Permohonan lebih mantap.").
7. **Locale URLs** still use `?lang=ms` with reciprocal hreflang. Path-based `/ms/` URLs are a larger routing change and were not made.
8. **Social preview images** (`social-preview*.png`) are unchanged. Refresh them to match the new hero.
9. **Free access wording** only says account creation is free (as the product already states). Package access and claims come from the database.

## Rollback

Everything is additive except the rewritten views. `git revert` of the redesign commit restores the previous landing, footer, gallery, 404 and privacy views; `premium.css` and the new JS files can stay unreferenced.

## Second pass (Mochi-led landing, sign-in and sign-up)

Feedback: too much copy, hero led with templates, "sample content" labels, uneven package cards, weak sign-in and sign-up stage. Changes:

- **Hero is Mochi.** A live 3D Mochi (the existing WebGL avatar, so it is sharp at any size) stands in front of a laptop and a phone cropped from your updated mockups. It cycles short local-voice lines ("Jom siapkan resume!"), reacts when tapped or hovered, and the whole stage parallaxes on scroll.
- **Meet Mochi is one pinned scene.** Scrolling scrubs three steps (talk, Mochi writes it up, you approve) while the phone changes and a small live Mochi reacts. It reverses when you scroll up. With reduced motion or no JavaScript it reads as a plain three-step list.
- **Features are image-first tiles**, one short headline each: Resume Studio zooms into the Appearance panel as you scroll, Cover Letter shows two phones moving apart, Assist Me and Refine Me stay as an animated tab demo, templates come from the live catalogue, K-Progress shows laptop and phone. All "sample content" labels are gone.
- **Packages:** same live data, restyled as dark glass cards on the landing stage. Cards in a row are equal height with the button pinned to the bottom (580 px each in the local check).
- **Closing band** with the horizon glow above the footer; FAQ is unchanged in content.
- **Mockups** are cut out of their flat backdrop with `scripts` logic kept outside the repo (output in `public/img/stage/`, 14 WebP files, about 750 KB total, lazy-loaded except the hero laptop). The "MacBook Air" lettering is painted out of every laptop image. Source PNGs in `assets/mockups` are untouched.
- **Sign-in and sign-up:** the stage is now a live Mochi under a spotlight with a phone rising behind it. Mochi still reacts to typing, errors and success through the existing form moods. On tablets and phones the stage becomes a compact greeting strip above the form. Page titles use the display serif.
- Copy is shorter and mixes in local phrases on purpose ("Manglish pun boleh", "Santai je"). The Bahasa Melayu versions use natural Malaysian wording. Native review is still advised.

Verified in the browser pane: 390 px hero, pinned story, letter tile, sign-in and sign-up strip; 1280 and 1440 px hero, story, tiles, packages, sign-up stage; no horizontal overflow at 390 px. `composer check` passes. Not verified: tablet widths for the new tiles and auth stage after this pass, Core Web Vitals, and the maintenance page.

## Third pass: one system for the whole public site

The earlier passes used a cream paper palette, an editorial serif and many overlapping layers, which did not match the signed-in app and felt unplanned. This pass replaces them.

- **Same tokens as the app.** Public pages now run on `k-tokens.css` (Inter, neutral canvas, crimson action, the wine rail colour, 10px controls). The header, hero, packages, closing band and footer use the rail colour in both themes, as the app sidebar does. `public/css/public.css` (class prefix `pub-`) replaces `premium.css`, `landing-stage.css` and the old footer sheet.
- **One header and one footer** (`php/views/public-header.html`, `public-footer.html`) on the landing, guide, templates, privacy, terms and 404 pages. `public-nav.js` runs the mobile menu everywhere.
- **Landing, Apple-style.** Hero is just "Meet Mochi." with the live 3D Mochi on a spotlight and rings. Next is one pinned scene: the phone mockup changes as you scroll through three steps. Then five equal tiles (Resume Studio, Cover Letter, Assist Me / Refine Me, templates, K-Progress), each with one headline and one clear device image, rising into place on scroll. Packages, FAQ and a closing band follow. No overlapping layers, no cropped or faded mockups.
- **Mockups** are the unmodified screens from your files, cut out cleanly, with the laptop model name removed. Each appears at a size where its UI is legible.
- **Sign-in and sign-up** reuse the hero scene (Mochi, spotlight, rings, one speech bubble) and keep the existing form-driven moods. On phones and tablets it becomes a compact strip above the form.
- **Maintenance and 404** use the same frame. The maintenance page keeps its 503 and Retry-After behaviour.
- Migration `041_kerjayaku_maintenance_message.sql` replaces the old "ReGen" default maintenance message only when it is still untouched. Apply it with the other pending migrations.

Verified in the browser pane: landing at 390, 834, 1440 and 1920 px (hero, pinned story, tiles, packages, footer), Bahasa Melayu hero and tiles at 834 px, sign-in at 1440 and 390 px, 404 and the maintenance markup, privacy and template gallery at 1440 px. No horizontal overflow at 390, 834 or 1920 px. `composer check` passes. Still not verified: Core Web Vitals, screen-reader and keyboard passes after this rewrite, and dark theme on the new tiles.

## Fourth pass: Kerjayaku first

Feedback: the page promoted Mochi and hid the system. The order is now hero (the product, for Malaysian interns, fresh grads and working professionals), Meet Mochi (premium), AI assistant (Assist Me and Refine Me), K-Progress, resume and cover letter design, Resume Studio, Cover Letter Studio, packages, FAQ, footer.

- **Hero:** "Build your resume. Jom mohon." plus one honest line about who it is for. A stage selector (Intern, Fresh grad, Working pro) rewrites the sample resume next to it. An Assist Me suggestion and a progress ring sit beside the document. All built in HTML, no screenshots.
- **Mockups only where they help:** Mochi's phone scene and the Resume Studio laptop. The AI, K-Progress, design and cover letter sections are animated interface built in HTML. The design section is interactive: template, colour and typeface change the sample resume immediately.
- **Motion:** sections rise in on scroll, the progress ring and checklist play when visible, the laptop scales up as you reach it, the letter writes itself, and the Mochi phone scene stays pinned through three steps.
- **SEO:** one h1 with the product and audience, one h2 per function, a keyword-led meta description, `WebApplication` with a real feature list and audience, `FAQPage` generated from the on-page FAQ, hreflang unchanged. Production-mode probe shows valid JSON-LD and no unresolved placeholders.
- **No overclaiming:** no statistics, no testimonials, no "free" beyond account creation, PDF export is tied to packages, Mochi is labelled premium. Local voice ("Jom mohon", "Cerita je", "Santai je") appears in headings, Mochi's lines and Bahasa Melayu copy.
- CSS budget moved to 95 KB (19 KB gzipped).

## Fifth pass: a career platform, not only a resume builder

Feedback: the hero must not sell only a resume builder, templates should not lead, Resume Studio and Cover Letter Studio should, the page should be shorter, and sign-in and sign-up needed a new scene.

- **Hero:** "Your next move. Jom mula." with "Career tools for Malaysian interns, fresh graduates and working professionals." and a line that more tools are on the way. Under it, one workspace window cycles by itself through the real app screens (Resume Studio, Cover Letter Studio, K-Progress, Mochi) with progress on each tab. It pauses on hover, focus or touch, has a pause button, swipes on phones, runs only while visible and does not autoplay with reduced motion. It rises into place on load and a live Mochi reacts to each screen.
- **Same product before and after sign-in:** the window uses the app's own screens and tokens. Sign-in and sign-up now reuse the same window, with the tagline and Mochi, instead of a separate illustration.
- **Shorter page:** hero, Meet Mochi (premium, light section with a wine stage card), one product grid (Resume Studio and Cover Letter Studio largest, then AI writing, K-Progress, design options, Bahasa Melayu or English, and a "more on the way" tile), packages, FAQ, footer. The grid becomes a swipeable row on phones. Templates are one link inside the Resume Studio tile, and the gallery page keeps the full browse.
- **SEO and international:** title "Career Tools for Malaysia: Resume Builder, Cover Letter Maker & AI Help", description for Malaysia in English and Bahasa Melayu, one h1, one h2 per section, FAQPage and WebApplication data, hreflang for en, en-MY, ms-MY and x-default. Guide, template and legal page headers use the same mist as the hero.
- Not claimed: availability outside Malaysia, ratings, customer numbers, timelines for the new tools.

Verified in the browser pane: landing at 390, 1024 (dark) and 1440 px, sign-in at 1440 px, carousel cycling, grid reveals and swipe row, colour and typeface demo. Not re-verified after this pass: register page, tablet 834 px, Bahasa Melayu landing visuals, packages and footer.

## Sixth pass (landing v6)
- Hero: one phone mockup with three floating UI chips and the live Mochi; pointer tilt on desktop, stacked and centred on phones.
- Meet Mochi: premium badge removed; the static mockup is replaced by a self-playing chat (type, think, reply, review card) that pauses off-screen and shows the final state without JS or with reduced motion.
- Product grid: unchanged on desktop; on phones it swipes with phone-screen mockups at full tile size.
- Packages: static heading, no helper line under the cards.
- Sign-in and sign-up: phone carousel (auth-carousel) with captions, dots, pause, swipe and keyboard; workspace window (wk) retired.
- Header: frosted, transparent over the hero until scrolled. Footer: email and social links sit under the logo.
- Sticky "Start free" bar on phones after the hero (hidden near packages and footer).
- Verified: composer check passes; rendered at 390 (landing, register) and 1440 (landing). Auth desktop layout verified by geometry only (browser pane too narrow for a screenshot); tablet 761-980px and light theme still need a manual pass.

## Seventh pass (mobile quality)
Audited the landing at 360/390/834 (BM, light and dark) section by section and reworked phones:
- Hero: shorter copy, full-width primary and outlined secondary buttons, phone cropped at the bottom edge with two small chips and Mochi; no looping animation or blur on phones.
- Meet Mochi: left-aligned copy with full-width buttons; compact card with Mochi above a fixed-height chat that stacks from the bottom, nods when it replies, fades before it loops, and keeps the typed text in view.
- Product grid: six equal-height tiles, a real button for each main link, dot indicator that also jumps to a tile; "More on the way" tile hidden on phones.
- Packages: dot indicator replaces the numbered arrow boxes; no native scrollbar; cards peek at the edge.
- FAQ: questions first, help card with real buttons after them. Closing band stacks. Sticky bar hides over packages, closing band and footer.
- Sign-in and sign-up: desktop illustration is now a compact 460px card (was the full column height).
Not covered: real devices, iOS Safari address-bar behaviour, landscape phones.
