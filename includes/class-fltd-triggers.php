<?php
/**
 * Connects WooCommerce and WordPress events to workflow triggers.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Trigger listeners.
 */
final class Fltd_Triggers {

	/**
	 * Draft statuses that are not real orders yet.
	 *
	 * @var string[]
	 */
	const DRAFTS = array( 'checkout-draft', 'auto-draft', 'draft', 'new' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_new_order', array( __CLASS__, 'order_created' ), 20, 2 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status_changed' ), 20, 4 );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'payment_complete' ), 20, 1 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'refunded' ), 20, 2 );
		add_action( 'woocommerce_created_customer', array( __CLASS__, 'account_created' ), 20, 1 );
		add_action( 'comment_post', array( __CLASS__, 'comment_posted' ), 20, 2 );
		add_action( 'transition_comment_status', array( __CLASS__, 'comment_status' ), 20, 3 );
		add_action( 'fltd_daily', array( __CLASS__, 'scan_inactive' ) );
	}

	/**
	 * New order.
	 *
	 * @param int      $order_id Order id.
	 * @param WC_Order $order    Order.
	 */
	public static function order_created( $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund || in_array( $order->get_status( 'edit' ), self::DRAFTS, true ) ) {
			return;
		}
		Fltd_Engine::queue_event( 'order_created', array( 'order_id' => (int) $order_id ) );
		Fltd_Engine::queue_event( 'first_order', array( 'order_id' => (int) $order_id ) );
		if ( $order->is_paid() ) {
			Fltd_Engine::queue_event( 'order_paid', array( 'order_id' => (int) $order_id ) );
		}
	}

	/**
	 * Status change.
	 *
	 * @param int    $order_id Order id.
	 * @param string $from     Old status.
	 * @param string $to       New status.
	 */
	public static function status_changed( $order_id, $from, $to ) {
		if ( in_array( $from, self::DRAFTS, true ) || in_array( $to, self::DRAFTS, true ) ) {
			return;
		}
		Fltd_Engine::queue_event(
			'order_status_changed',
			array(
				'order_id' => (int) $order_id,
				'from'     => sanitize_key( $from ),
				'to'       => sanitize_key( $to ),
			)
		);
		if ( in_array( $to, wc_get_is_paid_statuses(), true ) ) {
			Fltd_Engine::queue_event( 'order_paid', array( 'order_id' => (int) $order_id ) );
		}
	}

	/**
	 * Payment complete.
	 *
	 * @param int $order_id Order id.
	 */
	public static function payment_complete( $order_id ) {
		Fltd_Engine::queue_event( 'order_paid', array( 'order_id' => (int) $order_id ) );
	}

	/**
	 * Refund.
	 *
	 * @param int $order_id  Order id.
	 * @param int $refund_id Refund id.
	 */
	public static function refunded( $order_id, $refund_id ) {
		Fltd_Engine::queue_event(
			'order_refunded',
			array(
				'order_id'  => (int) $order_id,
				'refund_id' => (int) $refund_id,
			)
		);
	}

	/**
	 * Account created.
	 *
	 * @param int $user_id User id.
	 */
	public static function account_created( $user_id ) {
		Fltd_Engine::queue_event( 'account_created', array( 'user_id' => (int) $user_id ) );
	}

	/**
	 * Is the comment a product review?
	 *
	 * @param WP_Comment|null $comment Comment.
	 * @return bool
	 */
	private static function is_review( $comment ) {
		return $comment && 'product' === get_post_type( (int) $comment->comment_post_ID ) && in_array( $comment->comment_type, array( 'review', 'comment', '' ), true );
	}

	/**
	 * New comment.
	 *
	 * @param int        $comment_id Comment id.
	 * @param int|string $approved   1, 0 or spam.
	 */
	public static function comment_posted( $comment_id, $approved ) {
		if ( 1 === (int) $approved && 'spam' !== $approved && self::is_review( get_comment( $comment_id ) ) ) {
			Fltd_Engine::queue_event( 'review_posted', array( 'comment_id' => (int) $comment_id ) );
		}
	}

	/**
	 * Comment approved later.
	 *
	 * @param string     $new_status New.
	 * @param string     $old_status Old.
	 * @param WP_Comment $comment    Comment.
	 */
	public static function comment_status( $new_status, $old_status, $comment ) {
		if ( 'approved' === $new_status && 'approved' !== $old_status && self::is_review( $comment ) ) {
			Fltd_Engine::queue_event( 'review_posted', array( 'comment_id' => (int) $comment->comment_ID ) );
		}
	}

	/**
	 * Daily scan for customers whose last paid order is N days old (looks at a 7-day window so a missed day
	 * catches up; the dedupe key makes each last order count once).
	 *
	 * @return int Runs started.
	 */
	public static function scan_inactive() {
		$started = 0;
		foreach ( Fltd_Workflows::active_for( 'customer_inactive' ) as $wf ) {
			$days   = (int) $wf['config']['trigger']['days'];
			$end    = time() - $days * DAY_IN_SECONDS;
			$start  = $end - 7 * DAY_IN_SECONDS;
			$orders = wc_get_orders(
				array(
					'status'       => wc_get_is_paid_statuses(),
					'date_created' => $start . '...' . $end,
					'limit'        => 500,
					'orderby'      => 'date',
					'order'        => 'DESC',
					'type'         => 'shop_order',
				)
			);
			$seen   = array();
			foreach ( $orders as $order ) {
				$email = Fltd_Contacts::norm( $order->get_billing_email() );
				if ( '' === $email || isset( $seen[ $email ] ) ) {
					continue;
				}
				$seen[ $email ] = true;
				$newer          = wc_get_orders(
					array(
						'billing_email' => $email,
						'status'        => array_diff( array_keys( Fltd_Catalog::order_statuses() ), array( 'failed', 'cancelled' ) ),
						'date_created'  => '>' . $order->get_date_created()->getTimestamp(),
						'limit'         => 1,
						'return'        => 'ids',
						'type'          => 'shop_order',
					)
				);
				if ( $newer ) {
					continue;
				}
				$ctx = Fltd_Engine::build_context( 'customer_inactive', array( 'order_id' => $order->get_id() ) );
				if ( $ctx && Fltd_Engine::start( $wf, $ctx, Fltd_Engine::dedupe_key( 'customer_inactive', array(), $ctx ) ) ) {
					++$started;
				}
			}
		}
		return $started;
	}
}
