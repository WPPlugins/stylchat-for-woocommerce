# Changelog

Development history for **Stylchat for WooCommerce**. 1.0.4 is the first version published on WordPress.org.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.1.1] - 2026-12-23

### Fixed
- Chat stayed hidden on stores without a consent banner. The consent integration now defaults to Automatic: WP Consent API or CookieYes when present, otherwise the "Load chat assistant" button. A saved choice is kept.

## [1.1.0] - 2026-11-20

### Changed
- Update brand logo, icon, and banner assets for WordPress.org directory.

## [1.0.9] - 2026-11-20

### Removed
- `assets/css/widget-reset.css` and its enqueue. The hosted widget renders inside a Shadow DOM by default (Stylchat plan 84), so theme CSS cannot reach it and the per-platform `!important` reset no longer applies. Its `body.stylchat-active` rule targeted a class the widget never sets.

## [1.0.8] - 2026-10-23

### Fixed
- Respect an explicit WP Consent API service denial of `Stylchat` (`wp_is_service_denied`) even when its category is allowed; blocks loading and optional purposes, and withdraws a running widget on `wp_consent_api_status_change_service`. Older API versions keep category-only behavior.

## [1.0.7] - 2026-10-23

### Fixed
- Use the hosted widget full opt-out API for loading-consent withdrawal without reloading; regrant initializes once with fresh consent readers. Keep a safe reload fallback for older cached widget builds.
- Prevent initialization after consent is withdrawn during script download; preserve click-to-start on regrant.

## [1.0.6] - 2026-10-23

### Added
- Per-purpose consent: statistics drives analytics and Visitor Radar, marketing drives advertising, independent of the chat loading category; passed to the widget via `init.consent`. Built-in chat opt-in never grants these.
- WP Consent API compliance declaration and `wp_add_cookie_info()` storage descriptions.

## [1.0.4] - Published

### Fixed
- Preserve attribution after successful AJAX cart updates, including concurrent requests.
- Retry transient chat-assisted order report failures in the background.
- Update initial-submission listing assets and plan/data disclosures from current source.

### Added
- Per-purpose consent: statistics drives analytics and Visitor Radar, marketing drives advertising, independent of the chat loading category; passed to the widget via `init.consent`. Built-in chat opt-in never grants these.
- WP Consent API compliance declaration and `wp_add_cookie_info()` storage descriptions.
- Option picking (size, colour, any variation attribute) in chat product cards, only for products that have options.
- View cart and Checkout buttons after an in-chat add to cart.
- Page, viewed product and cart summary sent with chat messages (disclosed in readme External Services).
- `variation_attributes` (labels and all values) in the product sync payload.

## [1.0.3] - 2026-10-01

### Fixed
- Detect network-activated CookieYes and hosted banner events before offering the built-in opt-in.
- Recheck consent on tab visibility and page restoration, including consent revoked in another tab.
- Fail closed if the widget configuration is incomplete.
- Include the GPL license text in the uploadable plugin package.

## [1.0.2] - 2026-09-30

### Fixed
- Require an explicit consent choice instead of trusting WP Consent API defaults.
- Reload on consent withdrawal to stop the hosted widget; add a built-in withdrawal control.
- Scope saved consent to the widget and handle malformed CookieYes values without throwing.
- Reject invalid order-lookup input types before string conversion.
- Align installation documentation with the WooCommerce dependency.
- Compare the OAuth state in constant time and validate the Widget ID returned by the connect page.
- Show Stylchat admin notices only to users who can manage the plugin.
- Without WooCommerce's logger, write to the PHP error log only when `WP_DEBUG` is on.

## [1.0.1] - 2026-09-30

### Fixed
- Widget no longer loads automatically when no consent plugin is active: an opt-in button is shown and nothing is requested from Stylchat until the visitor clicks it. Removed the "Require Cookie Consent" off switch.
- Author URI points at `https://www.stylchat.com` (avoids a redirect).
- OAuth return page now loads its script through the WordPress script API instead of inline output.
- Removed duplicate `Tested up to` plugin header (kept in readme.txt).

### Added
- `Requires Plugins: woocommerce` header.

## [1.0.0] - 2026-09-23

### Added
- **1-Click Connect**: Sign in to Stylchat, pick a widget, and the store receives a private access token. No API keys to copy.
- **Frontend Widget & Context**: Automatic async widget injection with live product, cart, and customer context.
- **In-Chat Add to Cart**: Real-time AJAX cart bridge with fragment refresh for theme mini-carts.
- **Catalog Synchronization**: Action Scheduler background queueing, real-time update hooks, and stock status triggers.
- **Order Tracking**: Order number and billing email verification with IP and per-order rate limiting.
- **Privacy**: WordPress privacy policy text, personal data exporter/eraser hooks, and optional cookie consent gating.
- **Settings & Observability**: WooCommerce settings tab integration, centralized logger (`wc_get_logger()`), and admin notices.
- **Automated Testing Suite**: PHPUnit unit tests and Playwright E2E test specs.
