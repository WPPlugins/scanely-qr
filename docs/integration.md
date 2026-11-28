# Scanely WordPress 1.0.0

## Guided setup

`Scanely > Get started` is also linked from the installed plugins list and a dismissible library card. It never redirects unrelated WordPress screens. Site-level progress lives in `scanely_qr_onboarding`; only administrators may change it, and order configuration additionally requires WooCommerce management permission.

The native connection return allowlist includes setup. The optional local path creates real static QR codes without an account. A pending dynamic save keeps its local ID, so retries reuse the normal library recovery path. Completion requires a successfully saved QR or explicitly saved order configuration. A store without orders can finish configuration and preview later.

Order setup patches only its four placement/analytics switches (the analytics switch sits in a collapsed Advanced block, open once it is on); appearance, invoice integration, customer actions and email types are retained. Dependency validation applies to the fields being configured. An inactive optional PDF integration cannot block native WooCommerce setup. Full Commerce settings still validate every integration. Existing browser drafts retain other unsaved changes and receive the switches just saved in onboarding.

The setup option is removed by the existing uninstall cleanup. It records setup progress only, not anonymous install telemetry. Public installation instructions are at https://scanely.io/docs/wordpress.

## Content and API model

Private `scanely_qr` posts hold `_scanely_data`. Source fields (`source`, `sourceId`, `url`) are separate from `mode` (`static`, `dynamic`). WordPress PDFs use their existing attachment URL; no Scanely hosted-file entitlement is needed.

A saved dynamic QR stores its remote ID, short URL, account/workspace scope and a unique campaign tag (`wp-{site UUID}-{local ID}`). The tag recovers an already-created QR after a lost POST response. A fresh create is delayed for 90 seconds after an uncertain attempt. Per-record locks expire after 180 seconds; updates retain the remote ID. A remote snapshot detects destination/schedule/status conflicts. Recovery must use the same local draft.

A native connection works with every Scanely plan. It starts a 15-minute server-side request with a random state and S256 challenge, sends the administrator to Scanely sign-up/sign-in, and requires explicit authorization of the site and workspace. WordPress binds the callback to the initiating administrator, validates state, and exchanges the verifier server-to-server once. The token is encrypted with AES-256-GCM under the WordPress auth salts. Scanely stores only its hash. Tokens cannot access billing, user settings, API-key management, admin routes or QR deletion. Workspace cookies/headers cannot override the approved workspace.

Legacy Business/Lifetime Business API keys still work. Native connections do not grant public developer API access to Free plans. Schedules and purchase attribution follow the shared Pro/Lifetime entitlements. WordPress PDFs remain on WordPress hosting; they do not grant Scanely hosted-file storage.

The app is the source of truth for shared quotas and statistics. The plugin fetches current account usage and links to full analytics. An existing URL code can be attached locally without a remote POST. Other QR content types, Smart Routing/A/B and one-time schedules are managed in Scanely. Existing campaign tags are retained when attaching a code.

Editor drafts are kept in browser session storage for up to two hours when leaving for connection or plans. This includes the selected WordPress content, destination, appearance and schedule. A plan-selection request is bound to the connected account and original return address; both successful and canceled checkouts return through Scanely to the same WordPress editor. Payment confirmation remains authoritative; a browser success parameter never upgrades a plan. Existing lifetime license changes use support, avoiding a second full-price license purchase.

**Backend requirements:** plugin 1.0.0 uses Scanely migrations `0030_wordpress_connections.sql`, `0031_woocommerce_order_analytics.sql` and `0032_native_commerce_surfaces.sql`, plus the corresponding backend/UI. These are already deployed on scanely.io. A separate installation must apply them in order before distributing the plugin. The 1.0.0 public baseline replaces internal development version numbers without changing stored data or API contracts. Production site connections require HTTPS. HTTP loopback is accepted only when the Scanely server itself is running locally.

