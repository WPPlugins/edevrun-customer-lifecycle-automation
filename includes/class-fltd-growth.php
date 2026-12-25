<?php
/**
 * Growth: the opt-in "Powered by" credit and the earned review request.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Credit link address and the review request shown only on Lifecycle Automation screens after a real result.
 */
class Fltd_Growth {

	const CREDIT_URL = 'https://edevrun.com/';
	const REVIEW_URL = 'https://wordpress.org/support/plugin/edevrun-customer-lifecycle-automation/reviews/#new-post';
	const OPTION     = 'fltd_review_ask';
	const SNOOZE     = 30 * DAY_IN_SECONDS;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_fltd_review_ask', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Stored answer: state '' (ask), 'done' (reviewed) or 'never'; until = no asking before this time.
	 *
	 * @return array{state:string, until:int}
	 */
	public static function state() {
		$s = get_option( self::OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'state' => in_array( $s['state'] ?? '', array( 'done', 'never' ), true ) ? $s['state'] : '',
			'until' => absint( $s['until'] ?? 0 ),
		);
	}

	/**
	 * The milestone that proves value: a cart came back as an order, or 25 emails went out.
	 *
	 * @return bool
	 */
	public static function milestone() {
		$recovered = (int) Fltd_Db::value( Fltd_Db::prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', Fltd_Db::table( 'carts' ), 'recovered' ) );
		if ( $recovered >= 1 ) {
			return true;
		}
		$emails = (int) Fltd_Db::value( Fltd_Db::prepare( 'SELECT COUNT(*) FROM %i WHERE kind = %s AND outcome = %s', Fltd_Db::table( 'logs' ), 'email', 'ok' ) );
		return $emails >= 25;
	}

	/**
	 * Whether the review request should show now.
	 *
	 * @return bool
	 */
	public static function should_ask() {
		$s = self::state();
		return '' === $s['state'] && time() >= $s['until'] && current_user_can( 'manage_woocommerce' ) && self::milestone(); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's shop manager capability.
	}

	/**
	 * The request (called only from Lifecycle Automation's own admin page).
	 */
	public static function review_notice() {
		if ( ! self::should_ask() ) {
			return;
		}
		echo '<section class="fltd-ask" aria-labelledby="fltd-ask-h"><div class="fltd-ask__text"><h2 id="fltd-ask-h">' . esc_html__( 'Lifecycle Automation is bringing orders back', 'edevrun-customer-lifecycle-automation' ) . '</h2><p>' . esc_html__( 'If it helps your shop, a short review on WordPress.org helps other shop owners find it. It takes a minute.', 'edevrun-customer-lifecycle-automation' ) . '</p></div><form class="fltd-ask__actions" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'fltd_review_ask' );
		echo '<input type="hidden" name="action" value="fltd_review_ask">';
		echo '<button type="submit" name="do" value="review" class="fltd-btn fltd-btn--primary fltd-btn--sm">' . esc_html__( 'Leave a review', 'edevrun-customer-lifecycle-automation' ) . '</button>';
		echo '<button type="submit" name="do" value="later" class="fltd-btn fltd-btn--sm">' . esc_html__( 'Later', 'edevrun-customer-lifecycle-automation' ) . '</button>';
		echo '<button type="submit" name="do" value="never" class="fltd-btn fltd-btn--sm fltd-btn--quiet">' . esc_html__( "Don't ask again", 'edevrun-customer-lifecycle-automation' ) . '</button>';
		echo '</form></section>';
	}

	/**
	 * Records the answer.
	 *
	 * @param string $answer review|later|never.
	 * @return array New state.
	 */
	public static function answer( $answer ) {
		$s = self::state();
		if ( 'review' === $answer ) {
			$s['state'] = 'done';
		} elseif ( 'never' === $answer ) {
			$s['state'] = 'never';
		} else {
			$s['until'] = time() + self::SNOOZE;
		}
		update_option( self::OPTION, $s, false );
		return $s;
	}

	/**
	 * Admin-post handler.
	 */
	public static function handle() {
		check_admin_referer( 'fltd_review_ask' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's shop manager capability.
			wp_die( esc_html__( 'You do not have permission to manage automations.', 'edevrun-customer-lifecycle-automation' ), '', array( 'response' => 403 ) );
		}
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'later';
		self::answer( $do );
		if ( 'review' === $do ) {
			add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_wporg' ) );
			wp_safe_redirect( self::REVIEW_URL );
			exit;
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : Fltd_Admin::url() );
		exit;
	}

	/**
	 * Lets the review answer redirect to wordpress.org.
	 *
	 * @param string[] $hosts Hosts.
	 * @return string[]
	 */
	public static function allow_wporg( $hosts ) {
		$hosts[] = 'wordpress.org';
		return $hosts;
	}
}
