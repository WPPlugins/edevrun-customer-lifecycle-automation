<?php
/**
 * Names and rules for triggers, conditions and actions (one place for the editor and the sanitizer).
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Catalog.
 */
final class Fltd_Catalog {

	/**
	 * Triggers: key => [label, help, subject] where subject is order, customer, review or cart.
	 *
	 * @return array
	 */
	public static function triggers() {
		$t = array(
			'order_created'        => array( __( 'Order created', 'edevrun-customer-lifecycle-automation' ), __( 'A new order is placed, at checkout or in the admin.', 'edevrun-customer-lifecycle-automation' ), 'order' ),
			'order_status_changed' => array( __( 'Order status changed', 'edevrun-customer-lifecycle-automation' ), __( 'An order moves from one status to another. Pick "Any" to match every status.', 'edevrun-customer-lifecycle-automation' ), 'order' ),
			'order_paid'           => array( __( 'Order paid', 'edevrun-customer-lifecycle-automation' ), __( 'Payment is complete (processing or completed for the first time).', 'edevrun-customer-lifecycle-automation' ), 'order' ),
			'order_refunded'       => array( __( 'Order refunded', 'edevrun-customer-lifecycle-automation' ), __( 'A full or partial refund is made.', 'edevrun-customer-lifecycle-automation' ), 'order' ),
			'first_order'          => array( __( "Customer's first order", 'edevrun-customer-lifecycle-automation' ), __( 'The customer places an order for the first time (by account or billing email).', 'edevrun-customer-lifecycle-automation' ), 'order' ),
			'account_created'      => array( __( 'Customer account created', 'edevrun-customer-lifecycle-automation' ), __( 'A shopper creates an account at checkout or on the My account page.', 'edevrun-customer-lifecycle-automation' ), 'customer' ),
			'review_posted'        => array( __( 'Product review posted', 'edevrun-customer-lifecycle-automation' ), __( 'A product review is published (right away or after you approve it).', 'edevrun-customer-lifecycle-automation' ), 'review' ),
			'cart_abandoned'       => array( __( 'Cart abandoned', 'edevrun-customer-lifecycle-automation' ), __( 'A shopper whose email we know leaves items in the cart and does not order within the time set in Settings.', 'edevrun-customer-lifecycle-automation' ), 'cart' ),
			'customer_inactive'    => array( __( 'Customer inactive', 'edevrun-customer-lifecycle-automation' ), __( 'A customer has not ordered for the number of days you set. Checked once a day.', 'edevrun-customer-lifecycle-automation' ), 'customer' ),
		);
		/**
		 * Filters the trigger catalog.
		 *
		 * @param array $t Triggers.
		 */
		return apply_filters( 'fltd_triggers', $t );
	}

	/**
	 * Conditions: key => [label, value kind, subjects it works with].
	 *
	 * @return array
	 */
	public static function conditions() {
		$c = array(
			'order_total'     => array( __( 'Order or cart total', 'edevrun-customer-lifecycle-automation' ), 'money', array( 'order', 'cart' ) ),
			'product'         => array( __( 'Contains product', 'edevrun-customer-lifecycle-automation' ), 'products', array( 'order', 'cart', 'review' ) ),
			'category'        => array( __( 'Contains product from category', 'edevrun-customer-lifecycle-automation' ), 'categories', array( 'order', 'cart', 'review' ) ),
			'order_count'     => array( __( 'Customer order count', 'edevrun-customer-lifecycle-automation' ), 'number', array( 'order', 'cart', 'customer', 'review' ) ),
			'total_spent'     => array( __( 'Customer total spent', 'edevrun-customer-lifecycle-automation' ), 'money', array( 'order', 'cart', 'customer', 'review' ) ),
			'billing_country' => array( __( 'Billing country', 'edevrun-customer-lifecycle-automation' ), 'countries', array( 'order' ) ),
			'payment_method'  => array( __( 'Payment method', 'edevrun-customer-lifecycle-automation' ), 'gateways', array( 'order' ) ),
			'coupon_used'     => array( __( 'Coupon used', 'edevrun-customer-lifecycle-automation' ), 'text', array( 'order' ) ),
			'has_tag'         => array( __( 'Customer has tag', 'edevrun-customer-lifecycle-automation' ), 'tag', array( 'order', 'cart', 'customer', 'review' ) ),
		);
		return apply_filters( 'fltd_conditions', $c );
	}