Authorization design references: [S256 proof exchange](https://www.rfc-editor.org/rfc/rfc7636), [WordPress safe redirects](https://developer.wordpress.org/reference/functions/wp_safe_redirect/).

## Consent integration

With WordPress Consent API, the `statistics` category is authoritative. The plugin listens for `wp_listen_for_consent_change` and checks consent again when attaching attribution to an order.

For another CMP, call these after its actual choice:

```js
await window.ScanelyConsent?.grant();
await window.ScanelyConsent?.revoke();
```

A server-side CMP may override consent using:

```php
add_filter('scanely_qr_tracking_consent', function ($allowed) {
    return your_cmp_statistics_consent();
});
```

The native prompt is only used without WordPress Consent API. No attribution cookie is written until consent. `sc_ref` is removed from the visible URL and kept in memory while awaiting the choice. `scanely_attribution` is signed, HttpOnly, SameSite=Lax and Secure on HTTPS; its lifetime is at most 30 days. A separate `scanely_consent` cookie remembers the native preference. Do not add a second Scanely purchase script to the same checkout.

The purchase handler uses WC order CRUD, not direct order-table access. Classic and Store API checkout hooks capture consented attribution; paid processing/completed/payment events trigger dispatch. Stable event IDs and Scanely's INSERT OR IGNORE deduplicate retries. Network/429/5xx failures retry up to five total attempts through WP-Cron. A functioning cron runner is required for delayed retries. `_scanely_sent`, `_scanely_attempts` and `_scanely_error` on the order support diagnostics. Amounts are gross paid order totals; refunds are not reconciled.

## WooCommerce order documents and analytics

Enable placements in Scanely > WooCommerce. The WP Overnight adapter uses `wpo_wcpdf_after_order_details` for invoice and packing-slip PDFs; custom templates must include that hook. Customer email types are explicitly selected. All images are generated locally; PDF embeds PNG data, email loads a signed local image with a clickable link as fallback. Rendering makes no synchronous Scanely request. PHP GD is required for PNG.

The store-local signed URL identifies an order and placement, with a per-order revocation version and HMAC using WordPress salts. Registered orders require the exact customer account; guests verify billing email, with an 8-failure/15-minute order+IP gate, then receive an HttpOnly 30-minute proof cookie. No order details appear before verification. Responses are private/no-store/noindex with no-referrer. Store managers can preview. Replace order links invalidates printed URLs and guest sessions, so reprint documents. Changing WordPress auth salts also invalidates links. Uninstalling disables the store-local order page.

The Scanely preview calls WP Overnight's preview method without initializing invoice metadata, bypasses local enrollment, and excludes manager visits. It uses saved settings. Actual document rendering enrolls an order only when analytics is enabled and a native account is connected. It does not claim a purchase or shipment delivery.

Limits are account-owner-wide across sites and workspaces: Free 500 new tracked orders/month, Starter 2,000, Pro/Business/all Lifetime tiers unlimited. Detailed events: Free 30d, Starter 90d, Pro/all Lifetime 365d, Business 730d. Existing ordinary QR and scan entitlements remain unchanged. First admission consumes one slot in the UTC calendar month; repeated documents and connection rotation do not. At the limit, existing orders still accept visits and additional orders wait for a future allowance/upgrade. Customer access always remains local and available.

`scanely_order_sync` and `scanely_order_events` tables form a durable local queue. A cron batch sends up to 20 orders / 200 events; failed requests back off, with a manual Sync pending orders action. Unsent visits are removed after 30 days. Site/account/workspace scope prevents queue leakage after connection changes; analytics is paused on disconnect or changing scope. The queue contains local order IDs; outbound payloads use HMAC references, event IDs, placement and UTC timestamps only. No names, emails, prices, items, order access tokens or URLs leave the store.

Scanely admits orders with an atomic quota-guarded INSERT, deduplicates events and enforces up to 60 ingestion requests per minute per connection. Authenticated daily QR-health cron also deletes expired Commerce events and old rate windows. The minimal enrollment ledger remains for deduplication until account/workspace deletion. Events expire using the plan at ingestion; current report windows also respect current-plan retention. Upgrades cannot recover deleted events. Native report queries are bound to the authorized site and workspace; dashboard users see their workspace stores and the shared owner allowance.

The standalone order page checks WordPress Consent API server preferences when available. It does not load theme scripts/CMP banners: change an existing CMP preference on the storefront, then reload. Otherwise its optional analytics prompt remembers the choice in `scanely_consent`; no visit event is sent before permission. The persistent Analytics preferences button reopens this choice after a grant or refusal. Withdrawal also revokes the signed purchase-attribution reference; a denied browser preference cannot attach an older attribution cookie to a new checkout. Reallowing on the same page does not duplicate its visit, and a late request response cannot restore a withdrawn choice. The CMP version links back to storefront preferences instead of overriding that consent manager. The server rechecks verification and consent for each AJAX event. A custom server-side `scanely_qr_tracking_consent` filter can deny collection. This module is independent of purchase attribution and never reports an already-purchased order as a new sale.

New routes: native `POST /api/integrations/wordpress/commerce/sync`, native `GET /api/integrations/wordpress/commerce`, session `GET /api/commerce/stats`. New UI: `/dashboard/commerce`. Scoped WordPress tokens cannot call arbitrary public APIs.

## Native WooCommerce

Emails (`woocommerce_email_order_meta`), My Account and checkout confirmation (`woocommerce_order_details_after_order_table`) work with WooCommerce alone. The order-details hook is also emitted by the native order-confirmation totals block. My Account and Thank You have separate switches; upgrading a previous shared setting preserves its old behavior. Four customer email types have explicit previews using WooCommerce templates with order placeholders, without calling an email trigger/send method. The preview uses saved settings. PDF placement remains a separate optional WP Overnight adapter.

The Scanely QR metabox and bulk actions support HPOS and classic order screens. Managers can select 1–100 orders. A nonce binds the full batch and user; only `manage_woocommerce` may open it. The print studio renders local SVG and uses the bundled vector-PDF generator for 4 x 6 in inserts and sheets of 10 labels (US Letter/A4). Customer names, addresses and items are not printed. Opening the studio does not enroll an order; an explicit print/download action prepares analytics, even if the browser print dialog is later cancelled. Admission is still deduplicated. Reprints retain the same signed URL until explicit revocation. Browser labels use 14 mm margins; print at 100%, with browser headers/footers off. Long custom captions/order numbers must fit the chosen format; PDF export reports overflow instead of silently clipping.

Bulk export is also an entry point to that same studio. Its Products & content tab exports public static links; WooCommerce orders uses `wc_get_orders()` with status, inclusive creation dates in the WordPress site timezone, exact internal order ID and 25-row pagination. Displayed custom order numbers are retained. Selection persists across pages and tabs; applying order filters clears the order selection. Select all matching is available only for at most 100 results, with no silent truncation. Both order-list and print-link actions require the normal admin nonce/capability plus `manage_woocommerce`; the print action validates every order again. Listing, selection and generating the print-session URL do not enroll orders, reveal customer data, or consume the tracked-order allowance. The 100-order batch limit is separate from the monthly analytics allowance. The native WooCommerce bulk action remains available to shop managers.

After verification, Buy again uses the completed status by default and honors `woocommerce_valid_order_statuses_for_order_again`. It adds unrefunded quantities of purchasable, in-stock simple products/variations to the current WooCommerce cart, preserving existing items and original variation attributes. Current prices, sold-individually limits, `woocommerce_order_again_cart_item_data` and `woocommerce_add_to_cart_validation` apply. Unsupported product types/options are skipped; notices explain partial results. A nonce and verified order are required, manager previews are disabled, and request tickets prevent sequential duplicate submissions in the same cart session. This does not create an order or process payment.

Review links go to the product's native review form for completed orders when reviews are enabled; WooCommerce continues to enforce login/verified-buyer rules. Product data → General provides `_scanely_help_url`; variations inherit the parent link. Its HTTP(S) URL overrides the store default, falling back to product details. All three actions can be switched off independently.

The two new analytic placements are `package-insert` and `order-confirmation`; previous `order-page` now labels My Account. Companion migration 0032 expands the event constraint while retaining existing rows, IDs, expiry and indexes. Apply it after 0030/0031 when setting up the companion API for plugin 1.0.0.

## Admin interface conventions

All admin screens share `assets/admin-ui.js` and the `.sc-setting` / `.sc-switch` styles. Use `ScanelyAdminUI.setting()` for feature on/off controls, with a concise title, explanatory description and a switch aligned on the right. Group related rows in `.sc-settings-list`. Keep checkboxes for selecting items such as email types or bulk-export content. Use the shared `field()` / `select()` helpers and `.sc-fields` for consistent labels and spacing; do not add separate checkbox margins inside those grids. Preserve input names, selected values, disabled states and the existing save/permission flow when changing presentation. An immediate setting such as purchase attribution must state that its change applies immediately.

## Rendering and build

Shortcodes are server-rendered SVG, with no global frontend QR script. Gutenberg uses the browser renderer for its preview and PHP for the saved block. Existing `[scanely_qr url="…"]` embeds remain supported; `[scanely_qr id="123"]` refers to the local library.

```sh
composer install --no-dev
npm ci
npm run build
npm test
wp eval-file tests/integration.php --path=/path/to/disposable-wordpress
wp eval-file tests/connection.php --path=/path/to/disposable-wordpress
wp eval-file tests/commerce.php --path=/path/to/disposable-wordpress
wp eval-file tests/native-commerce.php --path=/path/to/disposable-wordpress
python3 scripts/package.py --output-dir dist/wordpress-org-1.0.0
```

PHP package lock targets PHP 7.4+. Node dependencies are build/test only. The release ZIP includes bundled runtime libraries, their licenses, `src/qr.js`, `scripts/build.cjs`, `package.json` and `package-lock.json`. Run `npm ci` and `npm run build` from the extracted plugin directory to reproduce its browser libraries. The test suite and packaging command above are for the development checkout; tests, `scripts/package.py`, `.qa`, credentials, `node_modules`, editor settings and development databases are excluded from the installable ZIP.

JavaScript source dependencies are pinned in `package-lock.json`, including download URLs and integrity hashes. Upstream source repositories:

- `qrcode` 1.5.4, bundled from `src/qr.js` into `assets/vendor/qr.js`: https://github.com/soldair/node-qrcode
- `jszip` 3.10.1, copied to `assets/vendor/jszip.min.js`: https://github.com/Stuk/jszip
- `jspdf` 4.2.1, copied to `assets/vendor/jspdf.umd.min.js`: https://github.com/parallax/jsPDF

The packaging script validates version metadata and refuses to overwrite an existing ZIP. Use a fresh output directory for each review build. The earlier test archives and Git tags are historical records and must not be replaced by this WordPress.org 1.0.0 package.

The local preview is isolated and can connect to a separate local Scanely database. Automated tests also use simulated responses for deterministic failures. It is not included in the release ZIP. The live API has not been exercised with a production customer's key or a real purchase.

## Reference contracts

- Connection: `/api/integrations/wordpress/requests`, `/approve`, `/exchange`, `/account`, `/upgrade`, `/disconnect`, `/connections`.
- Scanely: `/api/user/me`, `/api/qr`, `/api/qr/{id}`, `/api/workspaces`, `/api/conversions/settings`, `/api/conversions/event`, `/api/conversions/stats`.
- [WordPress block registration](https://developer.wordpress.org/block-editor/reference-guides/block-api/block-registration/).
- [WooCommerce HPOS integration](https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/recipe-book/).
- [WordPress plugin-directory guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/).

## Usage refresh in guided setup

After a dynamic QR saves, its preview renders immediately and the account usage summary refreshes independently. A failed summary request leaves the saved QR and cached totals intact, labels those totals as last known, and offers Refresh usage. Retrying refresh never resubmits QR creation or replaces the main form.
