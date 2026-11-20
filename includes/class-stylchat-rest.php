<?php
/**
 * Custom WordPress REST API endpoints for Stylchat.
 *
 * @package Stylchat_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Stylchat_REST {

	const NAMESPACE = 'stylchat/v1';

	// Emails a locked-out shopper their order status (Action Scheduler, async).
	const STATUS_EMAIL_HOOK = 'stylchat_email_order_status';
	// At most one status email per order in this window.
	const STATUS_EMAIL_COOLDOWN        = HOUR_IN_SECONDS;
	const STATUS_EMAIL_COOLDOWN_PREFIX = 'stylchat_mail_';

	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		// After core's rest_cookie_check_errors (priority 100).
		add_filter( 'rest_authentication_errors', array( $this, 'forgive_stale_nonce' ), 101 );
		add_action( self::STATUS_EMAIL_HOOK, array( $this, 'send_status_email' ), 10, 2 );
	}

	/**
	 * Register REST routes.
	 */
	public function register_routes() {
		// Health check endpoint
		register_rest_route(
			self::NAMESPACE,
			'/health',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_health' ),
				'permission_callback' => '__return_true',
			)
		);

		// Order lookup endpoint with rate-limiting
		register_rest_route(
			self::NAMESPACE,
			'/order-lookup',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'lookup_order' ),
				// Public by design: shoppers are guests. Rate limits run in lookup_order()
				// so the 429 can carry a Retry-After header.
				'permission_callback' => '__return_true',
			)
		);

		// One-time chat discount coupon. Public, but only a grant signed by
		// Stylchat (with this store's connection token) can mint one.
		register_rest_route(
			self::NAMESPACE,
			'/coupon',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_chat_coupon' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Create (or return) the one-time coupon for a chat conversation.
	 *
	 * The grant is "<base64url json {c,p,e}>.<hex hmac>". The HMAC key is the
	 * sha256 of the connection token, which is what Stylchat stores. One coupon
	 * per conversation, at most `stylchat_coupon_daily_cap` (default 200) a day.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_chat_coupon( $request ) {
		if ( ! class_exists( 'WC_Coupon' ) ) {
			return new WP_Error( 'no_woocommerce', __( 'WooCommerce is not active.', 'stylchat-for-woocommerce' ), array( 'status' => 503 ) );
		}

		$ip_hit = Stylchat_Rate_Limiter::hit( 'coupon_ip_' . md5( Stylchat_Rate_Limiter::client_ip() ), 5, MINUTE_IN_SECONDS );
		if ( $ip_hit['limited'] ) {
			return self::too_many( $ip_hit['retry_after'], __( 'Too many requests. Please wait a minute before trying again.', 'stylchat-for-woocommerce' ) );
		}

		$invalid = new WP_Error( 'stylchat_invalid_grant', __( 'This discount offer is no longer valid.', 'stylchat-for-woocommerce' ), array( 'status' => 403 ) );
		$token   = (string) get_option( 'stylchat_access_token', '' );
		$grant   = $request->get_param( 'grant' );
		if ( '' === $token || ! is_string( $grant ) || ! preg_match( '/^([A-Za-z0-9_-]{10,400})\.([a-f0-9]{64})$/', $grant, $m ) ) {
			return $invalid;
		}
		$expected = hash_hmac( 'sha256', $m[1], hash( 'sha256', $token ) );
		if ( ! hash_equals( $expected, $m[2] ) ) {
			return $invalid;
		}
		$data = json_decode( base64_decode( strtr( $m[1], '-_', '+/' ) ), true );
		if ( ! is_array( $data ) || empty( $data['c'] ) || ! isset( $data['p'], $data['e'] ) ) {
			return $invalid;
		}
		$percent = (int) $data['p'];
		if ( $percent < 1 || $percent > 50 || (int) floor( $data['e'] / 1000 ) < time() ) {
			return $invalid;
		}

		// Same conversation, same code.
		$conv_key = 'stylchat_cpn_' . md5( (string) $data['c'] );
		$existing = get_transient( $conv_key );
		if ( is_string( $existing ) && '' !== $existing ) {
			return rest_ensure_response( array( 'code' => $existing ) );
		}

		$cap = (int) apply_filters( 'stylchat_coupon_daily_cap', 200 );
		$day = Stylchat_Rate_Limiter::hit( 'coupon_day', $cap, DAY_IN_SECONDS );
		if ( $day['limited'] ) {
			return self::too_many( $day['retry_after'], __( 'Discount codes are not available right now.', 'stylchat-for-woocommerce' ) );
		}

		$code   = 'SC-' . strtoupper( wp_generate_password( 8, false, false ) );
		$coupon = new WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( $percent );
		$coupon->set_usage_limit( 1 );
		$coupon->set_individual_use( true );
		$coupon->set_date_expires( time() + 2 * DAY_IN_SECONDS );
		$coupon->set_description( __( 'One-time code from the Stylchat chat.', 'stylchat-for-woocommerce' ) );
		$coupon->save();

		set_transient( $conv_key, $code, 2 * DAY_IN_SECONDS );
		return rest_ensure_response( array( 'code' => $code ) );
	}

	/**
	 * Health check response.
	 */
	public function get_health() {
		return rest_ensure_response( array( 'status' => 'ok' ) );
	}

	/**
	 * A logged-in shopper's page carries a REST nonce in the lookup URL. Once it
	 * expires (a tab left open for a day) WordPress would answer 403 before the
	 * lookup runs. The route is public, so treat that request as a guest instead.
	 *
	 * @param WP_Error|null|true $result
	 * @return WP_Error|null|true
	 */
	public function forgive_stale_nonce( $result ) {
		if ( ! is_wp_error( $result ) || 'rest_cookie_invalid_nonce' !== $result->get_error_code() ) {
			return $result;
		}

		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? untrailingslashit( (string) $GLOBALS['wp']->query_vars['rest_route'] ) : '';
		if ( '/' . self::NAMESPACE . '/order-lookup' !== $route ) {
			return $result;
		}

		wp_set_current_user( 0 );
		return true;
	}

	/**
	 * 429 response with a Retry-After header.
	 *
	 * @param int    $retry_after Seconds until the window resets.
	 * @param string $message     Shopper-facing message.
	 * @return WP_REST_Response
	 */
	private static function too_many( $retry_after, $message ) {
		return new WP_REST_Response(
			array(
				'code'    => 'stylchat_rate_limit',
				'message' => $message,
				'data'    => array( 'status' => 429 ),
			),
			429,
			array( 'Retry-After' => (string) max( 1, (int) $retry_after ) )
		);
	}

	/**
	 * 423 for an order whose lookups are paused. The same answer whether or not
	 * the email matched, so a locked order tells a guesser nothing.
	 *
	 * @param int $retry_after Seconds until the limits reset.
	 * @return WP_REST_Response
	 */
	private static function locked( $retry_after ) {
		return new WP_REST_Response(
			array(
				'code'    => 'stylchat_lookup_locked',
				'message' => __( 'For security, chat lookups for this order are paused. If the order number and email you entered match, the order status is on its way to that email address.', 'stylchat-for-woocommerce' ),
				'data'    => array( 'status' => 423 ),
			),
			423,
			array( 'Retry-After' => (string) max( 1, (int) $retry_after ) )
		);
	}

	/**
	 * Store-formatted price as plain text ("$40.00"). The chat widget escapes
	 * everything it renders, so wc_price() HTML would show up as raw tags.
	 *
	 * @param float  $amount
	 * @param string $currency
	 * @return string
	 */
	private function plain_price( $amount, $currency ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount, array( 'currency' => $currency ) ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Keyed hash of a normalized email: lets a queued job check a match without
	 * storing the address a shopper typed.
	 *
	 * @param string $email
	 * @return string
	 */
	private static function email_key( $email ) {
		return hash_hmac( 'sha256', strtolower( trim( (string) $email ) ), wp_salt( 'auth' ) );
	}

	/**
	 * Whether the signed-in user placed this order. The REST nonce in the lookup
	 * URL is what makes WordPress report the user here, so this can't be forged
	 * cross-site.
	 *
	 * @param WC_Order $order
	 * @return bool
	 */
	private function is_own_order( $order ) {
		$user_id = get_current_user_id();
		return $user_id > 0 && (int) $order->get_customer_id() === $user_id;
	}

	/**
	 * Order status lookup handler.
	 *
	 * Limits: 10 requests a minute per IP (429). Failed attempts per order: 5 an
	 * hour from one IP, 20 an hour from anyone. Past either, the order is locked
	 * (423) for everyone but its signed-in owner, and a matching lookup gets the
	 * status by email instead, so a stranger can pause chat lookups for an order
	 * but can't keep its customer from their answer.
	 */
	public function lookup_order( $request ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return new WP_Error( 'no_woocommerce', __( 'WooCommerce is not active.', 'stylchat-for-woocommerce' ), array( 'status' => 503 ) );
		}

		$ip = Stylchat_Rate_Limiter::client_ip();

		// 1. Every request counts against the IP: 10 per minute.
		$ip_hit = Stylchat_Rate_Limiter::hit( 'ip_' . md5( $ip ), 10, MINUTE_IN_SECONDS );
		if ( $ip_hit['limited'] ) {
			Stylchat_Logger::warning( 'Rate limit exceeded on order lookup.', 'stylchat-api' );
			return self::too_many( $ip_hit['retry_after'], __( 'Too many requests. Please wait a minute before trying again.', 'stylchat-for-woocommerce' ) );
		}

		// 2. Reject malformed input before touching the database.
		$order_input = $request->get_param( 'order_id' );
		$email_input = $request->get_param( 'email' );
		if ( ( ! is_string( $order_input ) && ! is_int( $order_input ) ) || ! is_string( $email_input ) ) {
			return new WP_Error( 'invalid_params', __( 'Order ID and email are required.', 'stylchat-for-woocommerce' ), array( 'status' => 400 ) );
		}
		$order_id = absint( preg_replace( '/\D/', '', (string) $order_input ) );
		$email    = sanitize_email( $email_input );

		if ( ! $order_id || ! is_email( $email ) ) {
			return new WP_Error( 'invalid_params', __( 'Order ID and email are required.', 'stylchat-for-woocommerce' ), array( 'status' => 400 ) );
		}

		// wc_get_order() also returns refunds, which have no billing email.
		$order = wc_get_order( $order_id );
		$order = $order instanceof WC_Order ? $order : null;

		// 3. A signed-in customer asking about their own order has proved who they
		// are: strangers' failed attempts don't apply to them.
		if ( $order && $this->is_own_order( $order ) ) {
			return rest_ensure_response( $this->order_summary( $order ) );
		}

		// 4. Failed-attempt caps per order.
		$order_ip_key = 'ord_' . $order_id . '_' . md5( $ip );
		$order_key    = 'ord_' . $order_id;
		$by_ip        = Stylchat_Rate_Limiter::status( $order_ip_key, 5, HOUR_IN_SECONDS );
		$by_order     = Stylchat_Rate_Limiter::status( $order_key, 20, HOUR_IN_SECONDS );
		if ( $by_ip['limited'] || $by_order['limited'] ) {
			// Queued for every locked request, matching or not, so the response
			// (and its timing) is the same either way. The job checks the match.
			$this->queue_status_email( $order_id, $email );
			return self::locked( max( $by_ip['retry_after'], $by_order['retry_after'] ) );
		}

		// Security: verify billing email matches case-insensitively
		if ( ! $order || ! hash_equals( self::email_key( $order->get_billing_email() ), self::email_key( $email ) ) ) {
			Stylchat_Rate_Limiter::hit( $order_ip_key, 5, HOUR_IN_SECONDS );
			Stylchat_Rate_Limiter::hit( $order_key, 20, HOUR_IN_SECONDS );
			if ( $order ) {
				Stylchat_Logger::warning( sprintf( 'Email mismatch for order #%d lookup inquiry.', $order_id ), 'stylchat-api' );
			}
			return new WP_Error( 'order_not_found', __( 'No order found matching the provided details.', 'stylchat-for-woocommerce' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( $this->order_summary( $order ) );
	}

	/**
	 * Safe, non-sensitive order tracking data.
	 *
	 * @param WC_Order $order
	 * @return array
	 */
	private function order_summary( $order ) {
		$line_items = array();
		foreach ( $order->get_items() as $item ) {
			$line_items[] = array(
				'name'     => $item->get_name(),
				'quantity' => $item->get_quantity(),
				'total'    => $this->plain_price( $item->get_total(), $order->get_currency() ),
			);
		}

		$summary = array(
			'order_id'        => $order->get_id(),
			'status'          => wc_get_order_status_name( $order->get_status() ),
			'date_created'    => $order->get_date_created() ? $order->get_date_created()->date_i18n( get_option( 'date_format' ) ) : '',
			'currency'        => $order->get_currency(),
			'total'           => $this->plain_price( $order->get_total(), $order->get_currency() ),
			'item_count'      => $order->get_item_count(),
			'items'           => $line_items,
			'shipping_method' => $order->get_shipping_method(),
			'has_shipped'     => 'completed' === $order->get_status(),
		);

		// HPOS-compatible shipment tracking lookup
		$tracking = $order->get_meta( '_wc_shipment_tracking_items' );
		if ( ! empty( $tracking ) && is_array( $tracking ) ) {
			// array_values(): gaps left by removed tracking items would turn the JSON list into an object.
			$summary['tracking'] = array_values(
				array_map(
					function ( $t ) {
						return array(
							'provider'        => ! empty( $t['custom_tracking_provider'] ) ? $t['custom_tracking_provider'] : ( ! empty( $t['tracking_provider'] ) ? $t['tracking_provider'] : '' ),
							'tracking_number' => ! empty( $t['tracking_number'] ) ? $t['tracking_number'] : '',
							// The widget renders this as a link: http(s) only.
							'tracking_link'   => ! empty( $t['custom_tracking_link'] ) ? esc_url_raw( $t['custom_tracking_link'], array( 'http', 'https' ) ) : '',
							'date_shipped'    => ! empty( $t['date_shipped'] ) ? date_i18n( get_option( 'date_format' ), $t['date_shipped'] ) : '',
						);
					},
					$tracking
				)
			);
		}

		return $summary;
	}

	/**
	 * @param int    $order_id
	 * @param string $email    As typed; only its keyed hash is stored.
	 */
	private function queue_status_email( $order_id, $email ) {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			// Unique: repeats of the same lookup while one is pending add nothing.
			as_enqueue_async_action( self::STATUS_EMAIL_HOOK, array( (int) $order_id, self::email_key( $email ) ), '', true );
		}
	}

	/**
	 * Action Scheduler callback: email the order status to the billing address,
	 * if the lookup's email matched it. At most once per order per cooldown.
	 *
	 * @param int    $order_id
	 * @param string $email_key email_key() of the address the shopper entered.
	 */
	public function send_status_email( $order_id, $email_key ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( ! $order instanceof WC_Order || ! hash_equals( self::email_key( $order->get_billing_email() ), (string) $email_key ) ) {
			return;
		}

		$cooldown = self::STATUS_EMAIL_COOLDOWN_PREFIX . $order->get_id();
		if ( get_transient( $cooldown ) ) {
			return;
		}
		set_transient( $cooldown, 1, self::STATUS_EMAIL_COOLDOWN );

		$summary = $this->order_summary( $order );
		/* translators: %s: order number. */
		$subject = sprintf( __( 'Status of your order #%s', 'stylchat-for-woocommerce' ), $order->get_order_number() );

		$rows = array(
			__( 'Status', 'stylchat-for-woocommerce' ) => $summary['status'],
			__( 'Date', 'stylchat-for-woocommerce' )   => $summary['date_created'],
			__( 'Total', 'stylchat-for-woocommerce' )  => $summary['total'],
		);
		$body = '<p>' . esc_html(
			sprintf(
				/* translators: %s: store name. */
				__( 'Someone asked about this order in the chat on %s. Here is its current status. If that wasn\'t you, you can ignore this email.', 'stylchat-for-woocommerce' ),
				get_bloginfo( 'name' )
			)
		) . '</p><table cellspacing="0" cellpadding="6" border="1" style="border-collapse:collapse;width:100%;">';
		foreach ( $rows as $label => $value ) {
			$body .= '<tr><th style="text-align:left;">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		$body .= '</table>';

		if ( $summary['items'] ) {
			$body .= '<ul>';
			foreach ( $summary['items'] as $item ) {
				$body .= '<li>' . esc_html( $item['quantity'] . ' × ' . $item['name'] . ' (' . $item['total'] . ')' ) . '</li>';
			}
			$body .= '</ul>';
		}

		if ( ! empty( $summary['tracking'] ) ) {
			foreach ( $summary['tracking'] as $t ) {
				$line  = trim( $t['provider'] . ' ' . $t['tracking_number'] );
				$body .= '<p>' . esc_html( $line );
				if ( $t['tracking_link'] ) {
					$body .= ' &middot; <a href="' . esc_url( $t['tracking_link'] ) . '">' . esc_html__( 'Track package', 'stylchat-for-woocommerce' ) . '</a>';
				}
				$body .= '</p>';
			}
		}

		if ( $order->get_customer_id() ) {
			$body .= '<p><a href="' . esc_url( $order->get_view_order_url() ) . '">' . esc_html__( 'View this order in your account', 'stylchat-for-woocommerce' ) . '</a></p>';
		}

		$mailer = WC()->mailer();
		$mailer->send( $order->get_billing_email(), $subject, $mailer->wrap_message( $subject, $body ) );
		Stylchat_Logger::info( sprintf( 'Emailed status of order #%d to its billing address after a locked chat lookup.', $order->get_id() ), 'stylchat-api' );
	}
}
