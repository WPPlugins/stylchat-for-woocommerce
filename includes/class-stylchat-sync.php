<?php
/**
 * Catalog Synchronization Engine (Action Scheduler & Real-Time Hooks).
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Stylchat_Sync {

	// Set to the HTTP status (401/402/403) when Stylchat refuses this store.
	const BLOCKED_OPTION = 'stylchat_sync_blocked';
	const BATCH_HOOK     = 'stylchat_process_catalog_batch';
	// Sends the rows in Stylchat_Queue.
	const FLUSH_HOOK = 'stylchat_flush_pending';
	// Runs hourly while there is sync work: recovers from a flush or batch that
	// died without rescheduling itself (fatal error, timeout). A single action that
	// re-arms itself only while busy, so it stops on its own when sync is idle.
	const WATCHDOG_HOOK = 'stylchat_sync_watchdog';
	// A flush sends at most one batch call (<=250 products) and one bulk delete
	// call (<=250 ids). The first flush waits a minute to coalesce a burst of
	// saves; while a backlog remains it runs every few seconds. Either way a store
	// stays far below Stylchat's 300 requests/min/shop cap (about 12 a minute).
	const FLUSH_DELAY         = 60;
	const FLUSH_BACKLOG_DELAY = 10;
	const DELETE_CHUNK        = 250;

	public function init() {
		// Action Scheduler jobs
		add_action( self::BATCH_HOOK, array( $this, 'process_batch' ) );
		add_action( self::FLUSH_HOOK, array( $this, 'flush_pending' ) );
		add_action( self::WATCHDOG_HOOK, array( $this, 'watchdog' ) );

		// Real-time lifecycle event hooks. Variations and stock belong to the parent's
		// payload, so they queue the parent. WooCommerce also re-saves the parent after
		// a variation change (deferred product sync); these hooks don't rely on that.
		foreach ( array(
			'woocommerce_new_product',
			'woocommerce_update_product',
			'woocommerce_new_product_variation',
			'woocommerce_update_product_variation',
			'woocommerce_product_set_stock',
			'woocommerce_variation_set_stock',
			'woocommerce_product_set_stock_status',
			'woocommerce_variation_set_stock_status',
		) as $hook ) {
			add_action( $hook, array( $this, 'on_product_change' ), 10, 1 );
		}
		add_action( 'transition_post_status', array( $this, 'on_status_change' ), 10, 3 );
		add_action( 'wp_trash_post', array( $this, 'on_product_delete' ), 10, 1 );
		add_action( 'before_delete_post', array( $this, 'on_product_delete' ), 10, 1 );
	}

	/**
	 * Initiate full store catalog synchronization in background.
	 */
	public static function start_catalog_sync() {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return false;
		}

		// Manual (Widget ID only) connections have no catalog token; Stylchat would reject every batch.
		if ( '' === get_option( 'stylchat_access_token', '' ) ) {
			return false;
		}

		// A manual re-sync (or a new connection) retries a store that was refused.
		delete_option( self::BLOCKED_OPTION );

		$total = (int) wp_count_posts( 'product' )->publish;

		update_option(
			'stylchat_sync_status',
			array(
				'status'          => 'syncing',
				'total_products'  => $total,
				'synced_products' => 0,
				'last_synced_at'  => null,
				'last_error'      => null,
			)
		);

		Stylchat_Logger::info( sprintf( 'Starting catalog sync for %d products.', $total ), 'stylchat-sync' );

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_unschedule_all_actions( self::BATCH_HOOK );
			as_enqueue_async_action( self::BATCH_HOOK, array( 'page' => 1 ) );
			self::ensure_watchdog();
		} else {
			// Fallback: immediate single-page execution if Action Scheduler not ready
			$sync = new self();
			$sync->process_batch( 1 );
		}

		return true;
	}

	/**
	 * Process a single batch of products via Action Scheduler.
	 *
	 * @param int $page
	 */
	public function process_batch( $page = 1 ) {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return;
		}

		$batch_size = Stylchat_Hooks::get_batch_size( 50 );
		$args       = array(
			'status'   => 'publish',
			'limit'    => $batch_size,
			'page'     => $page,
			'orderby'  => 'ID',
			'order'    => 'ASC',
			'paginate' => true,
		);

		$results  = wc_get_products( $args );
		$products = $results->products;
		$total    = $results->total;

		if ( empty( $products ) ) {
			// Past the last page: WooCommerce reports no total here, so keep the one from start_catalog_sync().
			$stored = get_option( 'stylchat_sync_status', array() );
			$this->finalize_sync( isset( $stored['total_products'] ) ? (int) $stored['total_products'] : (int) $total );
			return;
		}

		$payload_batch = array();
		foreach ( $products as $product ) {
			if ( ! self::is_syncable( $product ) ) {
				continue;
			}
			$normalized = $this->prepare_product( $product );
			if ( ! empty( $normalized ) ) {
				$payload_batch[] = $normalized;
			}
		}

		// Dispatch batch to Stylchat Cloud Ingestion API
		// Skipped (hidden/protected) products still count as processed so progress reaches the total.
		$result  = empty( $payload_batch ) ? array(
			'ok'    => true,
			'error' => '',
		) : $this->request( 'batch', array( 'products' => $payload_batch ) );
		$success = $result['ok'];

		$current_status = get_option( 'stylchat_sync_status', array() );
		$already_synced = isset( $current_status['synced_products'] ) ? (int) $current_status['synced_products'] : 0;
		$new_synced     = min( $total, $already_synced + count( $products ) );

		if ( $success ) {
			update_option(
				'stylchat_sync_status',
				array(
					'status'          => ( $new_synced >= $total ) ? 'synced' : 'syncing',
					'total_products'  => $total,
					'synced_products' => $new_synced,
					'last_synced_at'  => ( $new_synced >= $total ) ? current_time( 'mysql' ) : null,
					'last_error'      => null,
				)
			);

			Stylchat_Logger::info( sprintf( 'Synced batch page %d (%d/%d products).', $page, $new_synced, $total ), 'stylchat-sync' );

			if ( $new_synced < $total && function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( self::BATCH_HOOK, array( 'page' => $page + 1 ) );
			} elseif ( $new_synced >= $total ) {
				do_action( 'stylchat_after_catalog_synced', $total );
			}
		} else {
			// Rate limited: retry this page once Stylchat says the window has reset.
			if ( 429 === $result['code'] && function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( time() + max( self::FLUSH_DELAY, $result['retry_after'] ), self::BATCH_HOOK, array( 'page' => $page ) );
				Stylchat_Logger::warning( sprintf( 'Catalog sync page %d rate limited; retrying later.', $page ), 'stylchat-sync' );
				return;
			}

			// Stylchat refused this store (bad token, or no Starter/Pro plan): stop, don't keep trying.
			if ( $this->is_refusal( $result['code'] ) ) {
				$this->block_sync();
			}

			Stylchat_Logger::error( sprintf( 'Failed to dispatch batch page %d to Stylchat Cloud.', $page ), 'stylchat-sync' );
			update_option(
				'stylchat_sync_status',
				array(
					'status'          => 'error',
					'total_products'  => $total,
					'synced_products' => $already_synced,
					'last_synced_at'  => null,
					'last_error'      => $result['error'],
				)
			);
		}
	}

	/**
	 * Mark sync as complete.
	 *
	 * @param int $total
	 */
	private function finalize_sync( $total ) {
		update_option(
			'stylchat_sync_status',
			array(
				'status'          => 'synced',
				'total_products'  => $total,
				'synced_products' => $total,
				'last_synced_at'  => current_time( 'mysql' ),
				'last_error'      => null,
			)
		);
		Stylchat_Logger::info( 'Catalog synchronization completed successfully.', 'stylchat-sync' );
		do_action( 'stylchat_after_catalog_synced', $total );
	}

	/**
	 * Normalized, filtered payload for one product, or null when it can't be built.
	 * Third-party code runs here (product getters, stylchat_product_sync_data), so
	 * an exception skips this product instead of killing the whole batch job.
	 *
	 * @param WC_Product $product
	 * @return array|null
	 */
	private function prepare_product( $product ) {
		try {
			$normalized = Stylchat_Hooks::filter_product_sync_data( $this->normalize_product( $product ), $product );
			return empty( $normalized ) ? null : $normalized;
		} catch ( Throwable $e ) {
			Stylchat_Logger::error( sprintf( 'Skipped product #%d: preparing it for sync threw %s: %s', $product->get_id(), get_class( $e ), $e->getMessage() ), 'stylchat-sync' );
			return null;
		}
	}

	/**
	 * Normalize WooCommerce product object into clean Stylchat schema.
	 *
	 * @param WC_Product $product
	 * @return array
	 */
	public function normalize_product( $product ) {
		$product_id = $product->get_id();

		// Categories & Tags
		$categories = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'names' ) );
		$tags       = wp_get_post_terms( $product_id, 'product_tag', array( 'fields' => 'names' ) );

		// Images
		$image_id    = $product->get_image_id();
		$image_url   = $image_id ? wp_get_attachment_image_url( $image_id, 'full' ) : '';
		$gallery_ids = $product->get_gallery_image_ids();
		$gallery     = array();
		if ( ! empty( $gallery_ids ) ) {
			foreach ( $gallery_ids as $gid ) {
				$gurl = wp_get_attachment_image_url( $gid, 'full' );
				if ( $gurl ) {
					$gallery[] = $gurl;
				}
			}
		}

		$payload = array(
			'id'                => $product_id,
			'sku'               => $product->get_sku(),
			'name'              => $product->get_name(),
			'type'              => $product->get_type(),
			'permalink'         => get_permalink( $product_id ),
			'description'       => wp_strip_all_tags( $product->get_description() ),
			'short_description' => wp_strip_all_tags( $product->get_short_description() ),
			'price'             => (float) $product->get_price(),
			'regular_price'     => (float) $product->get_regular_price(),
			'sale_price'        => (float) $product->get_sale_price(),
			'is_on_sale'        => $product->is_on_sale(),
			'in_stock'          => $product->is_in_stock(),
			'stock_quantity'    => $product->get_stock_quantity(),
			'categories'        => is_wp_error( $categories ) ? array() : $categories,
			'tags'              => is_wp_error( $tags ) ? array() : $tags,
			'image_url'         => $image_url,
			'gallery_urls'      => $gallery,
			'variations'        => array(),
		);

		// Include variation records for variable products
		if ( $product->is_type( 'variable' ) ) {
			$variations = $product->get_available_variations();
			foreach ( $variations as $var ) {
				$payload['variations'][] = array(
					'id'            => $var['variation_id'],
					'sku'           => $var['sku'],
					'price'         => (float) $var['display_price'],
					'regular_price' => (float) $var['display_regular_price'],
					'in_stock'      => $var['is_in_stock'],
					'attributes'    => $var['attributes'],
				);
			}

			// Every option the shopper can pick, with labels, so the chat can
			// offer them (a variation set to "any" lists no value of its own).
			$payload['variation_attributes'] = array();
			foreach ( $product->get_variation_attributes() as $attribute => $options ) {
				$values = array();
				foreach ( $options as $option ) {
					$term     = taxonomy_exists( $attribute ) ? get_term_by( 'slug', $option, $attribute ) : false;
					$values[] = array(
						'value' => (string) $option,
						'label' => $term ? $term->name : (string) $option,
					);
				}
				$payload['variation_attributes'][] = array(
					'key'    => 'attribute_' . sanitize_title( $attribute ),
					'name'   => wc_attribute_label( $attribute, $product ),
					'values' => $values,
				);
			}
		}

		return $payload;
	}

	/**
	 * POST to a catalog endpoint at Stylchat.
	 *
	 * @param string $endpoint Path under /v1/integrations/woocommerce/catalog/.
	 * @param array  $body     Fields merged after widget_id.
	 * @param int    $timeout  Seconds.
	 * @return array { ok: bool, code: int, retry_after: int, error: string }
	 */
	private function request( $endpoint, $body, $timeout = 30 ) {
		$widget_id = get_option( 'stylchat_widget_id', '' );
		if ( empty( $widget_id ) ) {
			return array(
				'ok'          => false,
				'code'        => 0,
				'retry_after' => 0,
				'error'       => __( 'No widget is connected.', 'stylchat-for-woocommerce' ),
			);
		}

		$response = wp_remote_post(
			untrailingslashit( get_option( 'stylchat_api_base', 'https://api.stylchat.com' ) ) . '/v1/integrations/woocommerce/catalog/' . $endpoint,
			array(
				'timeout' => $timeout,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . get_option( 'stylchat_access_token', '' ),
					'X-Widget-ID'   => $widget_id,
				),
				'body'    => wp_json_encode( array_merge( array( 'widget_id' => $widget_id ), $body ) ),
			)
		);

		if ( is_wp_error( $response ) ) {
			Stylchat_Logger::error( 'Catalog request HTTP error: ' . $response->get_error_message(), 'stylchat-sync' );
			return array(
				'ok'          => false,
				'code'        => 0,
				'retry_after' => 0,
				/* translators: %s: connection error message. */
				'error'       => sprintf( __( 'Could not reach Stylchat: %s', 'stylchat-for-woocommerce' ), $response->get_error_message() ),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			return array(
				'ok'          => true,
				'code'        => $code,
				'retry_after' => 0,
				'error'       => '',
			);
		}

		Stylchat_Logger::error( sprintf( 'Catalog request rejected with HTTP %d.', $code ), 'stylchat-sync' );

		return array(
			'ok'          => false,
			'code'        => $code,
			'retry_after' => (int) wp_remote_retrieve_header( $response, 'retry-after' ),
			'error'       => $this->failure_message( $code, json_decode( wp_remote_retrieve_body( $response ), true ) ),
		);
	}

	/**
	 * Merchant-facing explanation for a rejected request.
	 *
	 * @param int        $code HTTP status.
	 * @param array|null $body Decoded JSON body.
	 * @return string
	 */
	private function failure_message( $code, $body ) {
		if ( 401 === $code ) {
			return __( 'Stylchat rejected the access token for this store. Disconnect, then connect with Stylchat again.', 'stylchat-for-woocommerce' );
		}
		if ( 402 === $code ) {
			return __( 'Catalog sync needs an active Stylchat Starter or Pro plan. Free plans do not include it.', 'stylchat-for-woocommerce' );
		}
		if ( 413 === $code && is_array( $body ) && isset( $body['error'] ) && 'catalog_exceeds_plan' === $body['error'] ) {
			/* translators: %d: maximum products allowed by the plan. */
			return sprintf( __( 'Your catalog is larger than your Stylchat plan allows (%d products).', 'stylchat-for-woocommerce' ), isset( $body['limit'] ) ? (int) $body['limit'] : 0 );
		}
		if ( 403 === $code ) {
			return __( 'Catalog sync is not available for this widget. It needs a Managed widget on the Starter or Pro plan.', 'stylchat-for-woocommerce' );
		}
		if ( 429 === $code ) {
			return __( 'Stylchat is rate limiting this store. Sync will retry automatically.', 'stylchat-for-woocommerce' );
		}
		/* translators: %d: HTTP status code. */
		return sprintf( __( 'Stylchat returned an error (HTTP %d) during sync.', 'stylchat-for-woocommerce' ), $code );
	}

	/**
	 * Statuses meaning Stylchat will not accept this store until something changes
	 * (new token, upgraded plan): 401 bad token, 402 no live plan, 403 not Managed.
	 */
	private function is_refusal( $code ) {
		return in_array( $code, array( 401, 402, 403 ), true );
	}

	/**
	 * Other 4xx: Stylchat rejected these items themselves, so resending the same
	 * request would fail forever. 408/429 are transient; 401-403 are refusals.
	 */
	private function is_rejection( $code ) {
		return $code >= 400 && $code < 500 && ! $this->is_refusal( $code ) && ! in_array( $code, array( 408, 429 ), true );
	}

	/**
	 * Stop sending anything for this store. A manual re-sync clears the block.
	 */
	private function block_sync() {
		update_option( self::BLOCKED_OPTION, 1, false );
		Stylchat_Queue::clear();
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::FLUSH_HOOK );
		}
	}

	private function set_sync_error( $message ) {
		$status = get_option( 'stylchat_sync_status', array() );
		update_option(
			'stylchat_sync_status',
			array_merge(
				is_array( $status ) ? $status : array(),
				array(
					'status'     => 'error',
					'last_error' => $message,
				)
			)
		);
	}

	/**
	 * Only published, non-hidden, non-password-protected products belong in the AI catalog.
	 *
	 * @param WC_Product $product
	 * @return bool
	 */
	public static function is_syncable( $product ) {
		return 'publish' === $product->get_status()
			&& 'hidden' !== $product->get_catalog_visibility()
			&& '' === (string) get_post_field( 'post_password', $product->get_id() );
	}

	/**
	 * Whether real-time changes may be sent: connected with a token and not refused.
	 */
	private static function can_notify() {
		return '' !== get_option( 'stylchat_widget_id', '' )
			&& '' !== get_option( 'stylchat_access_token', '' )
			&& ! get_option( self::BLOCKED_OPTION );
	}

	/**
	 * Remember a product change. Nothing is sent now: a flush a minute later
	 * sends everything together, so a bulk import is a few batch calls instead
	 * of one request per product.
	 *
	 * @param int    $product_id
	 * @param string $op         'u' upsert or 'd' delete.
	 */
	private function queue_product( $product_id, $op ) {
		if ( ! self::can_notify() || ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}

		Stylchat_Queue::push( $product_id, $op );
		self::ensure_flush();
	}

	/**
	 * Make sure a flush is waiting. Checked on every change rather than only when
	 * the queue was empty, so a flush that died mid-run can't strand the queue.
	 */
	private static function ensure_flush() {
		// An int is a pending flush. `true` means one is running, and it may already
		// be past its last look at the queue, so schedule another after it.
		if ( is_int( as_next_scheduled_action( self::FLUSH_HOOK ) ) ) {
			return;
		}
		as_schedule_single_action( time() + self::FLUSH_DELAY, self::FLUSH_HOOK );
		self::ensure_watchdog();
	}

	private static function ensure_watchdog() {
		if ( ! as_has_scheduled_action( self::WATCHDOG_HOOK ) ) {
			as_schedule_single_action( time() + HOUR_IN_SECONDS, self::WATCHDOG_HOOK );
		}
	}

	/**
	 * Action Scheduler callback: send queued product changes to Stylchat.
	 */
	public function flush_pending() {
		if ( ! self::can_notify() ) {
			Stylchat_Queue::clear();
			return;
		}

		// product_id => version as read: a row is removed only if still at that version.
		$updates = Stylchat_Queue::fetch( 'u', Stylchat_Hooks::get_batch_size( 50 ) );
		$deletes = Stylchat_Queue::fetch( 'd', self::DELETE_CHUNK );
		if ( ! $updates && ! $deletes ) {
			return;
		}

		$done    = array(); // Handled: remove from the queue.
		$payload = array();
		$sent    = array();
		$delay   = 0;       // Seconds before retrying after a failure.
		$failed  = false;

		foreach ( $updates as $id => $version ) {
			try {
				$product  = wc_get_product( $id );
				$syncable = $product && self::is_syncable( $product );
			} catch ( Throwable $e ) {
				Stylchat_Logger::error( sprintf( 'Skipped product #%d: loading it threw %s: %s', $id, get_class( $e ), $e->getMessage() ), 'stylchat-sync' );
				$done[ $id ] = $version;
				continue;
			}

			if ( ! $syncable ) {
				// Unpublished, hidden, protected or gone: remove it from Stylchat instead.
				// The row stays 'u'; if it doesn't fit this delete call it is re-checked next pass.
				$deletes[ $id ] = $version;
				continue;
			}

			$normalized = $this->prepare_product( $product );
			if ( null === $normalized ) {
				$done[ $id ] = $version; // Filtered out, or threw (logged). A later edit re-queues it.
				continue;
			}
			$payload[]   = $normalized;
			$sent[ $id ] = $version;
		}

		if ( $payload ) {
			$result = $this->request( 'batch', array( 'products' => $payload ) );
			if ( $result['ok'] ) {
				$done += $sent;
			} elseif ( $this->is_rejection( $result['code'] ) ) {
				// Over the plan's catalog cap (413) or invalid products (400): retrying can't help, so drop these and say why.
				$this->set_sync_error( $result['error'] );
				$done += $sent;
			} else {
				$failed = true;
				$delay  = $this->after_failure( $result );
			}
		}

		if ( ! $failed && $deletes ) {
			$chunk  = array_slice( $deletes, 0, self::DELETE_CHUNK, true );
			$result = $this->request( 'delete', array( 'product_ids' => array_keys( $chunk ) ) );
			if ( $result['ok'] ) {
				$done += $chunk;
			} elseif ( $this->is_rejection( $result['code'] ) ) {
				$this->set_sync_error( $result['error'] );
				$done += $chunk;
			} else {
				$failed = true;
				$delay  = $this->after_failure( $result );
			}
		}

		// A refusal blocks the store and clears the queue; nothing to write back.
		if ( $failed && $this->is_blocked() ) {
			return;
		}

		Stylchat_Queue::remove( $done );
		if ( ! Stylchat_Queue::has_pending() ) {
			return;
		}

		// Replace any pending flush so the retry time chosen here (e.g. Retry-After) wins.
		as_unschedule_all_actions( self::FLUSH_HOOK );
		// Still pending after a successful pass means a backlog (more than one chunk): keep draining.
		as_schedule_single_action( time() + ( $delay ? $delay : self::FLUSH_BACKLOG_DELAY ), self::FLUSH_HOOK );
	}

	/**
	 * Hourly safety net while sync has work. Action Scheduler marks a job that
	 * died (fatal error, timeout, memory) as failed, and nothing reschedules it.
	 */
	public function watchdog() {
		$busy = false;

		if ( Stylchat_Queue::has_pending() ) {
			if ( self::can_notify() ) {
				$busy = true;
				if ( ! as_has_scheduled_action( self::FLUSH_HOOK ) ) {
					Stylchat_Logger::warning( 'Queued product changes had no flush scheduled (the last one probably crashed); rescheduling.', 'stylchat-sync' );
					as_schedule_single_action( time(), self::FLUSH_HOOK );
				}
			} else {
				Stylchat_Queue::clear();
			}
		}

		$status = get_option( 'stylchat_sync_status', array() );
		if ( is_array( $status ) && isset( $status['status'] ) && 'syncing' === $status['status'] ) {
			if ( as_has_scheduled_action( self::BATCH_HOOK ) ) {
				$busy = true;
			} else {
				Stylchat_Logger::error( 'Catalog sync stopped before it finished: no batch job is pending or running.', 'stylchat-sync' );
				$this->set_sync_error( __( 'Catalog sync stopped before it finished. Click "Re-sync Catalog" to run it again. Details are in the WooCommerce logs (source: stylchat-sync).', 'stylchat-for-woocommerce' ) );
			}
		}

		if ( $busy ) {
			as_schedule_single_action( time() + HOUR_IN_SECONDS, self::WATCHDOG_HOOK );
		}
	}

	private function is_blocked() {
		return (bool) get_option( self::BLOCKED_OPTION );
	}

	/**
	 * React to a failed flush request.
	 *
	 * @param array $result Result of request().
	 * @return int Seconds to wait before the next flush.
	 */
	private function after_failure( $result ) {
		if ( $this->is_refusal( $result['code'] ) ) {
			$this->block_sync();
			$this->set_sync_error( $result['error'] );
			return 0;
		}
		if ( 429 === $result['code'] ) {
			return max( self::FLUSH_DELAY, $result['retry_after'] );
		}
		return 5 * MINUTE_IN_SECONDS; // Network trouble or a server error: back off.
	}

	/**
	 * A product, one of its variations or its stock changed. Variations are part
	 * of the parent's payload, so the parent is queued. Unpublished, hidden or
	 * protected products are queued too: flush_pending() sends those as deletes.
	 *
	 * @param int|WC_Product $product Product/variation ID or object (hooks pass either).
	 */
	public function on_product_change( $product ) {
		$product_id = $product instanceof WC_Product ? $product->get_id() : absint( $product );
		if ( 'product_variation' === get_post_type( $product_id ) ) {
			$product_id = wp_get_post_parent_id( $product_id );
		}
		if ( $product_id && 'product' === get_post_type( $product_id ) ) {
			$this->queue_product( $product_id, 'u' );
		}
	}

	/**
	 * Publish/unpublish that bypasses WooCommerce CRUD (scheduled products going
	 * live, wp_update_post()) fires no woocommerce_update_product. Trash is
	 * handled by on_product_delete().
	 *
	 * @param string  $new_status
	 * @param string  $old_status
	 * @param WP_Post $post
	 */
	public function on_status_change( $new_status, $old_status, $post ) {
		if ( 'product' !== $post->post_type || $new_status === $old_status || 'trash' === $new_status ) {
			return;
		}
		if ( 'publish' === $new_status || 'publish' === $old_status ) {
			$this->on_product_change( $post->ID );
		}
	}

	/**
	 * Real-time product deletion / trash listener. A deleted variation changes its
	 * parent's payload.
	 */
	public function on_product_delete( $post_id ) {
		$type = get_post_type( $post_id );
		if ( 'product' === $type ) {
			$this->queue_product( $post_id, 'd' );
		} elseif ( 'product_variation' === $type ) {
			$this->on_product_change( $post_id );
		}
	}
}
