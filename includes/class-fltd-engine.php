<?php
/**
 * Workflow engine: events, runs, delays and step execution.
 *
 * Flow: a WooCommerce hook calls queue_event() -> one async Action Scheduler job (fltd_event) -> handle_event()
 * finds matching active workflows -> start() makes one run per workflow and dedupe key (unique index, so a trigger
 * fires a workflow once) -> execute() runs the steps in order; a step with a delay is scheduled as fltd_run_step.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Engine.
 */
final class Fltd_Engine {

	/**
	 * Events queued in this request (avoid double jobs from two hooks for the same thing).
	 *
	 * @var array
	 */
	private static $queued = array();

	/**
	 * Hooks the Action Scheduler callbacks.
	 */
	public static function init() {
		add_action( 'fltd_event', array( __CLASS__, 'handle_event' ), 10, 2 );
		add_action( 'fltd_run_step', array( __CLASS__, 'run_step' ), 10, 2 );
		add_action( 'fltd_webhook_retry', array( 'Fltd_Webhooks', 'attempt' ), 10, 1 );
	}

	/**
	 * Queues an event for background processing (only when a workflow listens for it).
	 *
	 * @param string $trigger Trigger key.
	 * @param array  $data    Object ids (order_id, from, to, refund_id, user_id, comment_id, cart_id).
	 * @return bool Queued.
	 */
	public static function queue_event( $trigger, $data ) {
		if ( ! Fltd_Workflows::active_for( $trigger ) ) {
			return false;
		}
		$key = $trigger . '|' . wp_json_encode( $data );
		if ( isset( self::$queued[ $key ] ) ) {
			return false;
		}
		self::$queued[ $key ] = true;
		as_enqueue_async_action( 'fltd_event', array( $trigger, $data ), 'edevrun-customer-lifecycle-automation' );
		return true;
	}

	/**
	 * Clears the per-request queue memory (tests).
	 */
	public static function reset_request() {
		self::$queued = array();
	}

	/**
	 * Background handler for an event.
	 *
	 * @param string $trigger Trigger key.
	 * @param array  $data    Data.
	 * @return int[] Run ids started.
	 */
	public static function handle_event( $trigger, $data ) {
		$data    = is_array( $data ) ? $data : array();
		$started = array();
		$ctx     = self::build_context( $trigger, $data );
		if ( null === $ctx ) {
			return $started;
		}
		if ( 'first_order' === $trigger && ! self::is_first_order( $ctx ) ) {
			return $started;
		}
		foreach ( Fltd_Workflows::active_for( $trigger ) as $wf ) {
			if ( ! self::trigger_matches( $wf, $trigger, $data ) ) {
				continue;
			}
			$run = self::start( $wf, $ctx, self::dedupe_key( $trigger, $data, $ctx ) );
			if ( $run ) {
				$started[] = $run;
			}
		}
		return $started;
	}

