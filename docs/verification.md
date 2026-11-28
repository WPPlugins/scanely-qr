# Scanely WordPress 1.0.0 — verification record

## WordPress.org baseline — 2026-10-12

The owner confirmed that all previous installations were internal/test only. The current complete plugin starts at 1.0.0 for WordPress.org, including the guided setup, usage refresh, consent improvements and directory-review fixes. Earlier version numbers below identify historical test milestones; they are not prior WordPress.org releases. No feature, data model or API contract is rolled back.

The records below retain their original test dates and scope; they do not claim a new full end-to-end run for the numbering change.

## Historical test build 1.1.1 — regression coverage

- JavaScript tests cover immediate shared usage refresh, a usable preview during refresh, failed-refresh recovery without duplicate creation, and static QR independence.
- Consent tests cover reopening a refusal, withdrawal/reallow without duplicate visits, failed requests, an in-flight response after withdrawal, persisted choices and CMP authority.
- PHP integration checks cover refusing to attach an older purchase-attribution cookie after withdrawal.
- Passed: 24 JavaScript tests, 33 general integration checks, 17 onboarding checks and 32 native WooCommerce checks.
- Real local browser/API: a new dynamic QR updates the displayed allowance from 1/3 to 2/3 without reloading, with its saved preview retained. A verified guest can reopen a refusal, grant, withdraw and reallow; the database contains one visit for that page. A final refusal persists after reload. No browser console errors.
- Environment: WordPress 7.1, WooCommerce 11.1, PHP 8.4.4, SQLite/HPOS and the isolated local Scanely API. Production records were not changed during this patch regression run.

## Guided setup and launch pages — 2026-09-14

- 17 onboarding PHP checks cover progress, permission checks, an optional account, a real saved static QR, retained pending dynamic drafts, retry identity, truthful completion and preservation of unrelated WooCommerce settings. The optional PDF adapter can be inactive while native setup saves.
- 13 native connection checks include a return to `scanely-qr-start`. Existing native WooCommerce checks still pass (32), as do all 14 JavaScript export/consent checks.
- A separate run with WooCommerce skipped confirms the order setup path is rejected server-side.
- Local browser: connected account allowances render; static QR creation reaches the actual saved-pattern preview; WooCommerce setup saves with WP Overnight inactive, offers order-specific preview links, and completes into WooCommerce settings.
- Mobile landing page and onboarding show no horizontal overflow at the 390px breakpoint. Screenshot switching changes the selected image.
- Typecheck passes for the public plugin page and the dedicated installation guide. Real demo screenshots, original vector banner sources and directory assets are maintained outside the installable package under `promotion/`.
- The target HTTPS/PHP/MySQL store journey and physical printing remain deferred at the user's request (stage 2).

## Historical 1.0.0 baseline verification

The complete current plugin is the first public 1.0.0 baseline. Earlier 2.x numbers were internal development milestones. This numbering change keeps the existing features, stored data and connection contracts.

The historical checks below describe the environments and scope at each milestone; they are not a claim that every scenario was rerun for the version change. The companion API and migrations 0030–0032 were subsequently deployed to scanely.io on 14 September 2026. A complete target-store HTTPS/PHP/MySQL journey and physical printing remain staging checks.

## Public baseline checks — 2026-09-14

- Plugin header/constant, README stable tag, npm root metadata and Gutenberg block all report 1.0.0. Local WordPress reports 1.0.0 through WP-CLI; PHP syntax validation passes.
- The installable package retains all 88 paths from the last internal package. PHP and browser runtime files are byte-for-byte unchanged except the main plugin and block version metadata; only README and integration/verification documentation also differ.
- Package naming is derived from the plugin header. The builder checks all first-party version fields and rejects a deliberately mismatched block version before writing an archive.
- The initial public changelog describes the complete feature set. No database migration is introduced by the numbering change.

## Internal native WooCommerce milestone — 2026-09-14

- Companion migration 0032 follows 0030/0031. Existing Commerce events survive the constraint upgrade; new placement events retain foreign-key cascade and quota deduplication. No production deployment.
- 453 SaaS tests passed, plus typecheck and Cloudflare production build.
- 32 native PHP integration checks passed with actual WooCommerce, including a run with WP Overnight skipped. Existing 29 Commerce, 31 general integration and 12 connection checks pass. Fourteen JavaScript export/consent tests pass.
- Native checks cover legacy switch migration, separate Thank You/My Account placement, HPOS/classic bulk hooks, 100-order limit, nonce/batch/user binding, missing orders, manager read-only preview, guest/account authorization, simple/variation reorder, current prices, existing cart, unavailable stock, fully refunded quantities, sold-individually restrictions, third-party cart validation and repeat-request deduplication. Reviews and help respect settings and validated URLs.
- Real HTTP checks: guest verification → native cart redirect with persistent contents; invalid nonce rejected; repeated POST does not duplicate quantities. Native email, confirmation, account, customer and SVG print pages return correctly with privacy headers. Email preview calls no send method. Anonymous/invalid-nonce print access is rejected.
- Browser: Commerce controls, print studio and PDF download verified with a completed demo order. Native customer page exposes Buy again, review and product details, with manager reorder disabled. Local report recorded a package-insert visit separately from the invoice visit: 2 tracked orders / 500, 2 consented visits.
- Native PDFs: 4 x 6 in insert and 11-order batches on Letter/A4 have correct page counts and contain vector QR paths and embedded fonts. Rendered 24 QR patterns across all six pages independently decoded to the exact distinct order URLs; representative full pages visually inspected.
- Tested on WordPress 7.1, WooCommerce 11.1, PHP 8.4.4, SQLite and HPOS. PHP 7.4/MySQL, every third-party product extension and physical printing still need target-store staging checks. No real email, payment or production order was sent.

