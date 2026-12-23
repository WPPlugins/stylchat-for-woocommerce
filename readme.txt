=== Stylchat for WooCommerce ===
Contributors: stylchat
Tags: woocommerce, ai chatbot, live chat, customer support, shopping assistant
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI shopping chat with product catalog sync, WooCommerce add-to-cart, order lookup and configurable visitor consent.

== Description ==

Stylchat adds an AI chat widget to WooCommerce stores. Shoppers can add products to their cart and check orders in chat. Product-aware answers based on a synced store catalog require a connected Managed widget. Catalog limits depend on your Stylchat plan.

WooCommerce must be installed and activated before activating this plugin.

### Key Features

* **Store Connection**: Connect your WooCommerce store to your Stylchat account through the connection flow. A direct Widget ID installs chat without catalog synchronization.
* **In-Chat Add-to-Cart**: Shoppers can add recommended products from chat, select available product options, and open their cart or checkout. Cart display updates depend on the store theme.
* **Managed Catalog Synchronization**: Sync product titles, descriptions, variations, prices, images, stock status and categories using background jobs. Current product limits are Free: 20, Starter: 5,000 and Pro: 10,000.
* **Order Lookup**: Shoppers can look up their WooCommerce order status with their order number and billing email. This shows information recorded in WooCommerce; it is not a carrier tracking service.
* **Privacy Tools**: Adds suggested text to the WordPress privacy policy guide and personal data export/erase hooks. The chat widget never loads before the visitor consents: it follows the selected WP Consent API, custom banner, or built-in consent mode. External modes never display a second prompt.
* **Optional Widget Credit**: The widget footer credit and link are off by default on this WordPress site. An administrator can opt in under Stylchat settings; chat works without the credit.
* **HPOS Support**: Declares WooCommerce High-Performance Order Storage compatibility and uses WooCommerce order APIs.
* **Background Loading**: Loads the assistant script asynchronously after consent and processes catalog synchronization in background batches.

== External Services ==

This plugin relies on Stylchat, a service operated by Trailops LLC. It does not work without a Stylchat account.

* **Stylchat app (`https://app.stylchat.com`)**:
  - When you click Connect with Stylchat, your browser opens the Stylchat connect page with your store URL, site name and WordPress admin return URL, so you can sign in and choose a widget.
  - After the site is connected, the chat widget script (`/v1/embed.nomodule.js`) loads on front-end pages, only after the visitor consents (see the FAQ below). Visitors' browsers then download it, which sends their IP address and user agent to Stylchat.
* **Stylchat API (`https://api.stylchat.com`)**:
  - The widget loads its settings from here and sends visitors' chat messages here.
  - With each chat message the widget also sends the page address and title, the product being viewed, and a cart summary (product names, quantities and prices), so answers fit what the shopper is looking at. The automatic page/cart summary does not include customer names, emails or addresses. Visitors may include personal information in their own chat messages.
  - When catalog sync is on, your store sends product data (name, SKU, price, categories, tags, descriptions, stock, image and product URLs) when products are created, updated or deleted, and on a full resync. Catalog synchronization does not include customer records or orders. Separately, chat-assisted orders report their order ID, total, currency and attribution tag (widget ID and chat timestamp) to Stylchat for attribution. Transient delivery failures are retried in the background.
  - When an enabled chat offer issues a signed discount grant, the browser sends the grant to your store to create a one-use WooCommerce coupon. Availability depends on your Stylchat configuration and plan.
  - When you disconnect the store or delete the plugin, it requests deletion of its access token and synced product catalog from Stylchat.
* **Logged-in shoppers**: the plugin passes a logged-in shopper's email address to the chat widget in their browser, only to pre-fill the order-lookup form. It is not sent to Stylchat unless the shopper types it into the chat.
* Terms of Service: https://www.stylchat.com/terms
* Privacy Policy: https://www.stylchat.com/privacy

== Installation ==

1. Upload the `stylchat-for-woocommerce` folder to your `/wp-content/plugins/` directory, or install the `.zip` file directly through **Plugins > Add New > Upload Plugin** in your WordPress dashboard.
2. Install and activate WooCommerce, then activate Stylchat through the **Plugins** menu in WordPress.
3. Go to **WooCommerce > Stylchat**.
4. Click **Connect with Stylchat** to link your store in one click. (Pasting a Widget ID installs the chat widget only; catalog sync needs the 1-click connection.)
5. For a connected Managed widget, trigger an initial catalog sync or allow the background worker to sync products within your plan limit. Configure and verify visitor consent before enabling chat for shoppers.

== Frequently Asked Questions ==

= Does Stylchat work on WordPress websites without WooCommerce? =
No. This plugin requires WooCommerce. Catalog sync additionally needs a connected Managed widget.

= Which Stylchat plans include catalog sync? =
Catalog sync needs a connected Managed widget. Current limits are Free: 20 products, Starter: 5,000 products and Pro: 10,000 products. Other service limits and available features depend on your plan.

