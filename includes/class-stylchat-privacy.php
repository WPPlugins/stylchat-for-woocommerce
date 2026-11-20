<?php
/**
 * GDPR & Privacy Compliance integration.
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Stylchat_Privacy {

	public function init() {
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_data_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_data_eraser' ) );
	}

	/**
	 * Suggest privacy policy text to site admin.
	 */
	public function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = __(
			'This site uses the Stylchat AI chat widget, operated by Trailops LLC, to provide shopping assistance and customer service. When the widget loads, your IP address and browser user agent are sent to Stylchat. Messages you type in the chat, including any personal details you choose to share, are processed and stored by Stylchat for up to 6 months. Order status lookups check the order number and billing email you enter against this store; if lookups for an order are paused after repeated failed attempts, a matching lookup emails the order status to its billing address instead. Local scheduled email jobs store order IDs and keyed hashes of lookup email addresses, and WooCommerce logs may contain order IDs. The Stylchat personal data exporter reports an existing WordPress account email and the service provider; it does not export chat conversations, scheduled jobs, or logs. The Stylchat eraser provides information only and does not delete local records or conversations held by Stylchat. Contact the site administrator about local records and Stylchat about access to or deletion of hosted conversations. See the Stylchat privacy policy: https://www.stylchat.com/privacy',
			'stylchat-for-woocommerce'
		);

		wp_add_privacy_policy_content( 'Stylchat for WooCommerce', wp_kses_post( wpautop( $content, false ) ) );
	}

	/**
	 * Register personal data exporter.
	 *
	 * @param array $exporters
	 * @return array
	 */
	public function register_data_exporter( $exporters ) {
		$exporters['stylchat-customer-data'] = array(
			'exporter_friendly_name' => __( 'Stylchat Customer Data', 'stylchat-for-woocommerce' ),
			'callback'               => array( $this, 'export_customer_data' ),
		);
		return $exporters;
	}

	/**
	 * Export customer data callback.
	 *
	 * @param string $email_address
	 * @param int    $page
	 * @return array
	 */
	public function export_customer_data( $email_address, $page = 1 ) {
		$data_to_export = array();

		// Report existing account metadata, not chat conversations, scheduled jobs, or logs.
		$user = get_user_by( 'email', $email_address );
		if ( $user ) {
			$data_to_export[] = array(
				'group_id'    => 'stylchat_data',
				'group_label' => __( 'Stylchat Account Information', 'stylchat-for-woocommerce' ),
				'item_id'     => 'user-' . $user->ID,
				'data'        => array(
					array(
						'name'  => __( 'Customer Email', 'stylchat-for-woocommerce' ),
						'value' => $email_address,
					),
					array(
						'name'  => __( 'Service Provider', 'stylchat-for-woocommerce' ),
						'value' => 'Stylchat AI Cloud',
					),
					array(
						'name'  => __( 'Export Scope', 'stylchat-for-woocommerce' ),
						'value' => __( 'This export reports your existing WordPress account email and the Stylchat service provider only. It does not include chat conversations, scheduled email jobs, or WooCommerce logs. Contact the site administrator about local records and Stylchat about hosted conversations.', 'stylchat-for-woocommerce' ),
					),
				),
			);
		}

		return array(
			'data' => $data_to_export,
			'done' => true,
		);
	}

	/**
	 * Register personal data eraser.
	 *
	 * @param array $erasers
	 * @return array
	 */
	public function register_data_eraser( $erasers ) {
		$erasers['stylchat-customer-data'] = array(
			'eraser_friendly_name' => __( 'Stylchat Customer Data', 'stylchat-for-woocommerce' ),
			'callback'             => array( $this, 'erase_customer_data' ),
		);
		return $erasers;
	}

	/**
	 * Erase customer data callback.
	 *
	 * @param string $email_address
	 * @param int    $page
	 * @return array
	 */
	public function erase_customer_data( $email_address, $page = 1 ) {
		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array( __( 'Stylchat scheduled email jobs store order IDs and keyed hashes of lookup email addresses locally, and WooCommerce logs may contain order IDs. This eraser provides information only: it does not delete these local records, WooCommerce orders, or chat conversations held by Stylchat. Contact the site administrator about local records and Stylchat to request access to or deletion of hosted conversations.', 'stylchat-for-woocommerce' ) ),
			'done'           => true,
		);
	}
}