	/**
	 * Actions: key => [label, subjects it works with (empty = all)].
	 *
	 * @return array
	 */
	public static function actions() {
		$a = array(
			'email'        => array( __( 'Send email', 'edevrun-customer-lifecycle-automation' ), array() ),
			'coupon'       => array( __( 'Create unique coupon', 'edevrun-customer-lifecycle-automation' ), array() ),
			'order_note'   => array( __( 'Add order note', 'edevrun-customer-lifecycle-automation' ), array( 'order' ) ),
			'order_status' => array( __( 'Change order status', 'edevrun-customer-lifecycle-automation' ), array( 'order' ) ),
			'add_tag'      => array( __( 'Add customer tag', 'edevrun-customer-lifecycle-automation' ), array() ),
			'remove_tag'   => array( __( 'Remove customer tag', 'edevrun-customer-lifecycle-automation' ), array() ),
			'webhook'      => array( __( 'Send webhook', 'edevrun-customer-lifecycle-automation' ), array() ),
		);
		return apply_filters( 'fltd_actions', $a );
	}

	/**
	 * Subject of a trigger.
	 *
	 * @param string $trigger Trigger key.
	 * @return string
	 */
	public static function subject( $trigger ) {
		$t = self::triggers();
		return isset( $t[ $trigger ] ) ? $t[ $trigger ][2] : '';
	}

	/**
	 * Order statuses without the wc- prefix.
	 *
	 * @return array slug => label
	 */
	public static function order_statuses() {
		$out = array();
		foreach ( wc_get_order_statuses() as $key => $label ) {
			$slug         = preg_replace( '/^wc-/', '', $key );
			$out[ $slug ] = $label;
		}
		unset( $out['checkout-draft'] );
		return $out;
	}

	/**
	 * Delay units in seconds.
	 *
	 * @return array
	 */
	public static function units() {
		return array(
			'minutes' => MINUTE_IN_SECONDS,
			'hours'   => HOUR_IN_SECONDS,
			'days'    => DAY_IN_SECONDS,
		);
	}

	/**
	 * Merge tags shown in the editor.
	 *
	 * @return array tag => description
	 */
	public static function merge_tags() {
		return array(
			'{customer.first_name}' => __( 'Customer first name', 'edevrun-customer-lifecycle-automation' ),
			'{customer.email}'      => __( 'Customer email', 'edevrun-customer-lifecycle-automation' ),
			'{order.number}'        => __( 'Order number', 'edevrun-customer-lifecycle-automation' ),
			'{order.total}'         => __( 'Order total', 'edevrun-customer-lifecycle-automation' ),
			'{order.items}'         => __( 'Order items table', 'edevrun-customer-lifecycle-automation' ),
			'{order.date}'          => __( 'Order date', 'edevrun-customer-lifecycle-automation' ),
			'{coupon.code}'         => __( 'Coupon code made by an earlier step', 'edevrun-customer-lifecycle-automation' ),
			'{coupon.amount}'       => __( 'Coupon value', 'edevrun-customer-lifecycle-automation' ),
			'{coupon.expires}'      => __( 'Coupon expiry date', 'edevrun-customer-lifecycle-automation' ),
			'{cart.link}'           => __( 'Link that restores the cart', 'edevrun-customer-lifecycle-automation' ),
			'{cart.items}'          => __( 'Cart items table', 'edevrun-customer-lifecycle-automation' ),
			'{cart.total}'          => __( 'Cart total', 'edevrun-customer-lifecycle-automation' ),
			'{product.name}'        => __( 'Reviewed product name', 'edevrun-customer-lifecycle-automation' ),
			'{review.link}'         => __( 'Review link for the first product in the order', 'edevrun-customer-lifecycle-automation' ),
			'{review.links}'        => __( 'Every product in the order with a review link', 'edevrun-customer-lifecycle-automation' ),
			'{share.links}'         => __( 'Share by email and WhatsApp links with the shop address and code', 'edevrun-customer-lifecycle-automation' ),
			'{shop.name}'           => __( 'Shop name', 'edevrun-customer-lifecycle-automation' ),
			'{shop.url}'            => __( 'Shop address', 'edevrun-customer-lifecycle-automation' ),
			'{unsubscribe.link}'    => __( 'Unsubscribe link', 'edevrun-customer-lifecycle-automation' ),
		);
	}
}
