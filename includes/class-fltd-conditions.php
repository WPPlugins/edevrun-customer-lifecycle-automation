<?php
/**
 * Condition checks.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Evaluates conditions against a run context.
 */
final class Fltd_Conditions {

	/**
	 * Checks a list with all/any.
	 *
	 * @param array  $conditions Conditions.
	 * @param string $mode       all|any.
	 * @param array  $ctx        Context.
	 * @param array  $report     Filled with [label, passed] per condition.
	 * @return bool
	 */
	public static function check( $conditions, $mode, $ctx, &$report = array() ) {
		$report = array();
		if ( empty( $conditions ) ) {
			return true;
		}
		$defs = Fltd_Catalog::conditions();
		$any  = false;
		$all  = true;
		foreach ( $conditions as $c ) {
			$ok       = self::one( $c, $ctx );
			$report[] = array( isset( $defs[ $c['type'] ] ) ? $defs[ $c['type'] ][0] : $c['type'], $ok );
			$any      = $any || $ok;
			$all      = $all && $ok;
		}
		return 'any' === $mode ? $any : $all;
	}

	/**
	 * Checks one condition.
	 *
	 * @param array $c   Condition.
	 * @param array $ctx Context.
	 * @return bool
	 */
	public static function one( $c, $ctx ) {
		$order = Fltd_Engine::order( $ctx );
		$cart  = Fltd_Engine::cart( $ctx );
		switch ( $c['type'] ) {
			case 'order_total':
				if ( $order ) {
					$total = (float) $order->get_total();
				} elseif ( $cart ) {
					$total = (float) $cart['total'];
				} else {
					return false;
				}
				return self::compare( $total, $c, true );
			case 'product':
			case 'category':
				$ids = self::product_ids( $ctx, $order, $cart );
				if ( 'product' === $c['type'] ) {
					return (bool) array_intersect( $ids, $c['items'] );
				}
				foreach ( $ids as $pid ) {
					$product = wc_get_product( $pid );
					if ( ! $product ) {
						continue;
					}
					$parent = $product->get_parent_id() ? $product->get_parent_id() : $pid;
					$terms  = wc_get_product_term_ids( $parent, 'product_cat' );
					if ( array_intersect( $terms, $c['items'] ) ) {
						return true;
					}
				}
				return false;
			case 'order_count':
				$stats = self::customer_stats( $ctx );
				return self::compare( $stats['count'], $c, false );
			case 'total_spent':
				$stats = self::customer_stats( $ctx );
				return self::compare( $stats['spent'], $c, true );
			case 'billing_country':
				return $order && in_array( $order->get_billing_country(), $c['items'], true );
			case 'payment_method':
				return $order && in_array( $order->get_payment_method(), $c['items'], true );
			case 'coupon_used':
				if ( ! $order ) {
					return false;
				}
				$codes = array_map( 'wc_format_coupon_code', $order->get_coupon_codes() );
				return '' === $c['value'] ? ! empty( $codes ) : in_array( $c['value'], $codes, true );
			case 'has_tag':
				return '' !== $c['value'] && in_array( $c['value'], Fltd_Contacts::tags( $ctx['email'] ?? '' ), true );
		}
		/**
		 * Evaluates a condition type added by an extension.
		 *
		 * @param bool  $result Result.
		 * @param array $c      Condition.
		 * @param array $ctx    Context.
		 */
		return (bool) apply_filters( 'fltd_check_condition', false, $c, $ctx );
	}

	/**
	 * Compares a number with gt/lt/between. Money is rounded to the store decimals first.
	 *
	 * @param float $value Value.
	 * @param array $c     Condition.
	 * @param bool  $money Round as money.
	 * @return bool
	 */
	public static function compare( $value, $c, $money ) {
		$dp = $money ? wc_get_price_decimals() : 0;
		$v  = round( (float) $value, $dp );
		$a  = round( (float) $c['value'], $dp );
		$b  = round( (float) $c['value2'], $dp );
		switch ( $c['op'] ) {
			case 'lt':
				return $v < $a;
			case 'between':
				return $v >= min( $a, $b ) && $v <= max( $a, $b );
			default:
				return $v > $a;
		}
	}

	/**
	 * Product ids in the subject (parents and variations).
	 *
	 * @param array         $ctx   Context.
	 * @param WC_Order|null $order Order.
	 * @param array|null    $cart  Cart row.
	 * @return int[]
	 */
	public static function product_ids( $ctx, $order, $cart ) {
		$ids = array();
		if ( $order ) {
			foreach ( $order->get_items() as $item ) {
				if ( $item instanceof WC_Order_Item_Product ) {
					$ids[] = (int) $item->get_product_id();
					$ids[] = (int) $item->get_variation_id();
				}
			}
		} elseif ( $cart ) {
			foreach ( Fltd_Carts::items( $cart ) as $line ) {
				$ids[] = (int) $line['product_id'];
				$ids[] = (int) $line['variation_id'];
			}
		} elseif ( ! empty( $ctx['product_id'] ) ) {
			$ids[] = (int) $ctx['product_id'];
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Paid order count and total spent for the context's customer (account or billing email).
	 *
	 * @param array $ctx Context.
	 * @return array{count:int, spent:float}
	 */
	public static function customer_stats( $ctx ) {
		$args = array(
			'status' => wc_get_is_paid_statuses(),
			'limit'  => 500,
			'type'   => 'shop_order',
		);
		if ( ! empty( $ctx['user_id'] ) ) {
			$args['customer_id'] = absint( $ctx['user_id'] );
		} elseif ( ! empty( $ctx['email'] ) ) {
			$args['billing_email'] = $ctx['email'];
		} else {
			return array(
				'count' => 0,
				'spent' => 0.0,
			);
		}
		$count = 0;
		$spent = 0.0;
		foreach ( wc_get_orders( $args ) as $o ) {
			++$count;
			$spent += (float) $o->get_total() - (float) $o->get_total_refunded();
		}
		return array(
			'count' => $count,
			'spent' => round( $spent, wc_get_price_decimals() ),
		);
	}
}
