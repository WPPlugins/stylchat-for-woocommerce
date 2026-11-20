<?php
/**
 * Chat-assisted orders: credits an order to the chat when the shopper added
 * an item from the chat in the last 7 days.
 *
 * The bridge sets the `stylchat_chat` cookie ("<widget id>:<ms>") after an
 * in-chat add to cart. At checkout the tag is copied to the order and the
 * order id, total and currency are reported to Stylchat in the background.
 * Nothing that identifies the shopper is sent.
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tags and reports chat-assisted orders.
 */
class Stylchat_Orders {

	const COOKIE    = 'stylchat_chat';
	const META      = '_stylchat_chat_tag';
	const SEND_HOOK = 'stylchat_report_chat_order';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'woocommerce_checkout_order_created', array( $this, 'tag_order' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'tag_order' ) );
		add_action( self::SEND_HOOK, array( $this, 'report' ), 10, 2 );
	}

	/**
	 * A valid, fresh tag from the cookie, or ''.
	 *
	 * @param string $value Raw cookie value.
	 * @return string
	 */
	public static function valid_tag( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( ! preg_match( '/^([0-9a-f-]{36}):(\d{10,14})$/i', $value, $m ) ) {
			return '';
		}
		$age = time() - (int) floor( (int) $m[2] / 1000 );
		return ( $age >= -60 && $age <= 7 * DAY_IN_SECONDS ) ? $value : '';
	}

	/**
	 * Copy the chat tag to a new order and queue the report.
	 *
	 * @param WC_Order $order New order.
	 */
	public function tag_order( $order ) {
		if ( ! $order instanceof WC_Order || '' === get_option( 'stylchat_access_token', '' ) ) {
			return;
		}
		$tag = self::valid_tag( isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '' );
		if ( '' === $tag ) {
			return;
		}
		$order->update_meta_data( self::META, $tag );
		$order->save();
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE, '', time() - HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN );
		}
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::SEND_HOOK, array( $order->get_id() ), '', true );
		} else {
			$this->report( $order->get_id() );
		}
	}

	/**
	 * Send the order to Stylchat.
	 *
	 * @param int $order_id Order id.
	 */
	public function report( $order_id, $attempt = 0 ) {
		$order = wc_get_order( $order_id );
		$tag   = $order instanceof WC_Order ? (string) $order->get_meta( self::META ) : '';
		$token = (string) get_option( 'stylchat_access_token', '' );
		if ( '' === $tag || '' === $token ) {
			return;
		}
		$response = wp_remote_post(
			untrailingslashit( get_option( 'stylchat_api_base', 'https://api.stylchat.com' ) ) . '/v1/integrations/woocommerce/orders',
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $token,
				),
				'body'    => wp_json_encode(
					array(
						'order_id' => (string) $order->get_id(),
						'total'    => (float) $order->get_total(),
						'currency' => $order->get_currency(),
						'tag'      => $tag,
					)
				),
			)
		);
		$status = is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response );
		if ( $status >= 200 && $status < 300 ) {
			return;
		}
		Stylchat_Logger::warning( 'Chat order report failed: ' . ( is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . $status ), 'stylchat-sync' );
		// Retry temporary failures only, with a bounded exponential delay.
		// The API deduplicates reports by widget, store source and order id.
		$attempt = max( 0, (int) $attempt );
		if ( $attempt < 5 && ( 0 === $status || 408 === $status || 429 === $status || $status >= 500 ) ) {
			$args = array( $order_id, $attempt + 1 );
			$when = time() + MINUTE_IN_SECONDS * ( 2 ** $attempt );
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( $when, self::SEND_HOOK, $args, '', true );
			} else {
				wp_schedule_single_event( $when, self::SEND_HOOK, $args );
			}
		}
	}
}
