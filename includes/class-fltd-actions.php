<?php
/**
 * Runs one action.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Action runner.
 */
final class Fltd_Actions {

	/**
	 * Runs an action.
	 *
	 * @param array $action Action config.
	 * @param array $ctx    Context (changed in place, e.g. a new coupon).
	 * @param array $run    Run row.
	 * @param array $wf     Workflow.
	 * @return array{0:string,1:string} [outcome ok|fail|skip|info, message].
	 */
	public static function run( $action, &$ctx, $run, $wf ) {
		$order = Fltd_Engine::order( $ctx );
		switch ( $action['type'] ) {
			case 'email':
				return self::email( $action, $ctx, $wf );
			case 'coupon':
				return self::coupon( $action, $ctx, $run, $wf );
			case 'order_note':
				if ( ! $order ) {
					return array( 'skip', __( 'No order in this run, so no note was added.', 'edevrun-customer-lifecycle-automation' ) );
				}
				$order->add_order_note( Fltd_Mailer::merge( $action['note'], $ctx, false ), $action['customer'] ? 1 : 0 );
				return array( 'ok', __( 'Order note added.', 'edevrun-customer-lifecycle-automation' ) );
			case 'order_status':
				if ( ! $order ) {
					return array( 'skip', __( 'No order in this run, so the status was not changed.', 'edevrun-customer-lifecycle-automation' ) );
				}
				if ( $order->has_status( $action['status'] ) ) {
					return array( 'skip', __( 'The order already had this status.', 'edevrun-customer-lifecycle-automation' ) );
				}
				/* translators: %s: workflow title */
				$order->update_status( $action['status'], sprintf( __( 'Status changed by the Lifecycle Automation workflow "%s".', 'edevrun-customer-lifecycle-automation' ), $wf['title'] ) );
				/* translators: %s: status name */
				return array( 'ok', sprintf( __( 'Order status changed to %s.', 'edevrun-customer-lifecycle-automation' ), wc_get_order_status_name( $action['status'] ) ) );
			case 'add_tag':
			case 'remove_tag':
				if ( empty( $ctx['email'] ) ) {
					return array( 'skip', __( 'No customer email in this run.', 'edevrun-customer-lifecycle-automation' ) );
				}
				$add     = 'add_tag' === $action['type'];
				$changed = Fltd_Contacts::set_tag( $ctx['email'], $action['tag'], $add );
				if ( ! $changed ) {
					return array( 'skip', $add ? __( 'The customer already had this tag.', 'edevrun-customer-lifecycle-automation' ) : __( 'The customer did not have this tag.', 'edevrun-customer-lifecycle-automation' ) );
				}
				/* translators: %s: tag */
				return array( 'ok', sprintf( $add ? __( 'Tag "%s" added.', 'edevrun-customer-lifecycle-automation' ) : __( 'Tag "%s" removed.', 'edevrun-customer-lifecycle-automation' ), $action['tag'] ) );
			case 'webhook':
				return Fltd_Webhooks::queue( (int) $run['id'], (int) $wf['id'], $action['url'], Fltd_Engine::payload( $ctx, $wf, $run ) );
		}
		/**
		 * Runs an action type added by an extension (Pro: sms).
		 *
		 * @param array|null $result null when not handled, else [outcome, message].
		 * @param array      $action Action.
		 * @param array      $ctx    Context.
		 * @param array      $run    Run.
		 * @param array      $wf     Workflow.
		 */
		$result = apply_filters( 'fltd_run_action', null, $action, $ctx, $run, $wf );
		return is_array( $result ) ? $result : array( 'skip', __( 'This step type is not available on this site.', 'edevrun-customer-lifecycle-automation' ) );
	}

	/**
	 * May a marketing message go to this run's customer?
	 *
	 * @param array $ctx Context.
	 * @param array $wf  Workflow.
	 * @return bool
	 */
	public static function allowed( $ctx, $wf ) {
		if ( ! empty( $wf['config']['transactional'] ) ) {
			return true;
		}
		return Fltd_Contacts::can_market( $ctx['email'] ?? '' );
	}

