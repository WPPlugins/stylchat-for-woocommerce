<?php
/**
 * Admin view: Disconnected (1-Click Onboarding)
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$stylchat_is_wc_active = function_exists( 'WC' );
$stylchat_connect_url  = Stylchat_OAuth::get_connect_url();
?>
<div class="stylchat-card stylchat-onboarding-hero">
	<div class="stylchat-hero-content">
		<div class="stylchat-badge"><?php esc_html_e( 'Stylchat for WooCommerce', 'stylchat-for-woocommerce' ); ?></div>
		<h1>
			<?php
			if ( $stylchat_is_wc_active ) {
				esc_html_e( 'Supercharge your store with Stylchat AI', 'stylchat-for-woocommerce' );
			} else {
				esc_html_e( 'Supercharge your website with Stylchat AI', 'stylchat-for-woocommerce' );
			}
			?>
		</h1>
		<p class="stylchat-subtitle">
			<?php
			if ( $stylchat_is_wc_active ) {
				esc_html_e( 'Add AI chat, in-chat add-to-cart, and order lookup. Product catalog sync requires a Managed Starter or Pro plan.', 'stylchat-for-woocommerce' );
			} else {
				esc_html_e( 'Turn visitors into engaged customers with intelligent 24/7 AI chat, automated lead capture, and instant answers about your services.', 'stylchat-for-woocommerce' );
			}
			?>
		</p>

		<div class="stylchat-features-grid">
			<?php if ( $stylchat_is_wc_active ) : ?>
				<div class="stylchat-feature-item">
					<span class="dashicons dashicons-products"></span>
					<h3><?php esc_html_e( 'Live Catalog Sync', 'stylchat-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'Available with a connected Managed Starter or Pro plan. Syncs WooCommerce products, variations, and stock status.', 'stylchat-for-woocommerce' ); ?></p>
				</div>
				<div class="stylchat-feature-item">
					<span class="dashicons dashicons-cart"></span>
					<h3><?php esc_html_e( 'In-Chat Add to Cart', 'stylchat-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'Customers can add recommended products straight to their cart without leaving the conversation.', 'stylchat-for-woocommerce' ); ?></p>
				</div>
				<div class="stylchat-feature-item">
					<span class="dashicons dashicons-location-alt"></span>
					<h3><?php esc_html_e( 'Instant Order Tracking', 'stylchat-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'Securely delivers real-time shipping updates and order status directly inside the chat window.', 'stylchat-for-woocommerce' ); ?></p>
				</div>
			<?php else : ?>
				<div class="stylchat-feature-item">
					<span class="dashicons dashicons-format-chat"></span>
					<h3><?php esc_html_e( 'Instant 24/7 Support', 'stylchat-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'Engage visitors immediately, answer complex inquiries, and guide them across your website.', 'stylchat-for-woocommerce' ); ?></p>
				</div>
				<div class="stylchat-feature-item">
					<span class="dashicons dashicons-id-alt"></span>
					<h3><?php esc_html_e( 'Automated Lead Capture', 'stylchat-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'Collect qualified contact details and inquiries directly through customizable chat flows.', 'stylchat-for-woocommerce' ); ?></p>
				</div>
				<div class="stylchat-feature-item">
					<span class="dashicons dashicons-admin-appearance"></span>
					<h3><?php esc_html_e( 'Full Brand Customization', 'stylchat-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'Matches your website colors, typography, avatar, and style effortlessly from your cloud dashboard.', 'stylchat-for-woocommerce' ); ?></p>
				</div>
			<?php endif; ?>
		</div>

		<div class="stylchat-action-container">
			<a href="<?php echo esc_url( $stylchat_connect_url ); ?>" id="stylchat-connect-btn" class="button button-primary button-hero stylchat-connect-btn">
				<span class="dashicons dashicons-admin-links"></span>
				<?php esc_html_e( 'Connect with Stylchat', 'stylchat-for-woocommerce' ); ?>
			</a>
			<p class="stylchat-subtext">
				<?php
				if ( $stylchat_is_wc_active ) {
					esc_html_e( 'No API keys required. You sign in to Stylchat and choose a widget; this site then receives a private access token.', 'stylchat-for-woocommerce' );
				} else {
					esc_html_e( 'Connect securely to deploy your AI chat assistant in seconds.', 'stylchat-for-woocommerce' );
				}
				?>
			</p>

			<div class="stylchat-manual-toggle-wrap" style="margin-top: 24px; padding-top: 16px; border-top: 1px dashed #cbd5e1;">
				<details>
					<summary style="cursor: pointer; font-size: 13px; color: #64748b;">
						<?php esc_html_e( 'Testing on localhost or manual setup? Enter Widget ID directly', 'stylchat-for-woocommerce' ); ?>
					</summary>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 12px; display: inline-flex; gap: 8px; align-items: center;">
						<?php wp_nonce_field( 'stylchat_manual_connect_action', 'stylchat_nonce' ); ?>
						<input type="hidden" name="action" value="stylchat_manual_connect" />
						<input type="text" name="widget_id" placeholder="e.g. 92be7f0c-555c-4120-9dd8-..." required style="width: 280px;" />
						<button type="submit" class="button button-secondary">
							<?php esc_html_e( 'Save & Connect', 'stylchat-for-woocommerce' ); ?>
						</button>
					</form>
				</details>
			</div>
		</div>
	</div>
</div>
