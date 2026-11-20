# Stylchat for WooCommerce

Official WordPress & WooCommerce plugin for **Stylchat AI**. Chat, WooCommerce add-to-cart, and order lookup are available on Free. Product catalog sync requires a connected Managed widget (Free: 20 products, Starter: 5,000, Pro: 10,000).

---

## Features

- **1-Click Connect (Zero API Keys)**: Sign in to Stylchat and choose a widget. The plugin exchanges a one-time code for a private store token.
- **Real-Time Store Context**: Injects live product details, cart state, and customer identity into the chat widget for hyper-personalized conversations.
- **In-Chat Add to Cart**: Shoppers can add recommended products or variations to their cart directly from interactive AI chat cards without leaving the page.
- **Action Scheduler Background Sync (Managed)**: Syncs eligible products in background batches within the plan limit. BYOI widgets use your own workflow rather than a Stylchat-synced product catalog.
- **Instant Inventory & Price Accuracy**: Real-time event hooks automatically update prices and out-of-stock statuses in the AI knowledge base.
- **Secure Order Tracking**:
  - **Logged-in Customers**: Automatically prefills billing email so shoppers can track orders seamlessly.
  - **Order Verification**: Verified by Order Number + Billing Email combination, protected by IP and per-order rate limiting.
- **Privacy Tools**: Privacy policy text, WordPress personal data export/erase hooks, and consent gating (widget never loads before the visitor opts in).
- **Developer Extensibility**: Comprehensive action and filter hooks to customize payloads, batch sizes, and context.

---

## Installation

WooCommerce must be installed and activated first.

### Option 1: Via WordPress Plugin Directory (Recommended)
1. In your WordPress Admin, go to **Plugins > Add New**.
2. Search for `Stylchat for WooCommerce`.
3. Click **Install Now**, then click **Activate**.

### Option 2: Manual Zip Upload
1. Download the latest `stylchat-for-woocommerce.zip` release.
2. In WordPress Admin, go to **Plugins > Add New > Upload Plugin**.
3. Choose the zip file and click **Install Now**.
4. Activate the plugin.

---

## Quick Start (Connect in 30 Seconds)

1. After activation, navigate to **WooCommerce > Stylchat** in your WordPress sidebar.
2. Click the prominent **"Connect with Stylchat"** button.
3. In the popup window, sign in and choose your Stylchat widget. Catalog synchronization sends product data, not customer orders.
4. That's it! Your store is connected:
   - The chat widget loads on your storefront after the visitor explicitly consents.
   - For a connected Managed widget, background catalog sync uses the current plan limit.

---

## Configuration & Settings

You can fine-tune plugin settings under **WooCommerce > Settings > Stylchat**:
- **In-Chat Add to Cart**: Enable or disable direct cart additions from the chat widget.
- **Sync Batch Size**: Customize number of products synced per queue execution (10 - 250).
- **Consent**: Explicit marketing consent is required from a configured WP Consent API banner or CookieYes. API opt-out defaults do not count. Without a configured manager, a local opt-in button is shown, including when WP Consent API is installed alone. The built-in opt-in is specific to the widget and provides a Disable chat control. Withdrawal reloads the page to stop widget connections.
- **Show Widget Credit**: Off by default. Opt in from Stylchat settings to show the widget footer credit and link on this WordPress site.

For development, the API endpoint can be overridden using `STYLCHAT_API_BASE` in `wp-config.php`; it is not a dashboard setting.

---

## Developer Hooks & Filters

### Filters
```php
// Modify product payload before it is sent to Stylchat
add_filter( 'stylchat_product_sync_data', function( $payload, $product ) {
    $payload['custom_field'] = get_post_meta( $product->get_id(), 'my_field', true );
    return $payload;
}, 10, 2 );

// Inject extra data into window.StylchatWC
add_filter( 'stylchat_widget_context', function( $context ) {
    $context['loyaltyPoints'] = 150;
    return $context;
} );

// Adjust catalog batch size
add_filter( 'stylchat_sync_batch_size', function() {
    return 100;
} );
```

### Actions
```php
// Fired when catalog sync completes
add_action( 'stylchat_after_catalog_synced', function( $total_synced ) {
    // Custom post-sync logic
} );

// Fired when item is added to cart via chat
add_action( 'stylchat_cart_item_added', function( $product_id, $quantity, $variation_id ) {
    // Analytics tracking trigger
}, 10, 3 );
```

---

## License

Stylchat for WooCommerce is licensed under the **GPL-2.0-or-later**.