	/**
	 * Builds the context for an event.
	 *
	 * @param string $trigger Trigger.
	 * @param array  $data    Data.
	 * @return array|null Null when the object is gone.
	 */
	public static function build_context( $trigger, $data ) {
		$ctx = array(
			'trigger' => $trigger,
			'subject' => Fltd_Catalog::subject( $trigger ),
			'email'   => '',
			'user_id' => 0,
		);
		if ( ! empty( $data['order_id'] ) ) {
			$order = wc_get_order( absint( $data['order_id'] ) );
			if ( ! $order || ! ( $order instanceof WC_Order ) || $order instanceof WC_Order_Refund ) {
				return null;
			}
			$ctx['order_id']   = $order->get_id();
			$ctx['email']      = Fltd_Contacts::norm( $order->get_billing_email() );
			$ctx['user_id']    = (int) $order->get_customer_id();
			$ctx['first_name'] = $order->get_billing_first_name();
			if ( ! empty( $data['refund_id'] ) ) {
				$ctx['refund_id'] = absint( $data['refund_id'] );
			}
		}
		if ( ! empty( $data['user_id'] ) && empty( $ctx['order_id'] ) ) {
			$user = get_userdata( absint( $data['user_id'] ) );
			if ( ! $user ) {
				return null;
			}
			$ctx['user_id']    = (int) $user->ID;
			$ctx['email']      = Fltd_Contacts::norm( $user->user_email );
			$ctx['first_name'] = $user->first_name;
		}
		if ( ! empty( $data['email'] ) && '' === $ctx['email'] ) {
			$ctx['email'] = Fltd_Contacts::norm( $data['email'] );
		}
		if ( ! empty( $data['comment_id'] ) ) {
			$comment = get_comment( absint( $data['comment_id'] ) );
			if ( ! $comment ) {
				return null;
			}
			$ctx['comment_id'] = (int) $comment->comment_ID;
			$ctx['product_id'] = (int) $comment->comment_post_ID;
			$ctx['email']      = Fltd_Contacts::norm( $comment->comment_author_email );
			$ctx['user_id']    = (int) $comment->user_id;
			$ctx['first_name'] = $comment->comment_author;
		}
		if ( ! empty( $data['cart_id'] ) ) {
			$cart = Fltd_Carts::get( absint( $data['cart_id'] ) );
			if ( ! $cart ) {
				return null;
			}
			$ctx['cart_id'] = (int) $cart['id'];
			$ctx['email']   = Fltd_Contacts::norm( $cart['email'] );
			$ctx['user_id'] = (int) $cart['user_id'];
		}
		return $ctx;
	}

