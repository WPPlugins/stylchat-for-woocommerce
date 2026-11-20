<?php
/**
 * Pending catalog changes, one row per product.
 *
 * A row per product (not one option holding the whole list) makes every write
 * atomic: two saves in parallel requests can't overwrite each other, and a flush
 * only removes a row if nobody re-queued the product while it was being sent
 * (the `version` column). It also keeps a bulk import from rewriting one ever
 * growing option on every product save.
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the queue is its own table and must never be read from a cache.

class Stylchat_Queue {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'stylchat_db_version';
	// Storage used before 1.0.0 shipped; migrated into the table once.
	const LEGACY_OPTION = 'stylchat_pending_products';

	/**
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'stylchat_sync_queue';
	}

	/**
	 * Create or upgrade the table when the stored schema version differs. Runs on
	 * every load (one autoloaded option read), so network activation and new
	 * multisite sites get the table the first time the plugin runs there.
	 */
	public static function maybe_install() {
		if ( self::DB_VERSION !== get_option( self::DB_VERSION_OPTION ) ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
  product_id bigint(20) unsigned NOT NULL,
  op char(1) NOT NULL DEFAULT 'u',
  version bigint(20) unsigned NOT NULL DEFAULT 1,
  queued_at bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (product_id),
  KEY op_queued_at (op,queued_at)
) {$wpdb->get_charset_collate()};"
		);

		$legacy = get_option( self::LEGACY_OPTION );
		if ( is_array( $legacy ) ) {
			foreach ( $legacy as $product_id => $op ) {
				self::push( $product_id, $op );
			}
		}
		delete_option( self::LEGACY_OPTION );

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Queue a product. Re-queueing keeps its place in line (queued_at) and bumps
	 * its version so an in-flight flush won't remove the newer change.
	 *
	 * @param int    $product_id
	 * @param string $op 'u' upsert or 'd' delete.
	 */
	public static function push( $product_id, $op ) {
		global $wpdb;
		$op = 'd' === $op ? 'd' : 'u';

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}stylchat_sync_queue (product_id, op, version, queued_at) VALUES (%d, %s, 1, %d)
				ON DUPLICATE KEY UPDATE op = %s, version = version + 1",
				$product_id,
				$op,
				time(),
				$op
			)
		);
	}

	/**
	 * Oldest queued products for one operation.
	 *
	 * @param string $op    'u' or 'd'.
	 * @param int    $limit
	 * @return array product_id => version
	 */
	public static function fetch( $op, $limit ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT product_id, version FROM {$wpdb->prefix}stylchat_sync_queue WHERE op = %s ORDER BY queued_at, product_id LIMIT %d",
				$op,
				$limit
			)
		);

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->product_id ] = (int) $row->version;
		}
		return $out;
	}

	/**
	 * Remove handled products, but only those not re-queued since they were read.
	 *
	 * @param array $handled product_id => version as returned by fetch().
	 */
	public static function remove( $handled ) {
		global $wpdb;
		foreach ( array_chunk( $handled, 200, true ) as $chunk ) {
			$where = array();
			foreach ( $chunk as $product_id => $version ) {
				$where[] = $wpdb->prepare( '(product_id = %d AND version = %d)', $product_id, $version );
			}
			$wpdb->query( "DELETE FROM {$wpdb->prefix}stylchat_sync_queue WHERE " . implode( ' OR ', $where ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- every clause was prepared above.
		}
	}

	/**
	 * @return bool
	 */
	public static function has_pending() {
		global $wpdb;
		return (bool) $wpdb->get_var( "SELECT 1 FROM {$wpdb->prefix}stylchat_sync_queue LIMIT 1" );
	}

	/**
	 * Everything queued, oldest first. For diagnostics and tests.
	 *
	 * @return array product_id => op
	 */
	public static function all() {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT product_id, op FROM {$wpdb->prefix}stylchat_sync_queue ORDER BY queued_at, product_id" );

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->product_id ] = $row->op;
		}
		return $out;
	}

	public static function clear() {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}stylchat_sync_queue" );
	}

	/**
	 * Uninstall only.
	 */
	public static function drop() {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}stylchat_sync_queue" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own table on uninstall.
		delete_option( self::DB_VERSION_OPTION );
	}
}
