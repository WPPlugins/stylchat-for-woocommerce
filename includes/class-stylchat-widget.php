<?php
/**
 * Frontend Widget injection and dynamic store context provider.
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Stylchat_Widget {

	/**
	 * Hosted Stylchat widget (IIFE build; sets window.ChatWidget).
	 */
	const WIDGET_SCRIPT_URL = 'https://app.stylchat.com/v1/embed.nomodule.js';

	const CONTEXT_CACHE_PREFIX = 'stylchat_prod_ctx_';

	private $rendered = false;

	public function init() {
		// Enqueue here, not in wp_footer: footer scripts are printed at
		// wp_footer priority 20, so anything enqueued later never loads.
		add_action( 'wp_enqueue_scripts', array( $this, 'render_widget' ) );

		// WooCommerce fires this whenever a product's cached data goes stale: saves,
		// stock and price changes, scheduled sales, variation edits, deletes.
		add_action( 'woocommerce_delete_product_transients', array( $this, 'forget_product_context' ) );
	}

	/**
	 * Drop the cached widget context for a product (a variation's lives on its parent).
	 *
	 * @param int $product_id
	 */
	public function forget_product_context( $product_id ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return;
		}
		delete_transient( self::CONTEXT_CACHE_PREFIX . $product_id );
		$parent_id = wp_get_post_parent_id( $product_id );
		if ( $parent_id ) {
			delete_transient( self::CONTEXT_CACHE_PREFIX . $parent_id );
		}
	}

	/**
	 * Check if widget should render on the current request.
	 *
	 * @return bool
	 */
	public function should_render() {
		if ( is_admin() || wp_doing_ajax() || wp_is_json_request() ) {
			return false;
		}

		$is_connected = (bool) get_option( 'stylchat_connected', false );
		if ( ! $is_connected ) {
			return false;
		}

		return true;
	}

	/**
	 * Main widget script and context injector.
	 */
	public function render_widget() {
		if ( $this->rendered || ! $this->should_render() ) {
			return;
		}
		$this->rendered = true;

		$widget_id = get_option( 'stylchat_widget_id', 'default' );
		$api_base  = get_option( 'stylchat_api_base', 'https://api.stylchat.com' );

		// Build dynamic store context
		$context = $this->build_store_context( $widget_id, $api_base );
		$context = Stylchat_Hooks::filter_widget_context( $context );

		// Enqueue Bridge Script
		wp_enqueue_script(
			'stylchat-wc-bridge',
			STYLCHAT_WC_URL . 'assets/js/stylchat-wc-bridge.js',
			array( 'jquery' ),
			STYLCHAT_WC_VERSION,
			true
		);

		wp_localize_script( 'stylchat-wc-bridge', 'StylchatWC', $context );

		// Hosted widget. Given only widgetId + apiBase it fetches the widget's
		// theme and mode from {apiBase}/api/widgets/{id}/public-config itself.
		$script_url = apply_filters( 'stylchat_widget_script_url', self::WIDGET_SCRIPT_URL );
		$config     = array(
			'widgetId'               => $widget_id,
			'apiBase'                => untrailingslashit( $api_base ),
			'wordpressBrandingOptIn' => 'yes' === get_option( 'stylchat_show_widget_credit', 'no' ),
		);

		// The browser loads the widget once the visitor consents (consent plugin,
		// or the opt-in button when none is active). Deciding here would bake one
		// visitor's answer into cached HTML.
		wp_enqueue_script(
			'stylchat-consent-loader',
			STYLCHAT_WC_URL . 'assets/js/stylchat-consent-loader.js',
			array(),
			STYLCHAT_WC_VERSION,
			true
		);
		wp_localize_script(
			'stylchat-consent-loader',
			'StylchatConsent',
			array(
				'src'        => $script_url,
				'config'     => $config,
				'mode'       => self::consent_mode(),
				'category'   => get_option( 'stylchat_consent_category', 'marketing' ),
				'consentApi' => function_exists( 'wp_has_consent' ),
				'cookieyes'  => $this->cookieyes_active(),
				'privacyUrl' => 'https://www.stylchat.com/privacy',
				'strings'    => array(
					'notice'   => __( 'This site offers an AI chat assistant provided by Stylchat. Loading it sends your IP address and browser details to Stylchat.', 'stylchat-for-woocommerce' ),
					'privacy'  => __( 'Stylchat privacy policy', 'stylchat-for-woocommerce' ),
					'button'   => __( 'Load chat assistant', 'stylchat-for-woocommerce' ),
					'withdraw' => __( 'Disable chat', 'stylchat-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * The consent mode the widget loader uses. "auto" (the default) follows what the store
	 * has: WP Consent API when a banner plugin provides it, the CookieYes banner when
	 * present, otherwise the built-in "Load chat assistant" button, so the chat is never
	 * silently blocked on a store without a consent banner.
	 *
	 * @return string wp_consent_api|custom|builtin|legacy
	 */
	public static function consent_mode() {
		$mode = get_option( 'stylchat_consent_mode', 'auto' );
		if ( 'auto' !== $mode ) {
			return $mode;
		}
		if ( function_exists( 'wp_has_consent' ) ) {
			return 'wp_consent_api';
		}
		return self::cookieyes_installed() ? 'legacy' : 'builtin';
	}

	/**
	 * Whether the CookieYes plugin is active (single site or network).
	 *
	 * @return bool
	 */
	public static function cookieyes_installed() {
		$plugin = 'cookie-law-info/cookie-law-info.php';
		return in_array( $plugin, (array) get_option( 'active_plugins', array() ), true )
			|| ( is_multisite() && array_key_exists( $plugin, (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}

	/**
	 * Detect CookieYes before its browser script or consent cookie exists.
	 * Network-activated plugins are absent from the site's active_plugins option.
	 *
	 * @return bool
	 */
	private function cookieyes_active() {
		return self::cookieyes_installed();
	}

	/**
	 * Assemble store context from current page state.
	 *
	 * @param string $widget_id
	 * @param string $api_base
	 * @return array
	 */
	private function build_store_context( $widget_id, $api_base ) {
		$context = array(
			'widgetId'        => $widget_id,
			'apiBase'         => $api_base,
			'currency'        => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
			'currencySymbol'  => function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$',
			'pageType'        => $this->detect_page_type(),
			'currentProduct'  => null,
			'cart'            => $this->get_cart_context(),
			'customer'        => $this->get_customer_context(),
			'wcAjaxUrl'       => add_query_arg( 'wc-ajax', '%%endpoint%%', home_url( '/' ) ),
			'storeApiUrl'     => untrailingslashit( rest_url( 'wc/store/v1' ) ),
			'cartUrl'         => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '',
			'checkoutUrl'     => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '',
			'orderLookupUrl'  => $this->order_lookup_url(),
			'couponUrl'       => rest_url( Stylchat_REST::NAMESPACE . '/coupon' ),
			'enableAddToCart' => 'yes' === get_option( 'stylchat_enable_add_to_cart', 'yes' ),
			// The bridge also loads on plain WordPress; cart and order lookup need WooCommerce.
			'wcActive'        => function_exists( 'WC' ),
			'strings'         => array(
				'added'   => __( 'Added to cart!', 'stylchat-for-woocommerce' ),
				'options' => __( 'Options required. Please select them on the product page.', 'stylchat-for-woocommerce' ),
				'failed'  => __( 'Could not add item to cart.', 'stylchat-for-woocommerce' ),
				'network' => __( 'Network error communicating with store.', 'stylchat-for-woocommerce' ),
			),
		);

		if ( function_exists( 'is_product' ) && is_product() ) {
			$product_id                = get_the_ID();
			$context['currentProduct'] = $this->get_product_context( $product_id );
		}

		return $context;
	}

	/**
	 * Order lookup endpoint. For a logged-in shopper it carries a REST nonce so
	 * WordPress recognizes them: lookups of their own orders then skip the
	 * failed-attempt limits a stranger could otherwise trip for them. Logged-in
	 * pages aren't page-cached, so the nonce is never shared.
	 *
	 * @return string
	 */
	private function order_lookup_url() {
		$url = rest_url( Stylchat_REST::NAMESPACE . '/order-lookup' );
		return is_user_logged_in() ? add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), $url ) : $url;
	}

	/**
	 * Detect page type.
	 */
	private function detect_page_type() {
		if ( function_exists( 'is_product' ) && is_product() ) {
			return 'product';
		}
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return 'cart';
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return 'checkout';
		}
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return 'shop';
		}
		if ( function_exists( 'is_product_category' ) && is_product_category() ) {
			return 'category';
		}
		return 'general';
	}

	/**
	 * Get product context with transient caching.
	 *
	 * @param int $product_id
	 * @return array|null
	 */
	private function get_product_context( $product_id ) {
		$cache_key = self::CONTEXT_CACHE_PREFIX . $product_id;
		$cached    = get_transient( $cache_key );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return null;
		}

		$categories = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'names' ) );
		if ( is_wp_error( $categories ) ) {
			$categories = array();
		}

		$data = array(
			'id'           => $product->get_id(),
			'type'         => $product->get_type(),
			'name'         => $product->get_name(),
			'sku'          => $product->get_sku(),
			'price'        => (float) $product->get_price(),
			'regularPrice' => (float) $product->get_regular_price(),
			'salePrice'    => (float) $product->get_sale_price(),
			'inStock'      => $product->is_in_stock(),
			'categories'   => $categories,
			'permalink'    => get_permalink( $product_id ),
			'image'        => wp_get_attachment_image_url( $product->get_image_id(), 'medium' ),
			'attributes'   => array(),
			'variations'   => array(),
		);

		// Handle variable products
		if ( $product->is_type( 'variable' ) ) {
			$available_variations = $product->get_available_variations();
			foreach ( $available_variations as $var ) {
				$data['variations'][] = array(
					'id'         => $var['variation_id'],
					'sku'        => $var['sku'],
					'price'      => (float) $var['display_price'],
					'inStock'    => $var['is_in_stock'],
					'attributes' => $var['attributes'],
				);
			}
		}

		set_transient( $cache_key, $data, HOUR_IN_SECONDS );
		return $data;
	}

	/**
	 * Get current cart summary.
	 *
	 * @return array
	 */
	private function get_cart_context() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return array(
				'itemCount' => 0,
				'total'     => 0,
			);
		}

		return array(
			'itemCount' => (int) WC()->cart->get_cart_contents_count(),
			'total'     => (float) WC()->cart->get_cart_contents_total(),
		);
	}

	/**
	 * Get logged in customer state. The widget only uses the email to prefill
	 * the order-lookup form; it stays in the browser.
	 *
	 * @return array
	 */
	private function get_customer_context() {
		if ( ! is_user_logged_in() ) {
			return array( 'isLoggedIn' => false );
		}

		$current_user = wp_get_current_user();
		return array(
			'isLoggedIn' => true,
			'email'      => $current_user->user_email,
		);
	}
}