	/**
	 * Email step.
	 *
	 * @param array $action Action.
	 * @param array $ctx    Context.
	 * @param array $wf     Workflow.
	 * @return array
	 */
	private static function email( $action, $ctx, $wf ) {
		$to = $ctx['email'] ?? '';
		if ( ! is_email( $to ) ) {
			return array( 'skip', __( 'No customer email in this run, so nothing was sent.', 'edevrun-customer-lifecycle-automation' ) );
		}
		if ( ! self::allowed( $ctx, $wf ) ) {
			return array( 'skip', __( 'The customer opted out of marketing emails, so this email was not sent.', 'edevrun-customer-lifecycle-automation' ) );
		}
		$marketing = empty( $wf['config']['transactional'] );
		$sent      = Fltd_Mailer::send( $to, $action, $ctx, $marketing );
		$subject   = wp_strip_all_tags( Fltd_Mailer::merge( $action['subject'], $ctx, false ) );
		if ( ! $sent ) {
			/* translators: %s: subject */
			return array( 'fail', sprintf( __( 'Email "%s" could not be handed to the mail server.', 'edevrun-customer-lifecycle-automation' ), $subject ) );
		}
		/* translators: 1: subject, 2: email address */
		return array( 'ok', sprintf( __( 'Email "%1$s" sent to %2$s.', 'edevrun-customer-lifecycle-automation' ), $subject, $to ) );
	}

	/**
	 * Coupon step: unique code, single use, limited to the customer's email.
	 *
	 * @param array $action Action.
	 * @param array $ctx    Context.
	 * @param array $run    Run.
	 * @param array $wf     Workflow.
	 * @return array
	 */
	private static function coupon( $action, &$ctx, $run, $wf ) {
		$code = self::unique_code( $action['prefix'] );
		if ( '' === $code ) {
			return array( 'fail', __( 'Could not find a free coupon code. Try a different prefix.', 'edevrun-customer-lifecycle-automation' ) );
		}
		$coupon = new WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( $action['discount_type'] );
		$coupon->set_amount( $action['amount'] );
		$shared = ! empty( $action['shareable'] );
		// A shared code (for friends) works for several people, once each; a personal code works once, for one email.
		$coupon->set_usage_limit( $shared ? max( 1, (int) ( $action['uses'] ?? 5 ) ) : 1 );
		$coupon->set_usage_limit_per_user( 1 );
		$coupon->set_individual_use( ! empty( $action['individual_use'] ) );
		$coupon->set_free_shipping( ! empty( $action['free_shipping'] ) );
		if ( (float) $action['min_spend'] > 0 ) {
			$coupon->set_minimum_amount( $action['min_spend'] );
		}
		if ( ! $shared && ! empty( $ctx['email'] ) ) {
			$coupon->set_email_restrictions( array( $ctx['email'] ) );
		}
		$expires = 0;
		if ( $action['expiry_days'] > 0 ) {
			$expires = strtotime( 'tomorrow', time() + DAY_IN_SECONDS * (int) $action['expiry_days'] ) - 1;
			$coupon->set_date_expires( $expires );
		}
		/* translators: 1: workflow title, 2: run number */
		$coupon->set_description( sprintf( __( 'Made by the Lifecycle Automation workflow "%1$s" (run %2$d).', 'edevrun-customer-lifecycle-automation' ), $wf['title'], (int) $run['id'] ) );
		$coupon->update_meta_data( '_fltd_run', (int) $run['id'] );
		$coupon->save();
		if ( ! $coupon->get_id() ) {
			return array( 'fail', __( 'The coupon could not be saved.', 'edevrun-customer-lifecycle-automation' ) );
		}
		$ctx['coupon'] = array(
			'id'      => $coupon->get_id(),
			'code'    => $code,
			'amount'  => $action['amount'],
			'type'    => $action['discount_type'],
			'expires' => $expires,
		);
		if ( $shared ) {
			$ctx['coupon']['shared'] = true;
			/* translators: 1: coupon code, 2: number of people */
			return array( 'ok', sprintf( __( 'Shareable coupon %1$s created: up to %2$d people, once each.', 'edevrun-customer-lifecycle-automation' ), $code, (int) $coupon->get_usage_limit() ) );
		}
		/* translators: %s: coupon code */
		return array( 'ok', sprintf( __( 'Coupon %s created for this customer only, single use.', 'edevrun-customer-lifecycle-automation' ), $code ) );
	}

	/**
	 * A code no other coupon uses.
	 *
	 * @param string $prefix Prefix.
	 * @return string Empty when none was found.
	 */
	public static function unique_code( $prefix ) {
		for ( $i = 0; $i < 10; $i++ ) {
			$code = ( '' !== $prefix ? $prefix . '-' : '' ) . strtoupper( wp_generate_password( 8, false, false ) );
			if ( ! wc_get_coupon_id_by_code( $code ) ) {
				return $code;
			}
		}
		return '';
	}
}
