<?php
/**
 * Developer extensibility hooks and filters.
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Stylchat_Hooks {

	/**
	 * Register defaults or initialize developer hook interfaces.
	 */
	public static function init() {
		// Allows developers to hook in early if needed.
		do_action( 'stylchat_loaded' );
	}

	/**
	 * Filter product payload before synchronization.
	 *
	 * @param array      $payload Product normalized array.
	 * @param WC_Product $product WooCommerce product object.
	 * @return array
	 */
	public static function filter_product_sync_data( $payload, $product ) {
		return apply_filters( 'stylchat_product_sync_data', $payload, $product );
	}

	/**
	 * Filter frontend widget context data.
	 *
	 * @param array $context Current page context for JS.
	 * @return array
	 */
	public static function filter_widget_context( $context ) {
		return apply_filters( 'stylchat_widget_context', $context );
	}

	/**
	 * Filter catalog batch size.
	 *
	 * @param int $default_size
	 * @return int
	 */
	public static function get_batch_size( $default_size = 50 ) {
		$configured_size = (int) get_option( 'stylchat_batch_size', $default_size );
		// The ingest API accepts at most 250 products per batch.
		return max( 10, min( 250, (int) apply_filters( 'stylchat_sync_batch_size', $configured_size ) ) );
	}
}
