<?php
/**
 * Centralized logging wrapper for Stylchat.
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Stylchat_Logger {

	/**
	 * Write an entry to WooCommerce logs or fallback to standard error log.
	 *
	 * @param string $message Log message.
	 * @param string $level   debug|info|warning|error.
	 * @param string $source  Log source context (default: 'stylchat').
	 */
	public static function log( $message, $level = 'info', $source = 'stylchat' ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			$logger  = wc_get_logger();
			$context = array( 'source' => $source );

			switch ( $level ) {
				case 'error':
					$logger->error( $message, $context );
					break;
				case 'warning':
					$logger->warning( $message, $context );
					break;
				case 'debug':
					if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
						$logger->debug( $message, $context );
					}
					break;
				case 'info':
				default:
					$logger->info( $message, $context );
					break;
			}
		} elseif ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// Without WooCommerce's logger, write to the PHP log only on a site in debug mode.
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( sprintf( '[Stylchat][%s][%s] %s', strtoupper( $level ), $source, $message ) );
		}
	}

	public static function info( $message, $source = 'stylchat' ) {
		self::log( $message, 'info', $source );
	}

	public static function error( $message, $source = 'stylchat' ) {
		self::log( $message, 'error', $source );
	}

	public static function warning( $message, $source = 'stylchat' ) {
		self::log( $message, 'warning', $source );
	}

	public static function debug( $message, $source = 'stylchat' ) {
		self::log( $message, 'debug', $source );
	}
}
