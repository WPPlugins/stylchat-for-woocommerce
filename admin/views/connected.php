<?php
/**
 * Admin view: Connected Dashboard
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$stylchat_is_wc_active = function_exists( 'WC' );
$stylchat_widget_id    = get_option( 'stylchat_widget_id', 'Not Configured' );
// A sync error can be recorded before any full sync wrote the other keys.
$stylchat_sync_status    = wp_parse_args(
	(array) get_option( 'stylchat_sync_status', array() ),
	array(
		'status'          => 'idle',
		'total_products'  => 0,
		'synced_products' => 0,
		'last_synced_at'  => null,
		'last_error'      => null,
	)
);
$stylchat_has_token      = '' !== get_option( 'stylchat_access_token', '' );
$stylchat_disconnect_url = wp_nonce_url( admin_url( 'admin-post.php?action=stylchat_disconnect' ), 'stylchat_disconnect_action' );
?>
<div class="stylchat-dashboard-container">
	<div class="stylchat-header">
		<div class="stylchat-header-title">
			<h2><?php esc_html_e( 'Stylchat AI Assistant', 'stylchat-for-woocommerce' ); ?></h2>
			<span class="stylchat-status-pill stylchat-status-connected">
				<span class="stylchat-status-dot"></span>
				<?php esc_html_e( 'Connected & Active', 'stylchat-for-woocommerce' ); ?>
			</span>
		</div>
		<div class="stylchat-header-actions">
			<?php if ( $stylchat_is_wc_active ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=stylchat' ) ); ?>" class="button button-secondary">
					<span class="dashicons dashicons-admin-generic"></span>
					<?php esc_html_e( 'Settings', 'stylchat-for-woocommerce' ); ?>
				</a>
			<?php endif; ?>
		</div>
	</div>

	<div class="stylchat-cards-grid" style="<?php echo esc_attr( ! $stylchat_is_wc_active ? 'grid-template-columns: 1fr;' : '' ); ?>">
		<!-- Integration Status Card -->
		<div class="stylchat-card">
			<h3><?php echo $stylchat_is_wc_active ? esc_html__( 'Store Connection', 'stylchat-for-woocommerce' ) : esc_html__( 'Website Connection', 'stylchat-for-woocommerce' ); ?></h3>
			<table class="stylchat-info-table">
				<tr>
					<th><?php esc_html_e( 'Widget ID:', 'stylchat-for-woocommerce' ); ?></th>
					<td><code><?php echo esc_html( $stylchat_widget_id ); ?></code></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Widget Script:', 'stylchat-for-woocommerce' ); ?></th>
					<td><span class="stylchat-badge-success"><?php esc_html_e( 'Auto-Injected', 'stylchat-for-woocommerce' ); ?></span></td>
				</tr>
				<?php if ( $stylchat_is_wc_active ) : ?>
					<tr>
						<th><?php esc_html_e( 'Cart Bridge:', 'stylchat-for-woocommerce' ); ?></th>
						<td><span class="stylchat-badge-success"><?php esc_html_e( 'AJAX Enabled', 'stylchat-for-woocommerce' ); ?></span></td>
					</tr>
				<?php endif; ?>
			</table>
		</div>

		<?php if ( $stylchat_is_wc_active ) : ?>
			<!-- Catalog Synchronization Card (WooCommerce Only) -->
			<div class="stylchat-card" id="stylchat-sync-card">
				<h3><?php esc_html_e( 'Catalog Synchronization', 'stylchat-for-woocommerce' ); ?></h3>
				<div class="stylchat-sync-stats">
					<div class="stylchat-stat-box">
						<span class="stylchat-stat-number" id="stylchat-stat-synced"><?php echo (int) $stylchat_sync_status['synced_products']; ?></span>
						<span class="stylchat-stat-label"><?php esc_html_e( 'Products Synced', 'stylchat-for-woocommerce' ); ?></span>
					</div>
					<div class="stylchat-stat-box">
						<span class="stylchat-stat-number" id="stylchat-stat-total"><?php echo (int) $stylchat_sync_status['total_products']; ?></span>
						<span class="stylchat-stat-label"><?php esc_html_e( 'Total in Store', 'stylchat-for-woocommerce' ); ?></span>
					</div>
				</div>

				<div class="stylchat-progress-bar-container">
					<?php
					$stylchat_total  = (int) $stylchat_sync_status['total_products'];
					$stylchat_synced = (int) $stylchat_sync_status['synced_products'];
					$stylchat_pct    = ( $stylchat_total > 0 ) ? min( 100, round( ( $stylchat_synced / $stylchat_total ) * 100 ) ) : 0;
					?>
					<div class="stylchat-progress-bar" id="stylchat-progress-bar" style="width: <?php echo esc_attr( $stylchat_pct ); ?>%;"></div>
				</div>
				<div class="stylchat-sync-meta">
					<span id="stylchat-sync-status-text">
						<?php
						if ( ! $stylchat_has_token ) {
							esc_html_e( 'Catalog sync is off: this site was connected with a Widget ID. Disconnect and use "Connect with Stylchat" to sync products.', 'stylchat-for-woocommerce' );
						} elseif ( 'error' === $stylchat_sync_status['status'] && ! empty( $stylchat_sync_status['last_error'] ) ) {
							echo esc_html( $stylchat_sync_status['last_error'] );
						} elseif ( 'syncing' === $stylchat_sync_status['status'] ) {
							esc_html_e( 'Sync in progress...', 'stylchat-for-woocommerce' );
						} elseif ( ! empty( $stylchat_sync_status['last_synced_at'] ) ) {
							/* translators: %s: Human time diff */
							printf( esc_html__( 'Last synced: %s ago', 'stylchat-for-woocommerce' ), esc_html( human_time_diff( strtotime( $stylchat_sync_status['last_synced_at'] ) ) ) );
						} else {
							esc_html_e( 'Ready to sync', 'stylchat-for-woocommerce' );
						}
						?>
					</span>
					<button type="button" class="button button-primary" id="stylchat-resync-btn"<?php disabled( ! $stylchat_has_token ); ?>>
						<span class="dashicons dashicons-update"></span>
						<?php esc_html_e( 'Re-sync Catalog', 'stylchat-for-woocommerce' ); ?>
					</button>
				</div>
			</div>
		<?php endif; ?>
	</div>

	<?php if ( ! $stylchat_is_wc_active ) : ?>
		<div class="stylchat-card">
			<h3><?php esc_html_e( 'Privacy', 'stylchat-for-woocommerce' ); ?></h3>
			<form method="post" action="options.php">
				<?php settings_fields( 'stylchat_general' ); ?>
				<label>
					<input type="hidden" name="stylchat_show_widget_credit" value="no" />
					<input type="checkbox" name="stylchat_show_widget_credit" value="yes" <?php checked( 'yes', get_option( 'stylchat_show_widget_credit', 'no' ) ); ?> />
					<?php esc_html_e( 'Show the widget footer credit and link on this WordPress site. Off by default; the chat works without it.', 'stylchat-for-woocommerce' ); ?>
				</label>
				<?php submit_button( __( 'Save', 'stylchat-for-woocommerce' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
	<?php endif; ?>

	<!-- Danger Zone / Disconnect -->
	<div class="stylchat-card stylchat-danger-card">
		<h3><?php esc_html_e( 'Disconnect Stylchat', 'stylchat-for-woocommerce' ); ?></h3>
		<p>
			<?php
			if ( $stylchat_is_wc_active ) {
				esc_html_e( 'Disconnecting removes the Widget ID and access token from this site and immediately deactivates the chat widget on your storefront.', 'stylchat-for-woocommerce' );
			} else {
				esc_html_e( 'Disconnecting will remove your widget ID and immediately deactivate the chat widget on your website.', 'stylchat-for-woocommerce' );
			}
			?>
		</p>
		<a href="<?php echo esc_url( $stylchat_disconnect_url ); ?>" class="button button-link-delete" id="stylchat-disconnect-btn">
			<?php echo $stylchat_is_wc_active ? esc_html__( 'Disconnect Store', 'stylchat-for-woocommerce' ) : esc_html__( 'Disconnect Site', 'stylchat-for-woocommerce' ); ?>
		</a>
	</div>
</div>