= Does catalog synchronization slow down my store? =
Catalog jobs run in background batches through Action Scheduler. The default batch size is 50 and can be adjusted from 10 to 250 in settings. Background work still uses server resources; choose a batch size appropriate for your hosting.

= Is Stylchat compatible with WooCommerce HPOS (High-Performance Order Storage)? =
Yes. The plugin declares HPOS compatibility and reads orders only through the WooCommerce order API, so it works with both HPOS and legacy post storage.

= Does the widget wait for cookie consent? =
Yes. Select the consent integration and category under WooCommerce > Settings > Stylchat AI > Privacy & Consent. The default is Automatic: it uses your banner when it supports WP Consent API (or CookieYes) and otherwise shows a "Load chat assistant" button. In WP Consent API mode your banner must share an explicit choice through this API. Installing the API alone is insufficient. Custom mode supports other banners through a site adapter (see consent-integration.md). Both external modes keep chat blocked until explicit consent arrives, never reuse built-in opt-in, and never show a second prompt. Built-in mode, also used by Automatic when there is no banner, offers a widget-scoped "Load chat assistant" button and withdrawal control. Withdrawal stops chat and clears its browser storage without reloading the page. With WP Consent API, an explicit denial of the Stylchat service blocks chat even when its category is allowed. Loading sends the visitor's IP address and user agent to Stylchat. After changing this setting, clear page/script caches and verify consent acceptance and withdrawal.

= Does the widget display a Stylchat credit? =
Not by default when installed through this plugin. An administrator can enable "Show Widget Credit" in Stylchat settings to display the widget footer credit and link. The chat widget works with this setting off.

= Which prices does Stylchat use? =
The product prices stored in WooCommerce, before any tax display setting is applied. If your store shows prices with tax, the assistant quotes the stored (ex-tax) price.

= Is customer data secure? =
Communication with Stylchat uses HTTPS. In-chat order lookups require order number and billing email verification with rate limiting. After repeated failed attempts on an order, chat lookups for it pause for an hour; during that time a lookup with the right email sends the order status to the billing address instead (at most once an hour), and signed-in customers can still look up their own orders. Chat conversations are stored by Stylchat. Review the linked privacy policy for service retention and data handling.

== Screenshots ==

1. Store connection and catalog sync status.
2. Settings: add to cart, sync batch size, consent and widget credit.
3. A shopper adds a product to the cart from the chat.
4. The chat assistant on the store.
5. Order tracking in the chat.
6. A product suggestion in the chat.

== Changelog ==

= 1.1.1 =
* Fix: the chat now shows a "Load chat assistant" button on stores without a consent banner instead of staying hidden. A saved consent setting is kept.

= 1.1.0 =
* Update brand logo and directory assets.

= 1.0.9 =
* Remove the widget CSS reset stylesheet. The hosted chat widget now renders in its own Shadow DOM, so your theme's CSS can no longer change its shape, fonts or colors, and the reset is no longer needed.

= 1.0.8 =
* Respect a WP Consent API denial of the Stylchat service even when its consent category is allowed.

= 1.0.7 =
* Stop chat and clear its browser storage when loading consent is withdrawn, without reloading the page.
* Restore chat once when consent is granted again; keep click-to-start behavior.
* Prevent late widget initialization if consent is withdrawn during script download.
* Retain a reload fallback for older cached widget builds.

= 1.0.6 =
* Pass separate statistics and marketing consent to the widget, so live visitor presence and analytics follow the visitor's own choices. The built-in chat opt-in never grants them.
* Declare WP Consent API compliance and describe the widget's browser storage to consent banners.

= 1.0.4 =
* Initial release candidate; the plugin has not previously been publicly released.
* Connect Managed widgets and synchronize products within the current plan limits.
* Add products and available options from chat, with cart and checkout links.
* Set chat attribution after a successful cart update, including AJAX requests.
* Retry transient chat-assisted order report failures in the background.
* Support WP Consent API, custom banner and explicit built-in consent modes.
* Pass separate statistics and marketing consent to the widget, so live visitor presence and analytics follow the visitor's own choices; the built-in chat opt-in never grants them.
* Declare WP Consent API compliance and describe the widget's browser storage to consent banners.
* Include order lookup, privacy hooks, optional widget credit and HPOS declarations.

== Upgrade Notice ==

= 1.1.1 =
Stores without a consent banner and no saved consent setting now show the chat opt-in button.

= 1.1.0 =
Updates brand identity and visual assets.

= 1.0.9 =
Removes the widget reset stylesheet, which the isolated widget no longer needs. Purge page and asset caches after updating.

= 1.0.8 =
Honors service-level consent denials from WP Consent API banners. Purge page and asset caches after updating.

= 1.0.7 =
Improves consent withdrawal and regrant without page reloads. Purge page and asset caches after updating.

= 1.0.6 =
Consent is now read per purpose: Visitor Radar and analytics follow your banner's statistics category, advertising follows marketing.

= 1.0.4 =
Initial release candidate. Configure visitor consent and run a full catalog sync after connecting your store.
