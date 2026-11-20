<?php
/**
 * Stylchat Uninstall
 *
 * Fired when the plugin is uninstalled via WordPress Admin.
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Cancel all scheduled Action Scheduler sync tasks.
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'stylchat_process_catalog_batch' );
	as_unschedule_all_actions( 'stylchat_flush_pending' );
	as_unschedule_all_actions( 'stylchat_sync_watchdog' );
	as_unschedule_all_actions( 'stylchat_email_order_status' );
}

// Revoke the store token at Stylchat (best effort), then forget it.
$stylchat_token = get_option( 'stylchat_access_token', '' );
if ( '' !== $stylchat_token ) {
	wp_remote_post(
		untrailingslashit( get_option( 'stylchat_api_base', 'https://api.stylchat.com' ) ) . '/v1/integrations/woocommerce/catalog/disconnect',
		array(
			'timeout' => 5,
			'headers' => array(
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $stylchat_token,
				'X-Widget-ID'   => get_option( 'stylchat_widget_id', '' ),
			),
			'body'    => '{}',
		)
	);
}

// Delete options.
$stylchat_options = array(
	'stylchat_connected',
	'stylchat_widget_id',
	'stylchat_access_token',
	'stylchat_api_base',
	'stylchat_sync_status',
	'stylchat_enable_add_to_cart',
	'stylchat_batch_size',
	'stylchat_require_cookie_consent',
	'stylchat_consent_mode',
	'stylchat_consent_category',
	'stylchat_show_widget_credit',
	'stylchat_pending_products',
	'stylchat_sync_blocked',
	'stylchat_db_version',
);

foreach ( $stylchat_options as $stylchat_option ) {
	delete_option( $stylchat_option );
}

// Delete transients.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off cleanup on uninstall; no API deletes transients by prefix.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%stylchat_prod_ctx_%' OR option_name LIKE '%stylchat_rl_%' OR option_name LIKE '%stylchat_oauth_state_%' OR option_name LIKE '%stylchat_admin_notice%' OR option_name LIKE '%stylchat_mail_%'" );

// The sync queue table (Stylchat_Queue; the plugin isn't loaded during uninstall).
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- dropping the plugin's own table on uninstall.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}stylchat_sync_queue" );
