<?php
/**
 * Fixed-window rate limiter and client IP resolution.
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Stylchat_Rate_Limiter {

	const GROUP = 'stylchat_rate_limit';

	/**
	 * Client IP for rate limiting.
	 *
	 * REMOTE_ADDR is the only value a visitor can't forge. Forwarded-for headers
	 * are read only when REMOTE_ADDR is a private/loopback address (a reverse proxy
	 * on the same network), and then the rightmost public entry is used: that one
	 * was appended by our own proxy, while the leftmost is client-controlled.
	 * Behind a public proxy or CDN, map the real IP with `stylchat_client_ip`.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1';

		if ( ! self::is_public_ip( $ip ) && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$chain = array_reverse( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) ) );
			foreach ( $chain as $candidate ) {
				if ( self::is_public_ip( $candidate ) ) {
					$ip = $candidate;
					break;
				}
			}
		}

		return (string) apply_filters( 'stylchat_client_ip', $ip );
	}

	private static function is_public_ip( $ip ) {
		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Count one hit in a fixed window. The window starts at the first hit and is
	 * never extended. Uses atomic object-cache counters when a persistent cache
	 * exists (no database writes); otherwise one transient per key.
	 *
	 * @param string $key    Counter name.
	 * @param int    $limit  Hits allowed per window.
	 * @param int    $window Window length in seconds.
	 * @return array { limited: bool, retry_after: int }
	 */
	public static function hit( $key, $limit, $window ) {
		$now = time();

		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $key . '_s', $now, self::GROUP, $window );
			wp_cache_add( $key, 0, self::GROUP, $window );
			$count = (int) wp_cache_incr( $key, 1, self::GROUP );
			$start = (int) wp_cache_get( $key . '_s', self::GROUP );
		} else {
			$state = get_transient( 'stylchat_rl_' . $key );
			if ( ! is_array( $state ) || $now - $state['start'] >= $window ) {
				$state = array(
					'count' => 0,
					'start' => $now,
				);
			}
			++$state['count'];
			set_transient( 'stylchat_rl_' . $key, $state, max( 1, $state['start'] + $window - $now ) );
			$count = $state['count'];
			$start = $state['start'];
		}

		return array(
			'limited'     => $count > $limit,
			'retry_after' => max( 1, ( $start ? $start : $now ) + $window - $now ),
		);
	}

	/**
	 * Read a counter without counting. Limited once the count has reached $limit.
	 *
	 * @param string $key    Counter name.
	 * @param int    $limit  Hits allowed per window.
	 * @param int    $window Window length in seconds.
	 * @return array { limited: bool, retry_after: int }
	 */
	public static function status( $key, $limit, $window ) {
		$now = time();

		if ( wp_using_ext_object_cache() ) {
			$count = (int) wp_cache_get( $key, self::GROUP );
			$start = (int) wp_cache_get( $key . '_s', self::GROUP );
		} else {
			$state = get_transient( 'stylchat_rl_' . $key );
			$count = is_array( $state ) ? (int) $state['count'] : 0;
			$start = is_array( $state ) ? (int) $state['start'] : 0;
		}

		return array(
			'limited'     => $count >= $limit,
			'retry_after' => $start ? max( 1, $start + $window - $now ) : 0,
		);
	}
}
