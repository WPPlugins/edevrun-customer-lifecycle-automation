<?php
/**
 * Cart tracking, guest email capture, abandoned cart detection, cart restore links and recovery attribution.
 *
 * Stored per cart: the email (account email, or the one a guest typed at checkout), the WooCommerce session key,
 * the cart hash, the product ids and quantities and the total. No names, addresses or payment data.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Carts.
 */
final class Fltd_Carts {

	const RATE_LIMIT = 20;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_cart_updated', array( __CLASS__, 'track' ) );
		add_action( 'wp_ajax_fltd_capture', array( __CLASS__, 'ajax_capture' ) );
		add_action( 'wp_ajax_nopriv_fltd_capture', array( __CLASS__, 'ajax_capture' ) );
		add_action( 'woocommerce_init', array( __CLASS__, 'register_store_api' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'maybe_restore' ), 30 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'order_placed' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'order_placed' ) );
		add_action( 'fltd_scan_carts', array( __CLASS__, 'scan' ) );
	}

	/**
	 * Registers the Store API update callback used by the block checkout.
	 */
	public static function register_store_api() {
		if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			woocommerce_store_api_register_update_callback(
				array(
					'namespace' => 'edevrun-customer-lifecycle-automation',
					'callback'  => array( __CLASS__, 'store_api_capture' ),
				)
			);
		}
	}

	/**
	 * Gets a cart row.
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public static function get( $id ) {
		return Fltd_Db::row( Fltd_Db::prepare( 'SELECT * FROM %i WHERE id = %d', Fltd_Db::table( 'carts' ), absint( $id ) ) );
	}

	/**
	 * Items of a cart row.
	 *
	 * @param array $cart Row.
	 * @return array[] product_id, variation_id, quantity.
	 */
	public static function items( $cart ) {
		$items = json_decode( (string) $cart['contents'], true );
		return is_array( $items ) ? $items : array();
	}

	/**
	 * Current session key.
	 *
	 * @return string
	 */
	private static function session_key() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return '';
		}
		return substr( (string) WC()->session->get_customer_id(), 0, 64 );
	}

	/**
	 * Email we may follow up on for this session ('' when unknown).
	 *
	 * @return string
	 */
	private static function session_email() {
		$user = wp_get_current_user();
		if ( $user && $user->ID ) {
			return Fltd_Contacts::norm( $user->user_email );
		}
		return WC()->session ? Fltd_Contacts::norm( WC()->session->get( 'fltd_email' ) ) : '';
	}

	/**
	 * Saves the current cart when the email is known.
	 *
	 * @return int Cart row id (0 when nothing was stored).
	 */
	public static function track() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->session ) {
			return 0;
		}
		$key = self::session_key();
		if ( '' === $key ) {
			return 0;
		}
		$open = Fltd_Db::row( Fltd_Db::prepare( 'SELECT * FROM %i WHERE session_key = %s AND status IN (%s, %s) ORDER BY id DESC LIMIT 1', Fltd_Db::table( 'carts' ), $key, 'active', 'abandoned' ) );
		if ( WC()->cart->is_empty() ) {
			if ( $open && 'active' === $open['status'] ) {
				Fltd_Db::delete( 'carts', array( 'id' => (int) $open['id'] ) );
			}
			return 0;
		}
		$email = self::session_email();
		if ( '' === $email ) {
			return 0;
		}
		$items = array();
		foreach ( WC()->cart->get_cart() as $line ) {
			$items[] = array(
				'product_id'   => (int) $line['product_id'],
				'variation_id' => (int) $line['variation_id'],
				'quantity'     => (int) $line['quantity'],
			);
		}
		$total = (float) WC()->cart->get_total( 'edit' );
		if ( $total <= 0 ) {
			$total = (float) WC()->cart->get_subtotal() + (float) WC()->cart->get_subtotal_tax();
		}
		$hash = substr( (string) WC()->cart->get_cart_hash(), 0, 64 );
		$data = array(
			'user_id'     => get_current_user_id(),
			'email'       => $email,
			'session_key' => $key,
			'cart_hash'   => $hash,
			'contents'    => wp_json_encode( $items ),
			'total'       => wc_format_decimal( $total, wc_get_price_decimals() ),
			'currency'    => get_woocommerce_currency(),
			'updated'     => Fltd_Db::now(),
		);
		if ( $open ) {
			if ( $open['cart_hash'] !== $hash || $open['email'] !== $email ) {
				// abandoned_at stays: it records that the cart was left once, which the overview counts.
				$data['status'] = 'active';
			}
			Fltd_Db::update( 'carts', $data, array( 'id' => (int) $open['id'] ) );
			return (int) $open['id'];
		}
		$data['status']  = 'active';
		$data['token']   = wp_generate_password( 32, false, false );
		$data['created'] = Fltd_Db::now();
		Fltd_Contacts::ensure( $email, get_current_user_id() );
		return Fltd_Db::insert( 'carts', $data );
	}

	/**
	 * Remembers a guest's email for the session and stores the cart. Rate limited per visitor.
	 *
	 * @param string $email Email.
	 * @return bool Stored.
	 */
	public static function capture( $email ) {
		$email = Fltd_Contacts::norm( $email );
		if ( '' === $email || ! WC()->session || self::limited() ) {
			return false;
		}
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		WC()->session->set( 'fltd_email', $email );
		return self::track() > 0;
	}

	/**
	 * True when this visitor sent too many captures in 10 minutes.
	 *
	 * @return bool
	 */
	private static function limited() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'fltd_rl_' . substr( hash_hmac( 'sha256', $ip . '|' . self::session_key(), (string) get_option( 'fltd_secret' ) ), 0, 32 );
		$n   = (int) get_transient( $key );
		if ( $n >= self::RATE_LIMIT ) {
			return true;
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		return false;
	}

	/**
	 * Classic checkout AJAX: email typed in the billing email field.
	 */
	public static function ajax_capture() {
		check_ajax_referer( self::nonce_action( 'fltd_capture' ), 'nonce' );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		wp_send_json_success( array( 'stored' => self::capture( $email ) ) );
	}

	/**
	 * Block checkout: Store API cart/extensions callback (the Store API checks its own nonce).
	 *
	 * @param array $data Data sent by assets/js/capture.js.
	 */
	public static function store_api_capture( $data ) {
		$email = is_array( $data ) && isset( $data['email'] ) ? sanitize_email( (string) $data['email'] ) : '';
		self::capture( $email );
	}

	/**
	 * Cart restore link.
	 *
	 * @param array $cart Row.
	 * @return string
	 */
	public static function restore_url( $cart ) {
		return add_query_arg( 'fltd_cart', rawurlencode( $cart['token'] ), wc_get_cart_url() );
	}

	/**
	 * Nonce action bound to this browser's WooCommerce session. WordPress gives every logged-out visitor the same
	 * nonce for an action, so a guest nonce alone would not stop a request sent from another site; the session's
	 * random customer id makes the nonce valid only in the browser it was made for.
	 *
	 * @param string $base Action name.
	 * @return string
	 */
	public static function nonce_action( $base ) {
		$id = function_exists( 'WC' ) && WC()->session ? (string) WC()->session->get_customer_id() : '';
		return $base . '|' . $id;
	}

	/**
	 * Cart restore link, in two steps so a link opened from another site never changes a cart:
	 * 1. `?fltd_cart=<token>` (the email link) only offers the saved cart with a "Restore cart" button;
	 * 2. `?fltd_restore=1&_wpnonce=<nonce>` (that button) restores it after checking a nonce bound to this session.
	 */
	public static function maybe_restore() {
		if ( ! isset( $_GET['fltd_cart'] ) && ! isset( $_GET['fltd_restore'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check only; each branch below checks its own credential.
			return;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->session ) {
			return;
		}
		if ( isset( $_GET['fltd_restore'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked on the next line.
			self::confirm_restore();
			return;
		}
		self::offer_restore();
	}

	/**
	 * Step 1: keeps the token in this session and shows the restore button. The visitor's cart is not touched.
	 */
	private static function offer_restore() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nothing changes here: the token is only remembered and offered; restoring needs the nonce in confirm_restore().
		$token = isset( $_GET['fltd_cart'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_GET['fltd_cart'] ) ) ) : '';
		$cart  = strlen( $token ) >= 20 ? self::find( $token ) : null;
		if ( ! $cart ) {
			wc_add_notice( __( 'This cart link has expired or was already used.', 'edevrun-customer-lifecycle-automation' ), 'notice' );
			wp_safe_redirect( wc_get_cart_url() );
			exit;
		}
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		WC()->session->set( 'fltd_pending', $cart['token'] );
		$url = wp_nonce_url( add_query_arg( 'fltd_restore', '1', wc_get_cart_url() ), self::nonce_action( 'fltd_restore_cart' ) );
		wc_add_notice(
			sprintf(
				'%1$s <a href="%2$s" class="button wc-forward fltd-restore">%3$s</a>',
				esc_html__( 'Your saved cart is ready.', 'edevrun-customer-lifecycle-automation' ),
				esc_url( $url ),
				esc_html__( 'Restore cart', 'edevrun-customer-lifecycle-automation' )
			),
			'notice'
		);
		wp_safe_redirect( wc_get_cart_url() );
		exit;
	}

	/**
	 * Step 2: the visitor clicked "Restore cart" in this browser.
	 */
	private static function confirm_restore() {
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		$token = (string) WC()->session->get( 'fltd_pending' );
		if ( '' === $token || ! wp_verify_nonce( $nonce, self::nonce_action( 'fltd_restore_cart' ) ) ) {
			wc_add_notice( __( 'This link has expired. Please open the link in your email again.', 'edevrun-customer-lifecycle-automation' ), 'notice' );
			wp_safe_redirect( wc_get_cart_url() );
			exit;
		}
		WC()->session->set( 'fltd_pending', null );
		$cart = self::restore( $token );
		wp_safe_redirect( $cart ? wc_get_checkout_url() : wc_get_cart_url() );
		exit;
	}

	/**
	 * Saved cart that a link may still restore.
	 *
	 * @param string $token Token.
	 * @return array|null
	 */
	private static function find( $token ) {
		$cart = Fltd_Db::row( Fltd_Db::prepare( 'SELECT * FROM %i WHERE token = %s AND status IN (%s, %s) LIMIT 1', Fltd_Db::table( 'carts' ), $token, 'active', 'abandoned' ) );
		return $cart && hash_equals( $cart['token'], $token ) ? $cart : null;
	}

	/**
	 * Restores a cart by token into the current session.
	 *
	 * @param string $token Token.
	 * @return array|null Cart row.
	 */
	public static function restore( $token ) {
		$cart = self::find( $token );
		if ( ! $cart ) {
			return null;
		}
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		WC()->session->set( 'fltd_email', $cart['email'] );
		WC()->session->set( 'fltd_recover', (int) $cart['id'] );
		// Move the row to this session so further edits update it instead of making a new one.
		Fltd_Db::update( 'carts', array( 'session_key' => self::session_key() ), array( 'id' => (int) $cart['id'] ) );
		WC()->cart->empty_cart( false );
		foreach ( self::items( $cart ) as $line ) {
			$product = wc_get_product( $line['variation_id'] ? $line['variation_id'] : $line['product_id'] );
			if ( $product && $product->is_purchasable() ) {
				WC()->cart->add_to_cart( (int) $line['product_id'], max( 1, (int) $line['quantity'] ), (int) $line['variation_id'] );
			}
		}
		if ( WC()->customer && ! is_user_logged_in() && ! WC()->customer->get_billing_email() ) {
			WC()->customer->set_billing_email( $cart['email'] );
			WC()->customer->save();
		}
		return $cart;
	}

	/**
	 * Marks carts when an order is placed: "recovered" when the shopper came back through a cart link,
	 * "ordered" otherwise. Both stop waiting abandoned-cart follow-ups.
	 *
	 * @param WC_Order $order       Order.
	 * @param string   $session_key Session key (defaults to the current session).
	 * @param int      $recover_id  Cart id from a restore link (defaults to the session value).
	 */
	public static function order_placed( $order, $session_key = null, $recover_id = null ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$session    = function_exists( 'WC' ) ? WC()->session : null;
		$key        = null === $session_key ? ( $session ? self::session_key() : '' ) : (string) $session_key;
		$recover_id = null === $recover_id ? ( $session ? (int) $session->get( 'fltd_recover' ) : 0 ) : (int) $recover_id;
		$email      = Fltd_Contacts::norm( $order->get_billing_email() );

		if ( $recover_id ) {
			$cart = self::get( $recover_id );
			if ( $cart && in_array( $cart['status'], array( 'active', 'abandoned' ), true ) ) {
				Fltd_Db::update(
					'carts',
					array(
						'status'   => 'recovered',
						'order_id' => $order->get_id(),
						'updated'  => Fltd_Db::now(),
					),
					array( 'id' => (int) $cart['id'] )
				);
				$order->update_meta_data( '_fltd_recovered_cart', (int) $cart['id'] );
				$order->save();
				$order->add_order_note( __( 'Lifecycle Automation: the customer came back through a saved-cart link and placed this order.', 'edevrun-customer-lifecycle-automation' ) );
			}
		}
		$where = array( 'session_key = %s' );
		$vals  = array( Fltd_Db::table( 'carts' ), $key );
		if ( '' !== $email ) {
			$where[] = 'email = %s';
			$vals[]  = $email;
		}
		$vals[] = 'active';
		$vals[] = 'abandoned';
		$open   = Fltd_Db::col( Fltd_Db::prepare( 'SELECT id FROM %i WHERE (' . implode( ' OR ', $where ) . ') AND status IN (%s, %s)', ...$vals ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed fragments with placeholders.
		foreach ( $open as $id ) {
			Fltd_Db::update(
				'carts',
				array(
					'status'   => 'ordered',
					'order_id' => $order->get_id(),
					'updated'  => Fltd_Db::now(),
				),
				array( 'id' => (int) $id )
			);
		}
		if ( $session ) {
			$session->set( 'fltd_recover', null );
		}
	}

	/**
	 * Marks carts untouched for the set time as abandoned and starts the matching workflows.
	 *
	 * @return int Carts marked.
	 */
	public static function scan() {
		$minutes = (int) Fltd_Settings::value( 'abandon_minutes' );
		$rows    = Fltd_Db::rows( Fltd_Db::prepare( 'SELECT * FROM %i WHERE status = %s AND email <> %s AND updated < %s ORDER BY id ASC LIMIT 200', Fltd_Db::table( 'carts' ), 'active', '', Fltd_Db::now( - $minutes * MINUTE_IN_SECONDS ) ) );
		foreach ( $rows as $row ) {
			Fltd_Db::update(
				'carts',
				array(
					'status'       => 'abandoned',
					'abandoned_at' => Fltd_Db::now(),
				),
				array( 'id' => (int) $row['id'] )
			);
			Fltd_Engine::handle_event(
				'cart_abandoned',
				array(
					'cart_id' => (int) $row['id'],
					'hash'    => $row['cart_hash'],
				)
			);
		}
		// Old carts that never turned into orders are removed after the retention period.
		Fltd_Db::query( Fltd_Db::prepare( 'DELETE FROM %i WHERE status IN (%s, %s) AND updated < %s', Fltd_Db::table( 'carts' ), 'active', 'abandoned', Fltd_Db::now( - DAY_IN_SECONDS * (int) Fltd_Settings::value( 'cart_days' ) ) ) );
		return count( $rows );
	}

	/**
	 * Cart list for the admin.
	 *
	 * @param string $status Filter ('' = all).
	 * @param int    $page   Page.
	 * @return array{rows: array, total: int}
	 */
	public static function list_rows( $status, $page ) {
		$t     = Fltd_Db::table( 'carts' );
		$valid = in_array( $status, array( 'active', 'abandoned', 'recovered', 'ordered' ), true );
		if ( $valid ) {
			$total = (int) Fltd_Db::value( Fltd_Db::prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $t, $status ) );
			$rows  = Fltd_Db::rows( Fltd_Db::prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY updated DESC LIMIT 50 OFFSET %d', $t, $status, ( max( 1, $page ) - 1 ) * 50 ) );
		} else {
			$total = (int) Fltd_Db::value( Fltd_Db::prepare( 'SELECT COUNT(*) FROM %i', $t ) );
			$rows  = Fltd_Db::rows( Fltd_Db::prepare( 'SELECT * FROM %i ORDER BY updated DESC LIMIT 50 OFFSET %d', $t, ( max( 1, $page ) - 1 ) * 50 ) );
		}
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}
}
