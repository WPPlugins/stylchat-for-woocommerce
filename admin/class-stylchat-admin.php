<?php
/**
 * Admin controller and menu registration.
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Stylchat_Admin {

	public function init() {
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_notices', array( $this, 'render_admin_notices' ) );
		add_action( 'admin_init', array( $this, 'register_plain_wp_settings' ) );

		// AJAX endpoints for admin actions
		add_action( 'wp_ajax_stylchat_get_sync_status', array( $this, 'ajax_get_sync_status' ) );
		add_action( 'wp_ajax_stylchat_trigger_resync', array( $this, 'ajax_trigger_resync' ) );
	}

	/**
	 * Register menu under WooCommerce or Settings.
	 */
	public function register_admin_menu() {
		$parent_slug = function_exists( 'WC' ) ? 'woocommerce' : 'options-general.php';
		$capability  = function_exists( 'WC' ) ? 'manage_woocommerce' : 'manage_options';

		add_submenu_page(
			$parent_slug,
			__( 'Stylchat AI Assistant', 'stylchat-for-woocommerce' ),
			__( 'Stylchat', 'stylchat-for-woocommerce' ),
			$capability,
			'stylchat-dashboard',
			array( $this, 'render_dashboard_page' )
		);
	}

	/**
	 * Widget-credit option for sites without WooCommerce (which has the settings tab).
	 */
	public function register_plain_wp_settings() {
		register_setting(
			'stylchat_general',
			'stylchat_show_widget_credit',
			array(
				'type'              => 'string',
				'sanitize_callback' => function ( $value ) {
					return 'yes' === $value ? 'yes' : 'no';
				},
				'default'           => 'no',
			)
		);
	}

	/**
	 * Enqueue admin scripts & styles.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( false === strpos( $hook, 'stylchat-dashboard' ) ) {
			return;
		}

		wp_enqueue_style(
			'stylchat-admin-css',
			STYLCHAT_WC_URL . 'assets/css/admin.css',
			array(),
			STYLCHAT_WC_VERSION
		);

		wp_enqueue_script(
			'stylchat-admin-js',
			STYLCHAT_WC_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			STYLCHAT_WC_VERSION,
			true
		);

		wp_localize_script(
			'stylchat-admin-js',
			'StylchatAdmin',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'stylchat_admin_nonce' ),
				'isConnected' => (bool) get_option( 'stylchat_connected', false ),
				'isSyncing'   => 'syncing' === ( get_option( 'stylchat_sync_status', array() )['status'] ?? '' ),
				'connectUrl'  => Stylchat_OAuth::get_connect_url(),
				'strings'     => array(
					'confirmDisconnect' => __( 'Are you sure you want to disconnect Stylchat? The chat widget will stop displaying on your storefront.', 'stylchat-for-woocommerce' ),
					'syncing'           => __( 'Syncing catalog...', 'stylchat-for-woocommerce' ),
					'synced'            => __( 'Sync complete!', 'stylchat-for-woocommerce' ),
					'error'             => __( 'Sync encountered an error. Check logs for details.', 'stylchat-for-woocommerce' ),
					'scheduleError'     => __( 'Could not schedule the sync.', 'stylchat-for-woocommerce' ),
				),
			)
		);
	}

	private function can_manage_stylchat() {
		$capability = function_exists( 'WC' ) ? 'manage_woocommerce' : 'manage_options';
		return current_user_can( $capability );
	}

	/**
	 * Render the primary admin dashboard.
	 */
	public function render_dashboard_page() {
		if ( ! $this->can_manage_stylchat() ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'stylchat-for-woocommerce' ) );
		}

		$is_connected = (bool) get_option( 'stylchat_connected', false );

		echo '<div class="wrap stylchat-admin-wrap">';
		if ( $is_connected ) {
			require_once STYLCHAT_WC_PATH . 'admin/views/connected.php';
		} else {
			require_once STYLCHAT_WC_PATH . 'admin/views/disconnected.php';
		}
		echo '</div>';
	}

	/**
	 * Render admin notices for errors or warnings.
	 */
	public function render_admin_notices() {
		// Notices can name the Widget ID or a sync error: not for every dashboard user.
		if ( ! $this->can_manage_stylchat() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && ( false !== strpos( $screen->id, 'stylchat' ) || ( 'woocommerce_page_wc-settings' === $screen->id && isset( $_GET['tab'] ) && 'stylchat' === $_GET['tab'] ) ) ) {
			// The effective mode: "auto" resolves to what this store actually has.
			$mode = Stylchat_Widget::consent_mode();
			if ( 'wp_consent_api' === $mode || 'custom' === $mode ) {
				if ( 'custom' === $mode ) {
					$message = __( 'Custom consent requires a banner adapter. Chat stays blocked until the adapter reports explicit consent. Verify acceptance and withdrawal on your storefront before using this mode.', 'stylchat-for-woocommerce' );
				} elseif ( function_exists( 'wp_has_consent' ) ) {
					$message = __( 'Chat stays blocked until your cookie banner shares an explicit choice through WP Consent API. Installing the API alone does not connect consent. Connect your banner, or choose Stylchat built-in consent under WooCommerce > Settings > Stylchat AI, then verify acceptance and withdrawal on your storefront.', 'stylchat-for-woocommerce' );
				} else {
					$message = __( 'The chat is hidden for all shoppers: consent is set to WP Consent API, but that plugin is not active. Choose Automatic under WooCommerce > Settings > Stylchat AI, or install a cookie banner that supports WP Consent API.', 'stylchat-for-woocommerce' );
				}
				echo '<div class="notice notice-warning"><p><strong>Stylchat consent setup:</strong> ' . esc_html( $message ) . '</p></div>';
			}
		}
		$notice = get_transient( 'stylchat_admin_notice' );
		if ( $notice && is_array( $notice ) ) {
			$type    = isset( $notice['type'] ) ? $notice['type'] : 'info';
			$message = isset( $notice['message'] ) ? $notice['message'] : '';
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p><strong>[Stylchat]</strong> %2$s</p></div>',
				esc_attr( $type ),
				esc_html( $message )
			);
			delete_transient( 'stylchat_admin_notice' );
		}
	}

	/**
	 * AJAX handler to get real-time sync progress.
	 */
	public function ajax_get_sync_status() {
		check_ajax_referer( 'stylchat_admin_nonce', 'security' );
		if ( ! $this->can_manage_stylchat() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
		}

		$status = get_option(
			'stylchat_sync_status',
			array(
				'status'          => 'idle',
				'total_products'  => 0,
				'synced_products' => 0,
				'last_synced_at'  => null,
				'last_error'      => null,
			)
		);

		wp_send_json_success( $status );
	}

	/**
	 * AJAX handler to trigger a manual catalog re-sync.
	 */
	public function ajax_trigger_resync() {
		check_ajax_referer( 'stylchat_admin_nonce', 'security' );
		if ( ! $this->can_manage_stylchat() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
		}

		if ( ! Stylchat_Sync::start_catalog_sync() ) {
			wp_send_json_error( array( 'message' => __( 'Catalog sync needs a 1-click connection. Disconnect, then use "Connect with Stylchat".', 'stylchat-for-woocommerce' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'Catalog sync queued successfully.', 'stylchat-for-woocommerce' ) ) );
	}
}
