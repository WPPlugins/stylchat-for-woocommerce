<?php
/**
 * OAuth Handshake and Token Management.
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Stylchat_OAuth {

	public function init() {
		add_action( 'admin_init', array( $this, 'handle_auth_return' ) );
		add_action( 'admin_post_stylchat_disconnect', array( $this, 'handle_disconnect' ) );
		add_action( 'admin_post_stylchat_manual_connect', array( $this, 'handle_manual_connect' ) );
	}

	/**
	 * Get the OAuth Connect URL to initiate the handshake.
	 *
	 * @return string
	 */
	public static function get_connect_url() {
		$api_base  = get_option( 'stylchat_api_base', 'https://api.stylchat.com' );
		$cloud_url = untrailingslashit( $api_base );

		// Use app url if standard stylchat.com
		if ( false !== strpos( $cloud_url, 'api.stylchat.com' ) ) {
			$cloud_url = 'https://app.stylchat.com';
		}

		$state = wp_create_nonce( 'stylchat_oauth_state' );
		set_transient( 'stylchat_oauth_state_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS );

		$return_url = add_query_arg(
			array(
				'page'            => 'stylchat-dashboard',
				'stylchat_action' => 'oauth_return',
			),
			admin_url( function_exists( 'WC' ) ? 'admin.php' : 'options-general.php' )
		);

		return add_query_arg(
			array(
				'store_url'  => home_url(),
				'return_url' => rawurlencode( $return_url ),
				'state'      => $state,
				'app_name'   => rawurlencode( get_bloginfo( 'name' ) ),
				'platform'   => 'woocommerce',
			),
			$cloud_url . '/oauth/woocommerce/connect'
		);
	}

	private function can_manage_stylchat() {
		$capability = function_exists( 'WC' ) ? 'manage_woocommerce' : 'manage_options';
		return current_user_can( $capability );
	}

	/**
	 * Handle redirect back from Stylchat Cloud in admin.
	 */
	public function handle_auth_return() {
		// This is a redirect back from app.stylchat.com, so a WP nonce can't
		// ride along. CSRF protection is the one-time per-user `state`
		// transient checked below, plus the capability check.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! is_admin() || ! isset( $_GET['stylchat_action'] ) || 'oauth_return' !== $_GET['stylchat_action'] ) {
			return;
		}

		if ( ! $this->can_manage_stylchat() ) {
			wp_die( esc_html__( 'Unauthorized access.', 'stylchat-for-woocommerce' ) );
		}

		$state       = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$saved_state = get_transient( 'stylchat_oauth_state_' . get_current_user_id() );

		if ( empty( $state ) || ! is_string( $saved_state ) || ! hash_equals( $saved_state, $state ) ) {
			Stylchat_Logger::error( 'OAuth state nonce mismatch during authentication return.', 'stylchat-auth' );
			set_transient(
				'stylchat_admin_notice',
				array(
					'type'    => 'error',
					'message' => __( 'Authentication failed: Invalid security state. Please try connecting again.', 'stylchat-for-woocommerce' ),
				),
				60
			);
			wp_safe_redirect( admin_url( 'admin.php?page=stylchat-dashboard' ) );
			exit;
		}

		delete_transient( 'stylchat_oauth_state_' . get_current_user_id() );

		$widget_id = isset( $_GET['widget_id'] ) ? sanitize_text_field( wp_unslash( $_GET['widget_id'] ) ) : '';
		$code      = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// The URL carries only a one-time code; the long-lived token is fetched
		// server-side so it never lands in browser history or access logs.
		// The widget ID ends up in request headers and front-end config: same shape as the manual form accepts.
		$token = ( preg_match( '/^[A-Za-z0-9-]{8,64}$/', $widget_id ) && '' !== $code ) ? self::exchange_code( $widget_id, $code ) : '';
		if ( '' === $token ) {
			Stylchat_Logger::error( 'OAuth return could not be completed (missing widget_id/code or exchange failed).', 'stylchat-auth' );
			set_transient(
				'stylchat_admin_notice',
				array(
					'type'    => 'error',
					'message' => __( 'Could not complete the connection with Stylchat. Please try connecting again.', 'stylchat-for-woocommerce' ),
				),
				60
			);
			wp_safe_redirect( admin_url( 'admin.php?page=stylchat-dashboard' ) );
			exit;
		}

		update_option( 'stylchat_connected', true );
		update_option( 'stylchat_widget_id', $widget_id );
		update_option( 'stylchat_access_token', $token, false );

		Stylchat_Logger::info( 'Successfully connected store with Widget ID: ' . $widget_id, 'stylchat-auth' );

		// Initiate initial catalog sync in background
		if ( class_exists( 'Stylchat_Sync' ) ) {
			Stylchat_Sync::start_catalog_sync();
		}

		// Close popup if loaded in window popup
		wp_register_script( 'stylchat-oauth-return', STYLCHAT_WC_URL . 'assets/js/stylchat-oauth-return.js', array(), STYLCHAT_WC_VERSION, true );
		wp_add_inline_script(
			'stylchat-oauth-return',
			'window.stylchatOauthReturn = ' . wp_json_encode( array( 'redirect' => esc_url_raw( admin_url( 'admin.php?page=stylchat-dashboard' ) ) ) ) . ';',
			'before'
		);
		echo '<!DOCTYPE html><html><body><p>' . esc_html__( 'Connected successfully! Redirecting...', 'stylchat-for-woocommerce' ) . '</p>';
		wp_print_scripts( 'stylchat-oauth-return' );
		echo '</body></html>';
		exit;
	}

	/**
	 * Redeem the connect page's one-time code for this store's access token.
	 *
	 * @param string $widget_id Widget the merchant picked.
	 * @param string $code      One-time code from the return URL.
	 * @return string Token, or '' on any failure.
	 */
	private static function exchange_code( $widget_id, $code ) {
		$response = wp_remote_post(
			untrailingslashit( get_option( 'stylchat_api_base', 'https://api.stylchat.com' ) ) . '/v1/integrations/woocommerce/exchange',
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'code'      => $code,
						'widget_id' => $widget_id,
						'store_url' => home_url(),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			Stylchat_Logger::error( 'Code exchange failed: ' . $response->get_error_message(), 'stylchat-auth' );
			return '';
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status || ! is_array( $body ) || empty( $body['token'] ) || ! preg_match( '/^[a-f0-9]{64}$/', $body['token'] ) ) {
			Stylchat_Logger::error( sprintf( 'Code exchange rejected (HTTP %d).', $status ), 'stylchat-auth' );
			return '';
		}

		return $body['token'];
	}

	/**
	 * Disconnect store from Stylchat.
	 */
	public function handle_disconnect() {
		if ( ! $this->can_manage_stylchat() ) {
			wp_die( esc_html__( 'Unauthorized.', 'stylchat-for-woocommerce' ) );
		}

		check_admin_referer( 'stylchat_disconnect_action' );

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'stylchat_process_catalog_batch' );
			as_unschedule_all_actions( 'stylchat_flush_pending' );
			as_unschedule_all_actions( 'stylchat_sync_watchdog' );
		}

		self::revoke_remote_connection();

		Stylchat_Queue::clear();
		delete_option( 'stylchat_sync_blocked' );
		update_option( 'stylchat_connected', false );
		delete_option( 'stylchat_widget_id' );
		delete_option( 'stylchat_access_token' );

		// Clear sync status
		update_option(
			'stylchat_sync_status',
			array(
				'status'          => 'idle',
				'total_products'  => 0,
				'synced_products' => 0,
				'last_synced_at'  => null,
				'last_error'      => null,
			)
		);

		Stylchat_Logger::info( 'Store disconnected from Stylchat.', 'stylchat-auth' );

		set_transient(
			'stylchat_admin_notice',
			array(
				'type'    => 'success',
				'message' => __( 'Store successfully disconnected from Stylchat.', 'stylchat-for-woocommerce' ),
			),
			60
		);

		wp_safe_redirect( admin_url( 'admin.php?page=stylchat-dashboard' ) );
		exit;
	}

	/**
	 * Tell Stylchat to drop this store's token and synced catalog. Best effort:
	 * disconnecting locally must work even when Stylchat is unreachable.
	 */
	public static function revoke_remote_connection() {
		$token = get_option( 'stylchat_access_token', '' );
		if ( '' === $token ) {
			return;
		}

		$response = wp_remote_post(
			untrailingslashit( get_option( 'stylchat_api_base', 'https://api.stylchat.com' ) ) . '/v1/integrations/woocommerce/catalog/disconnect',
			array(
				'timeout' => 5,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $token,
					'X-Widget-ID'   => get_option( 'stylchat_widget_id', '' ),
				),
				'body'    => '{}',
			)
		);

		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( 204 !== $code ) {
			Stylchat_Logger::warning( sprintf( 'Could not revoke the store token at Stylchat (HTTP %d).', $code ), 'stylchat-auth' );
		}
	}

	/**
	 * Handle direct manual Widget ID connection (for development or staging).
	 */
	public function handle_manual_connect() {
		if ( ! $this->can_manage_stylchat() ) {
			wp_die( esc_html__( 'Unauthorized.', 'stylchat-for-woocommerce' ) );
		}

		check_admin_referer( 'stylchat_manual_connect_action', 'stylchat_nonce' );

		$widget_id = isset( $_POST['widget_id'] ) ? sanitize_text_field( wp_unslash( $_POST['widget_id'] ) ) : '';
		if ( ! preg_match( '/^[A-Za-z0-9-]{8,64}$/', $widget_id ) ) {
			set_transient(
				'stylchat_admin_notice',
				array(
					'type'    => 'error',
					'message' => __( 'That does not look like a Stylchat Widget ID. Copy it again from your Stylchat dashboard.', 'stylchat-for-woocommerce' ),
				),
				60
			);
			wp_safe_redirect( admin_url( 'admin.php?page=stylchat-dashboard' ) );
			exit;
		}

		update_option( 'stylchat_connected', true );
		update_option( 'stylchat_widget_id', $widget_id );
		// A manual connection has no catalog token; drop any left by an earlier 1-click connect.
		delete_option( 'stylchat_access_token' );
		Stylchat_Queue::clear();
		delete_option( 'stylchat_sync_blocked' );

		Stylchat_Logger::info( 'Store manually connected with Widget ID: ' . $widget_id, 'stylchat-auth' );

		set_transient(
			'stylchat_admin_notice',
			array(
				'type'    => 'success',
				/* translators: %s: Stylchat widget ID. */
				'message' => sprintf( __( 'Widget ID %s saved. The chat widget is live, but catalog sync needs "Connect with Stylchat".', 'stylchat-for-woocommerce' ), $widget_id ),
			),
			60
		);

		wp_safe_redirect( admin_url( 'admin.php?page=stylchat-dashboard' ) );
		exit;
	}
}