## Internal order analytics milestone — 2026-09-13

- Companion Scanely migration 0031 (after 0030) and backend/UI are required. No production deployment performed.
- Scanely: 452 tests passed against real SQLite, including final-slot competition, shared allowance, UTC reset, deduplicated reconnection/retry, plan entitlements, site/workspace isolation, payload privacy, event expiry and request throttling. Typecheck and Cloudflare production build passed (180 prerendered routes).
- WooCommerce: 29 new integration checks passed with HPOS enabled, PHP 8.4.4, WordPress 7.1, WooCommerce 11.1, SQLite and the actual WP Overnight plugin. No MySQL/PHP 7.4 or physical printer run in this phase.
- 13 JavaScript checks pass, including waiting for consent, remembering denial and retrying with a stable event reference. Existing 31 integration and 12 connection checks still pass.
- Actual invoice and packing-slip PDFs rendered and visually inspected; both embedded QR patterns independently decoded to the correct order/placement URL. Preview left invoice number unset and did not enroll the order. PDF/email rendering performed no HTTP calls.
- Guest HTTP flow: no details before verification, wrong email rejected, correct email yields signed private session, invalid token returns 404, no-store/no-referrer headers, consent required before AJAX visit, retry accepted without a duplicate event.
- Real isolated integration: local WP queued a document and consented visit; local Scanely showed 1/500 tracked orders, 1 invoice visit and 1 visited order. No mocked responses in this end-to-end check. No real email or payment sent.
- Deterministic failure checks: outages retain queue, quota leaves order access working, lost responses deduplicate, prior-workspace queue is not sent to a new workspace, disconnect pauses collection. Compromised links and guest sessions can be invalidated.

## Internal native connection milestone — 2026-09-13

- Companion Scanely backend/UI and migration `0030_wordpress_connections.sql` are required before releasing this plugin.
- Scanely tests exercise actual SQLite queries for scoped Free authorization, S256 proof validation, single-use exchange, cancellation/expiry, token revocation, route restrictions, shared limits across two sites plus the app, plan gates, and correct workspace selection when opening analytics.
- Stripe is mocked in billing tests. Success/cancel and portal returns preserve the WordPress ticket; a browser success parameter does not grant a plan. Existing paid customers use their current subscription; Lifetime tier changes use support. No real checkout or payment was performed.
- 12 additional WordPress connection checks exercise callback state, administrator binding, encrypted token storage, quota refresh, existing-code association and upgrade return. The previous 31 integration checks and 10 export tests pass.
- End-to-end local browser: unsaved static QR → native connect → local email sign-up → approve Personal workspace → return with the name, destination and caption preserved → dynamic save → 1/3 shared quota.
- A real request to the local QR redirect recorded a scan. WordPress Refresh status and the local Scanely code list both showed 1 scan. No production scan was generated.
- Opening plans and returning preserved an unsaved name change and the same local QR ID.
- Local WordPress points to the isolated Scanely app on port 3005, not the earlier simulated API. The local app has no mail/payment credentials. Local setup files and test databases are excluded from the ZIP.

## Internal QR editor and exports milestone — 2026-09-13

Environment: isolated WordPress 7.1, WooCommerce 11.1.0, PHP 8.4.4, SQLite integration. The PHP dependency lock targets 7.4, but this run did not execute a PHP 7.4 interpreter or MySQL server.

- 31 integration assertions passed with HPOS enabled and with legacy order storage.
- Dynamic creation/update, stable short links, lost-response recovery, workspace boundaries, external-edit conflict detection, abandoned-lock recovery, encrypted keys and actual Lifetime Business identifier.
- Daily/overnight schedule boundaries, overlap rejection, invalid timezone/URL and unpublished content.
- Bulk query exercised with 505 matching records, including the last page beyond the old 500-record cutoff.
- Paid/unpaid orders, repeat status hooks, payload privacy, signed attribution, currency precision, registered-customer/guest email behavior.
- 10 JavaScript export tests: actual browser QR bundle, 256/512/1024/2048 PNG dimensions, decoding to the exact URL, alpha, vector SVG, dynamic short links and PDF font embedding.
- PDF render and independent QR decode for US Letter and card; Polish text extraction checked. A4 PDF generated.
- Browser checks: library, editing/saving, PNG, print card PDF, PDF selection from Media Library, bulk selection and ZIP download, simulated account connection and daily schedule save.
- Native consent prompt, grant, privacy control and withdrawal were exercised in the browser; attribution tokens were removed from the visible URL.
- Responsive editor checked at a 390px viewport: no horizontal overflow.
- Gutenberg block and inspector were verified in Google Chrome. The in-app browser did not render WordPress's blob-backed editor iframe, so Chrome was used for this check.
- No JavaScript errors recorded on plugin admin screens. WordPress/WooCommerce development warnings were separate from plugin assertions.

Scanely API responses were simulated against the current application's endpoint/payload contracts. No production account key, real payment or live customer email was used. The local API fixture and local database are excluded from the ZIP.

Before distributing broadly, run the ZIP on the target staging site's PHP/MySQL configuration and connect an actual Business/Lifetime Business account to verify network access and account limits. No backend changes or automatic production deployment are part of this release.