	/**
	 * Does the workflow's trigger settings match this event?
	 *
	 * @param array  $wf      Workflow.
	 * @param string $trigger Trigger.
	 * @param array  $data    Data.
	 * @return bool
	 */
	public static function trigger_matches( $wf, $trigger, $data ) {
		if ( 'order_status_changed' === $trigger ) {
			$t = $wf['config']['trigger'];
			if ( 'any' !== $t['from'] && ( $data['from'] ?? '' ) !== $t['from'] ) {
				return false;
			}
			if ( 'any' !== $t['to'] && ( $data['to'] ?? '' ) !== $t['to'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Key that makes a trigger fire a workflow once.
	 *
	 * @param string $trigger Trigger.
	 * @param array  $data    Data.
	 * @param array  $ctx     Context.
	 * @return string
	 */
	public static function dedupe_key( $trigger, $data, $ctx ) {
		switch ( $trigger ) {
			case 'order_status_changed':
				return 'os:' . $ctx['order_id'] . ':' . ( $data['from'] ?? '' ) . ':' . ( $data['to'] ?? '' );
			case 'order_refunded':
				return 'or:' . ( $ctx['refund_id'] ?? 0 );
			case 'first_order':
				return 'fo:' . ( $ctx['user_id'] ? 'u' . $ctx['user_id'] : $ctx['email'] );
			case 'account_created':
				return 'ac:' . $ctx['user_id'];
			case 'review_posted':
				return 'rv:' . $ctx['comment_id'];
			case 'cart_abandoned':
				return 'ca:' . $ctx['cart_id'] . ':' . ( $data['hash'] ?? '' );
			case 'customer_inactive':
				return 'in:' . $ctx['email'] . ':' . ( $ctx['order_id'] ?? 0 );
			default:
				return $trigger . ':' . ( $ctx['order_id'] ?? 0 );
		}
	}

	/**
	 * Is the context's order the customer's first (other failed, cancelled and draft orders do not count)?
	 *
	 * @param array $ctx Context.
	 * @return bool
	 */
	public static function is_first_order( $ctx ) {
		if ( empty( $ctx['order_id'] ) ) {
			return false;
		}
		$statuses = array_diff( array_keys( Fltd_Catalog::order_statuses() ), array( 'failed', 'cancelled' ) );
		$self     = (int) $ctx['order_id'];
		$others   = function ( $args ) use ( $statuses, $self ) {
			$ids = wc_get_orders(
				array_merge(
					$args,
					array(
						'status' => $statuses,
						'limit'  => 2,
						'return' => 'ids',
						'type'   => 'shop_order',
					)
				)
			);
			return (bool) array_diff( array_map( 'intval', $ids ), array( $self ) );
		};
		if ( $ctx['user_id'] && $others( array( 'customer_id' => (int) $ctx['user_id'] ) ) ) {
			return false;
		}
		if ( '' === $ctx['email'] ) {
			return (bool) $ctx['user_id'];
		}
		return ! $others( array( 'billing_email' => $ctx['email'] ) );
	}

	/**
	 * Starts a run.
	 *
	 * @param array  $wf    Workflow.
	 * @param array  $ctx   Context.
	 * @param string $key   Dedupe key ('' for a manual run that may repeat).
	 * @return int Run id, 0 when it already ran.
	 */
	public static function start( $wf, $ctx, $key ) {
		$dedupe = '' === $key ? 'manual:' . wp_generate_uuid4() : $wf['id'] . '|' . md5( $key );
		$exists = Fltd_Db::value( Fltd_Db::prepare( 'SELECT id FROM %i WHERE dedupe = %s', Fltd_Db::table( 'runs' ), $dedupe ) );
		if ( $exists ) {
			return 0;
		}
		$ctx['_steps'] = $wf['config']['actions'];
		$run_id        = Fltd_Db::insert(
			'runs',
			array(
				'workflow_id'  => (int) $wf['id'],
				'trigger_type' => $ctx['trigger'],
				'object_id'    => (int) ( $ctx['order_id'] ?? $ctx['cart_id'] ?? $ctx['comment_id'] ?? $ctx['user_id'] ?? 0 ),
				'dedupe'       => $dedupe,
				'email'        => (string) $ctx['email'],
				'status'       => 'running',
				'pos'          => 0,
				'context'      => wp_json_encode( $ctx ),
				'created'      => Fltd_Db::now(),
				'updated'      => Fltd_Db::now(),
			)
		);
		if ( ! $run_id ) {
			return 0;
		}
		$labels = Fltd_Catalog::triggers();
		/* translators: 1: trigger name, 2: what it is about */
		Fltd_Log::add( $run_id, $wf['id'], 'trigger', 'info', sprintf( __( '%1$s: %2$s', 'edevrun-customer-lifecycle-automation' ), $labels[ $ctx['trigger'] ][0] ?? $ctx['trigger'], self::describe( $ctx ) ) );

		$report = array();
		if ( ! Fltd_Conditions::check( $wf['config']['conditions'], $wf['config']['match'], $ctx, $report ) ) {
			$failed = array();
			foreach ( $report as $r ) {
				if ( ! $r[1] ) {
					$failed[] = $r[0];
				}
			}
			self::set_status( $run_id, 'skipped' );
			/* translators: %s: condition names */
			Fltd_Log::add( $run_id, $wf['id'], 'condition', 'skip', sprintf( __( 'Conditions not met: %s.', 'edevrun-customer-lifecycle-automation' ), implode( ', ', $failed ) ) );
			return $run_id;
		}
		if ( empty( $wf['config']['transactional'] ) && '' !== $ctx['email'] && ! Fltd_Contacts::can_market( $ctx['email'] ) ) {
			self::set_status( $run_id, 'skipped' );
			Fltd_Log::add( $run_id, $wf['id'], 'condition', 'skip', __( 'The customer opted out of marketing messages.', 'edevrun-customer-lifecycle-automation' ) );
			return $run_id;
		}
		Fltd_Workflows::count_run( $wf['id'] );
		self::execute( $run_id, 0, false );
		return $run_id;
	}

	/**
	 * Short description of the subject for the log.
	 *
	 * @param array $ctx Context.
	 * @return string
	 */
	public static function describe( $ctx ) {
		if ( ! empty( $ctx['order_id'] ) ) {
			$order = self::order( $ctx );
			/* translators: %s: order number */
			return sprintf( __( 'order #%s', 'edevrun-customer-lifecycle-automation' ), $order ? $order->get_order_number() : $ctx['order_id'] );
		}
		if ( ! empty( $ctx['cart_id'] ) ) {
			/* translators: 1: cart id, 2: email */
			return sprintf( __( 'cart %1$d of %2$s', 'edevrun-customer-lifecycle-automation' ), $ctx['cart_id'], $ctx['email'] );
		}
		if ( ! empty( $ctx['comment_id'] ) ) {
			/* translators: %d: review id */
			return sprintf( __( 'review %d', 'edevrun-customer-lifecycle-automation' ), $ctx['comment_id'] );
		}
		return (string) $ctx['email'];
	}

	/**
	 * Loads a run.
	 *
	 * @param int $run_id Id.
	 * @return array|null
	 */
	public static function get_run( $run_id ) {
		$run = Fltd_Db::row( Fltd_Db::prepare( 'SELECT * FROM %i WHERE id = %d', Fltd_Db::table( 'runs' ), absint( $run_id ) ) );
		if ( $run ) {
			$ctx            = json_decode( (string) $run['context'], true );
			$run['context'] = is_array( $ctx ) ? $ctx : array();
		}
		return $run;
	}

	/**
	 * Sets a run status.
	 *
	 * @param int    $run_id Id.
	 * @param string $status Status.
	 * @param array  $extra  More columns.
	 */
	public static function set_status( $run_id, $status, $extra = array() ) {
		Fltd_Db::update(
			'runs',
			array_merge(
				$extra,
				array(
					'status'  => $status,
					'updated' => Fltd_Db::now(),
				)
			),
			array( 'id' => absint( $run_id ) )
		);
	}

	/**
	 * Runs steps from a position.
	 *
	 * @param int  $run_id     Run.
	 * @param int  $pos        Step index.
	 * @param bool $delay_done The step at $pos already waited.
	 */
	public static function execute( $run_id, $pos, $delay_done ) {
		$run = self::get_run( $run_id );
		if ( ! $run ) {
			return;
		}
		$wf = Fltd_Workflows::get( (int) $run['workflow_id'] );
		if ( ! $wf ) {
			self::set_status( $run_id, 'cancelled' );
			return;
		}
		$ctx   = $run['context'];
		$steps = isset( $ctx['_steps'] ) && is_array( $ctx['_steps'] ) ? $ctx['_steps'] : array();
		$count = count( $steps );
		for ( $i = (int) $pos; $i < $count; $i++ ) {
			$step  = $steps[ $i ];
			$delay = Fltd_Workflows::delay_seconds( $step );
			if ( $delay > 0 && ! ( $i === (int) $pos && $delay_done ) ) {
				$when = time() + $delay;
				as_schedule_single_action( $when, 'fltd_run_step', array( (int) $run_id, $i ), 'edevrun-customer-lifecycle-automation' );
				self::set_status(
					$run_id,
					'waiting',
					array(
						'pos'     => $i,
						'context' => wp_json_encode( $ctx ),
					)
				);
				$labels = Fltd_Catalog::actions();
				/* translators: 1: step name, 2: date and time */
				Fltd_Log::add( $run_id, $wf['id'], 'wait', 'info', sprintf( __( '"%1$s" waits until %2$s.', 'edevrun-customer-lifecycle-automation' ), $labels[ $step['type'] ][0] ?? $step['type'], wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $when ) ) );
				return;
			}
			$stop = self::guard( $ctx );
			if ( '' !== $stop ) {
				self::set_status( $run_id, 'done', array( 'pos' => $i ) );
				Fltd_Log::add( $run_id, $wf['id'], 'guard', 'skip', $stop );
				return;
			}
			/**
			 * Lets a step expand into more steps (Pro: if/else branch). Return an array of steps or null.
			 *
			 * @param array|null $expanded Steps to insert after this one.
			 * @param array      $step     Step.
			 * @param array      $ctx      Context.
			 */
			$expanded = apply_filters( 'fltd_expand_step', null, $step, $ctx );
			if ( is_array( $expanded ) ) {
				array_splice( $steps, $i + 1, 0, $expanded );
				$ctx['_steps'] = $steps;
				$count         = count( $steps );
				/* translators: %d: number of steps */
				Fltd_Log::add( $run_id, $wf['id'], 'branch', 'ok', sprintf( _n( 'Branch chose %d step.', 'Branch chose %d steps.', count( $expanded ), 'edevrun-customer-lifecycle-automation' ), count( $expanded ) ) );
			} else {
				$result = Fltd_Actions::run( $step, $ctx, $run, $wf );
				Fltd_Log::add( $run_id, $wf['id'], $step['type'], $result[0], $result[1] );
			}
			self::set_status(
				$run_id,
				'running',
				array(
					'pos'     => $i + 1,
					'context' => wp_json_encode( $ctx ),
				)
			);
		}
		self::set_status( $run_id, 'done', array( 'pos' => $count ) );
	}

	/**
	 * Reason to stop a run before the next step ('' = go on).
	 *
	 * @param array $ctx Context.
	 * @return string
	 */
	public static function guard( $ctx ) {
		if ( ! empty( $ctx['cart_id'] ) && 'cart_abandoned' === $ctx['trigger'] ) {
			$cart = self::cart( $ctx );
			if ( ! $cart ) {
				return __( 'The cart no longer exists, so the follow-ups stopped.', 'edevrun-customer-lifecycle-automation' );
			}
			if ( in_array( $cart['status'], array( 'recovered', 'ordered' ), true ) ) {
				return __( 'The customer placed the order, so the follow-ups stopped.', 'edevrun-customer-lifecycle-automation' );
			}
		}
		if ( ! empty( $ctx['order_id'] ) && ! self::order( $ctx ) ) {
			return __( 'The order was deleted, so the follow-ups stopped.', 'edevrun-customer-lifecycle-automation' );
		}
		return '';
	}

	/**
	 * Action Scheduler callback for a delayed step (runs once: the run must be waiting at that step).
	 *
	 * @param int $run_id Run.
	 * @param int $pos    Step.
	 */
	public static function run_step( $run_id, $pos ) {
		$run = self::get_run( $run_id );
		if ( ! $run || 'waiting' !== $run['status'] || (int) $run['pos'] !== (int) $pos ) {
			return;
		}
		self::set_status( $run_id, 'running' );
		self::execute( (int) $run_id, (int) $pos, true );
	}

	/**
	 * Cancels a waiting run.
	 *
	 * @param int $run_id Run.
	 * @return bool
	 */
	public static function cancel_run( $run_id ) {
		$run = self::get_run( $run_id );
		if ( ! $run || 'waiting' !== $run['status'] ) {
			return false;
		}
		as_unschedule_action( 'fltd_run_step', array( (int) $run_id, (int) $run['pos'] ), 'edevrun-customer-lifecycle-automation' );
		self::set_status( $run_id, 'cancelled' );
		Fltd_Log::add( $run_id, (int) $run['workflow_id'], 'queue', 'info', __( 'Waiting steps cancelled by the shop.', 'edevrun-customer-lifecycle-automation' ) );
		return true;
	}

	/**
	 * Order of a context (cached per request).
	 *
	 * @param array $ctx Context.
	 * @return WC_Order|null
	 */
	public static function order( $ctx ) {
		if ( empty( $ctx['order_id'] ) ) {
			return null;
		}
		$order = wc_get_order( (int) $ctx['order_id'] );
		return ( $order instanceof WC_Order && ! ( $order instanceof WC_Order_Refund ) ) ? $order : null;
	}

	/**
	 * Cart row of a context.
	 *
	 * @param array $ctx Context.
	 * @return array|null
	 */
	public static function cart( $ctx ) {
		return empty( $ctx['cart_id'] ) ? null : Fltd_Carts::get( (int) $ctx['cart_id'] );
	}

	/**
	 * Webhook payload.
	 *
	 * @param array $ctx Context.
	 * @param array $wf  Workflow.
	 * @param array $run Run.
	 * @return array
	 */
	public static function payload( $ctx, $wf, $run ) {
		$data  = array(
			'event'    => $ctx['trigger'],
			'workflow' => array(
				'id'    => (int) $wf['id'],
				'title' => $wf['title'],
			),
			'run_id'   => (int) $run['id'],
			'site'     => home_url( '/' ),
			'sent_at'  => gmdate( 'c' ),
			'customer' => array(
				'email'      => (string) $ctx['email'],
				'first_name' => (string) ( $ctx['first_name'] ?? '' ),
				'user_id'    => (int) $ctx['user_id'],
				'tags'       => '' !== $ctx['email'] ? Fltd_Contacts::tags( $ctx['email'] ) : array(),
			),
		);
		$order = self::order( $ctx );
		if ( $order ) {
			$items = array();
			foreach ( $order->get_items() as $item ) {
				$items[] = array(
					'product_id' => $item instanceof WC_Order_Item_Product ? $item->get_product_id() : 0,
					'name'       => $item->get_name(),
					'quantity'   => $item->get_quantity(),
					'total'      => wc_format_decimal( $item->get_total(), wc_get_price_decimals() ),
				);
			}
			$data['order'] = array(
				'id'              => $order->get_id(),
				'number'          => (string) $order->get_order_number(),
				'status'          => $order->get_status(),
				'total'           => wc_format_decimal( $order->get_total(), wc_get_price_decimals() ),
				'currency'        => $order->get_currency(),
				'payment_method'  => $order->get_payment_method(),
				'billing_country' => $order->get_billing_country(),
				'coupons'         => $order->get_coupon_codes(),
				'created_at'      => $order->get_date_created() ? $order->get_date_created()->date( 'c' ) : '',
				'items'           => $items,
			);
		}
		$cart = self::cart( $ctx );
		if ( $cart ) {
			$data['cart'] = array(
				'id'       => (int) $cart['id'],
				'status'   => $cart['status'],
				'total'    => wc_format_decimal( $cart['total'], wc_get_price_decimals() ),
				'currency' => $cart['currency'],
				'items'    => Fltd_Carts::items( $cart ),
			);
		}
		if ( ! empty( $ctx['coupon'] ) ) {
			$data['coupon'] = $ctx['coupon'];
		}
		if ( ! empty( $ctx['comment_id'] ) ) {
			$data['review'] = array(
				'id'         => (int) $ctx['comment_id'],
				'product_id' => (int) $ctx['product_id'],
				'rating'     => (int) get_comment_meta( $ctx['comment_id'], 'rating', true ),
			);
		}
		/**
		 * Filters the webhook payload.
		 *
		 * @param array $data Payload.
		 * @param array $ctx  Context.
		 */
		return apply_filters( 'fltd_webhook_payload', $data, $ctx );
	}

	/**
	 * Dry run of a workflow against an order: conditions and the first email, nothing is sent or saved.
	 *
	 * @param array $wf       Workflow.
	 * @param int   $order_id Order.
	 * @return array
	 */
	public static function dry_run( $wf, $order_id ) {
		$ctx = self::build_context( $wf['config']['trigger']['type'], array( 'order_id' => absint( $order_id ) ) );
		if ( null === $ctx ) {
			return array( 'error' => __( 'That order was not found.', 'edevrun-customer-lifecycle-automation' ) );
		}
		$ctx['trigger'] = $wf['config']['trigger']['type'];
		$report         = array();
		$pass           = Fltd_Conditions::check( $wf['config']['conditions'], $wf['config']['match'], $ctx, $report );
		$steps          = array();
		$preview        = '';
		$labels         = Fltd_Catalog::actions();
		foreach ( $wf['config']['actions'] as $a ) {
			$steps[] = array(
				'label' => $labels[ $a['type'] ][0] ?? $a['type'],
				'delay' => Fltd_Workflows::delay_seconds( $a ),
			);
			if ( '' === $preview && 'email' === $a['type'] ) {
				$sample = $ctx;
				if ( empty( $sample['coupon'] ) ) {
					$sample['coupon'] = array(
						'code'    => 'SAMPLE-CODE',
						'amount'  => '10',
						'type'    => 'percent',
						'expires' => time() + 14 * DAY_IN_SECONDS,
					);
				}
				$preview = Fltd_Mailer::render( $a, $sample, empty( $wf['config']['transactional'] ) )['html'];
			}
		}
		return array(
			'pass'       => $pass,
			'conditions' => $report,
			'steps'      => $steps,
			'email'      => $ctx['email'],
			'marketing'  => '' === $ctx['email'] || ! empty( $wf['config']['transactional'] ) || Fltd_Contacts::can_market( $ctx['email'] ),
			'preview'    => $preview,
		);
	}
}
