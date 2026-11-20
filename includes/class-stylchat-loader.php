<?php
/**
 * Register all actions and filters for the plugin.
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Stylchat_Loader {

	/**
	 * Run all subsystem orchestrations.
	 */
	public function run() {
		// Developer extensibility hooks.
		Stylchat_Hooks::init();

		// Privacy & GDPR exporter / eraser.
		$privacy = new Stylchat_Privacy();
		$privacy->init();

		// OAuth Handshake & Token Management.
		$oauth = new Stylchat_OAuth();
		$oauth->init();

		// Sync queue table (created or upgraded when the schema version changes).
		Stylchat_Queue::maybe_install();

		// REST Endpoints.
		$rest = new Stylchat_REST();
		$rest->init();

		// Frontend Widget & Store Context.
		$widget = new Stylchat_Widget();
		$widget->init();

		// Catalog Sync (Action Scheduler & Hooks).
		$sync = new Stylchat_Sync();
		$sync->init();

		// Chat-assisted orders (reported to Stylchat revenue analytics).
		require_once __DIR__ . '/class-stylchat-orders.php';
		$orders = new Stylchat_Orders();
		$orders->init();

		// Admin Pages & Settings (Backend only).
		if ( is_admin() ) {
			$admin = new Stylchat_Admin();
			$admin->init();

			$settings = new Stylchat_Settings();
			$settings->init();
		}
	}
}
