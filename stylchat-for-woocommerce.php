<?php
/**
 * Plugin Name:       Stylchat for WooCommerce
 * Plugin URI:        https://www.stylchat.com/woocommerce
 * Description:       AI shopping chat with product catalog sync, WooCommerce add-to-cart, order lookup and configurable visitor consent.
 * Version:           1.0.9
 * Author:            Stylchat
 * Author URI:        https://www.stylchat.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stylchat-for-woocommerce
 * Domain Path:       /languages
 * Requires at least: 5.8
 * Requires Plugins: woocommerce
 * Requires PHP:      7.4
 * WC requires at least: 6.0
 * WC tested up to:   11.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// Declare compatibility with WooCommerce Custom Order Tables (HPOS).
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

// Staging/dev override: define( 'STYLCHAT_API_BASE', 'https://...' ) in wp-config.php.
// There is no settings field for it: the store token is sent to this URL.
if ( defined( 'STYLCHAT_API_BASE' ) ) {
	add_filter(
		'pre_option_stylchat_api_base',
		function () {
			return STYLCHAT_API_BASE;
		}
	);
}

// Add quick settings action link on plugins page.
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		// admin.php resolves the page under either parent menu (WooCommerce or Settings).
		$settings_url  = admin_url( 'admin.php?page=stylchat-dashboard' );
		$settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'stylchat-for-woocommerce' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
);

// Declare WP Consent API compliance: the widget loader reads statistics/marketing per purpose.
add_filter( 'wp_consent_api_registered_' . plugin_basename( __FILE__ ), '__return_true' );

// Describe the widget's browser storage to consent banners that list it.
add_action(
	'plugins_loaded',
	function () {
		if ( ! function_exists( 'wp_add_cookie_info' ) ) {
			return;
		}
		$service = 'Stylchat';
		wp_add_cookie_info( 'stylchat_session_*', $service, 'functional', __( 'Until cleared', 'stylchat-for-woocommerce' ), __( 'Keeps the chat session and conversation across pages.', 'stylchat-for-woocommerce' ), false, false, false );
		wp_add_cookie_info( 'stylchat_contact_*', $service, 'functional', __( 'Until cleared', 'stylchat-for-woocommerce' ), __( 'Remembers details the visitor entered in the chat form.', 'stylchat-for-woocommerce' ), true, false, false );
		wp_add_cookie_info( 'stylchat_optin_v2_*', $service, 'functional', __( 'Until withdrawn', 'stylchat-for-woocommerce' ), __( 'Remembers the visitor allowed the chat widget.', 'stylchat-for-woocommerce' ), false, false, false );
	}
);

// Define Plugin Constants.
if ( ! defined( 'STYLCHAT_WC_VERSION' ) ) {
	define( 'STYLCHAT_WC_VERSION', '1.0.9' );
}
if ( ! defined( 'STYLCHAT_WC_FILE' ) ) {
	define( 'STYLCHAT_WC_FILE', __FILE__ );
}
if ( ! defined( 'STYLCHAT_WC_PATH' ) ) {
	define( 'STYLCHAT_WC_PATH', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'STYLCHAT_WC_URL' ) ) {
	define( 'STYLCHAT_WC_URL', plugin_dir_url( __FILE__ ) );
}

/**
 * Check system requirements before running plugin.
 *
 * @return bool
 */
function stylchat_wc_check_requirements() {
	if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
		add_action(
			'admin_notices',
			function () {
				echo '<div class="error"><p>' . esc_html__( 'Stylchat for WooCommerce requires PHP 7.4 or higher.', 'stylchat-for-woocommerce' ) . '</p></div>';
			}
		);
		return false;
	}
	return true;
}

// Require dependency classes.
require_once STYLCHAT_WC_PATH . 'includes/class-stylchat-loader.php';
require_once STYLCHAT_WC_PATH . 'includes/class-stylchat-logger.php';
require_once STYLCHAT_WC_PATH . 'includes/class-stylchat-rate-limiter.php';
require_once STYLCHAT_WC_PATH . 'includes/class-stylchat-privacy.php';
require_once STYLCHAT_WC_PATH . 'includes/class-stylchat-hooks.php';
require_once STYLCHAT_WC_PATH . 'includes/class-stylchat-queue.php';
require_once STYLCHAT_WC_PATH . 'includes/class-stylchat-oauth.php';
require_once STYLCHAT_WC_PATH . 'includes/class-stylchat-widget.php';
require_once STYLCHAT_WC_PATH . 'includes/class-stylchat-sync.php';
require_once STYLCHAT_WC_PATH . 'includes/class-stylchat-rest.php';

if ( is_admin() ) {
	require_once STYLCHAT_WC_PATH . 'admin/class-stylchat-admin.php';
	require_once STYLCHAT_WC_PATH . 'admin/class-stylchat-settings.php';
}

/**
 * Main plugin orchestrator runner.
 */
function stylchat_wc_run() {
	if ( ! stylchat_wc_check_requirements() ) {
		return;
	}

	$loader = new Stylchat_Loader();
	$loader->run();
}
add_action( 'plugins_loaded', 'stylchat_wc_run' );

/**
 * Plugin activation handler.
 */
register_activation_hook(
	__FILE__,
	function () {
		// Initialize default settings if not already present.
		if ( false === get_option( 'stylchat_api_base' ) ) {
			update_option( 'stylchat_api_base', 'https://api.stylchat.com' );
		}
		if ( false === get_option( 'stylchat_enable_add_to_cart' ) ) {
			update_option( 'stylchat_enable_add_to_cart', 'yes' );
		}
		if ( false === get_option( 'stylchat_batch_size' ) ) {
			update_option( 'stylchat_batch_size', 50 );
		}
		Stylchat_Queue::install();
	}
);

/**
 * Plugin deactivation handler.
 */
register_deactivation_hook(
	__FILE__,
	function () {
		// Clear scheduled Action Scheduler jobs if action scheduler is present.
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'stylchat_process_catalog_batch' );
			as_unschedule_all_actions( 'stylchat_flush_pending' );
			as_unschedule_all_actions( 'stylchat_sync_watchdog' );
			as_unschedule_all_actions( 'stylchat_email_order_status' );
		}
		// Anything still queued would otherwise wait, unscheduled, for the next activation.
		Stylchat_Queue::clear();
		// Flush transients.
		delete_transient( 'stylchat_admin_notice' );
	}
);
