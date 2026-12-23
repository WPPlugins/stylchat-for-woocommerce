<?php
/**
 * WooCommerce Settings tab integration.
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Stylchat_Settings {

	public function init() {
		add_filter( 'woocommerce_settings_tabs_array', array( $this, 'add_settings_tab' ), 50 );
		add_action( 'woocommerce_settings_tabs_stylchat', array( $this, 'render_settings_tab' ) );
		add_action( 'woocommerce_update_options_stylchat', array( $this, 'save_settings' ) );
	}

	/**
	 * Add Stylchat tab to WooCommerce settings.
	 */
	public function add_settings_tab( $tabs ) {
		$tabs['stylchat'] = __( 'Stylchat AI', 'stylchat-for-woocommerce' );
		return $tabs;
	}

	/**
	 * Define all settings fields.
	 */
	public function get_settings() {
		$settings = array(
			array(
				'title' => __( 'E-Commerce Features', 'stylchat-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Control how the AI interacts with your storefront.', 'stylchat-for-woocommerce' ),
				'id'    => 'stylchat_feature_options',
			),
			array(
				'title'   => __( 'In-Chat Add to Cart', 'stylchat-for-woocommerce' ),
				'desc'    => __( 'Allow customers to add recommended products directly to their cart from the chat conversation.', 'stylchat-for-woocommerce' ),
				'id'      => 'stylchat_enable_add_to_cart',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'stylchat_feature_options',
			),
			array(
				'title' => __( 'Catalog Sync Configuration', 'stylchat-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Fine-tune background catalog synchronization performance.', 'stylchat-for-woocommerce' ),
				'id'    => 'stylchat_sync_options',
			),
			array(
				'title'             => __( 'Batch Size', 'stylchat-for-woocommerce' ),
				'desc'              => __( 'Number of products processed per Action Scheduler job (10 - 250). Lower values reduce server memory usage on shared hosting.', 'stylchat-for-woocommerce' ),
				'id'                => 'stylchat_batch_size',
				'type'              => 'number',
				'default'           => 50,
				'custom_attributes' => array(
					'min'  => 10,
					'max'  => 250,
					'step' => 10,
				),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'stylchat_sync_options',
			),
			array(
				'title' => __( 'Privacy & Consent', 'stylchat-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Customer data protection and consent settings.', 'stylchat-for-woocommerce' ),
				'id'    => 'stylchat_privacy_options',
			),
			array(
				'title'   => __( 'Consent integration', 'stylchat-for-woocommerce' ),
				'id'      => 'stylchat_consent_mode',
				'type'    => 'select',
				'default' => 'auto',
				'options' => array(
					'auto'           => __( 'Automatic (recommended)', 'stylchat-for-woocommerce' ),
					'wp_consent_api' => __( 'WP Consent API (site banner)', 'stylchat-for-woocommerce' ),
					'custom' => __( 'Custom banner integration', 'stylchat-for-woocommerce' ),
					'builtin' => __( 'Stylchat built-in consent', 'stylchat-for-woocommerce' ),
				),
				'desc' => __( 'Automatic uses your consent banner when it supports WP Consent API (or CookieYes), and otherwise shows a "Load chat assistant" button so shoppers can opt in. External integrations keep chat blocked until explicit consent arrives. They never show a second prompt. WP Consent API must be connected to your banner; installing it alone is insufficient. Custom integrations require an adapter; see consent-integration.md in the plugin.', 'stylchat-for-woocommerce' ),
			),
			array(
				'title' => __( 'Consent category', 'stylchat-for-woocommerce' ),
				'id' => 'stylchat_consent_category',
				'type' => 'select',
				'default' => 'marketing',
				'options' => array(
					'marketing' => __( 'Marketing', 'stylchat-for-woocommerce' ),
					'statistics' => __( 'Statistics', 'stylchat-for-woocommerce' ),
					'preferences' => __( 'Preferences', 'stylchat-for-woocommerce' ),
				),
				'desc' => __( 'Choose the category under which your banner discloses the Stylchat service. An explicit allow is required.', 'stylchat-for-woocommerce' ),
			),
			array(
				'title'   => __( 'Show Widget Credit', 'stylchat-for-woocommerce' ),
				'desc'    => __( 'Show the widget footer credit and link on this WordPress site. Off by default; the chat works without it.', 'stylchat-for-woocommerce' ),
				'id'      => 'stylchat_show_widget_credit',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'stylchat_privacy_options',
			),
		);

		return apply_filters( 'stylchat_get_settings', $settings );
	}

	/**
	 * Render settings fields.
	 */
	public function render_settings_tab() {
		woocommerce_admin_fields( $this->get_settings() );

		// Provide direct shortcut link to logs.
		$log_url = admin_url( 'admin.php?page=wc-status&tab=logs' );
		echo '<div class="stylchat-logs-shortcut" style="margin-top:20px; padding:15px; background:#f9f9f9; border-left:4px solid #6366f1;">';
		echo '<h4>' . esc_html__( 'Troubleshooting & Logs', 'stylchat-for-woocommerce' ) . '</h4>';
		echo '<p>' . esc_html__( 'Stylchat writes detailed activity records to WooCommerce Logger.', 'stylchat-for-woocommerce' ) . ' ';
		echo '<a href="' . esc_url( $log_url ) . '" class="button button-secondary">' . esc_html__( 'View WooCommerce Logs', 'stylchat-for-woocommerce' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * Save settings fields.
	 */
	public function save_settings() {
		woocommerce_update_options( $this->get_settings() );
	}
}
