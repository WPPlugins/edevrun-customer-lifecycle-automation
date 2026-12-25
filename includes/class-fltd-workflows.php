<?php
/**
 * Workflow storage and config sanitizing.
 *
 * @package Fltd
 */

defined( 'ABSPATH' ) || exit;

/**
 * Workflows repository.
 */
final class Fltd_Workflows {

	/**
	 * Request cache of active workflows by trigger.
	 *
	 * @var array|null
	 */
	private static $active = null;

	/**
	 * Gets one workflow with decoded config.
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$row = Fltd_Db::row( Fltd_Db::prepare( 'SELECT * FROM %i WHERE id = %d', Fltd_Db::table( 'workflows' ), absint( $id ) ) );
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * All workflows.
	 *
	 * @return array
	 */
	public static function all() {
		$rows = Fltd_Db::rows( Fltd_Db::prepare( 'SELECT * FROM %i ORDER BY id DESC', Fltd_Db::table( 'workflows' ) ) );
		return array_map( array( __CLASS__, 'hydrate' ), $rows );
	}

	/**
	 * Active workflows for a trigger.
	 *
	 * @param string $trigger Trigger key.
	 * @return array
	 */
	public static function active_for( $trigger ) {
		if ( null === self::$active ) {
			self::$active = array();
			$rows         = Fltd_Db::rows( Fltd_Db::prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY id ASC', Fltd_Db::table( 'workflows' ), 'active' ) );
			foreach ( $rows as $row ) {
				self::$active[ $row['trigger_type'] ][] = self::hydrate( $row );
			}
		}
		return isset( self::$active[ $trigger ] ) ? self::$active[ $trigger ] : array();
	}

	/**
	 * Clears the request cache.
	 */
	public static function flush() {
		self::$active = null;
	}

	/**
	 * Decodes a row.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function hydrate( $row ) {
		$config        = json_decode( (string) $row['config'], true );
		$row['config'] = self::sanitize_config( is_array( $config ) ? $config : array() );
		$row['id']     = (int) $row['id'];
		$row['runs']   = (int) $row['runs'];
		return $row;
	}

	/**
	 * Saves a workflow.
	 *
	 * @param int    $id     Id (0 = new).
	 * @param string $title  Title.
	 * @param string $status active|paused.
	 * @param array  $config Raw config.
	 * @return int Id.
	 */
	public static function save( $id, $title, $status, $config ) {
		$config = self::sanitize_config( $config );
		$title  = sanitize_text_field( $title );
		$data   = array(
			'title'        => '' !== $title ? mb_substr( $title, 0, 200 ) : __( 'Untitled workflow', 'edevrun-customer-lifecycle-automation' ),
			'status'       => 'active' === $status ? 'active' : 'paused',
			'trigger_type' => $config['trigger']['type'],
			'config'       => wp_json_encode( $config ),
			'updated'      => Fltd_Db::now(),
		);
		self::flush();
		if ( $id && self::get( $id ) ) {
			Fltd_Db::update( 'workflows', $data, array( 'id' => absint( $id ) ) );
			return absint( $id );
		}
		$data['created'] = Fltd_Db::now();
		return Fltd_Db::insert( 'workflows', $data );
	}

	/**
	 * Sets status.
	 *
	 * @param int    $id     Id.
	 * @param string $status active|paused.
	 */
	public static function set_status( $id, $status ) {
		self::flush();
		Fltd_Db::update(
			'workflows',
			array(
				'status'  => 'active' === $status ? 'active' : 'paused',
				'updated' => Fltd_Db::now(),
			),
			array( 'id' => absint( $id ) )
		);
	}

	/**
	 * Deletes a workflow and cancels its waiting steps. Logs stay for the record.
	 *
	 * @param int $id Id.
	 */
	public static function delete( $id ) {
		$id   = absint( $id );
		$runs = Fltd_Db::rows( Fltd_Db::prepare( 'SELECT id, pos FROM %i WHERE workflow_id = %d AND status = %s', Fltd_Db::table( 'runs' ), $id, 'waiting' ) );
		foreach ( $runs as $run ) {
			Fltd_Engine::cancel_run( (int) $run['id'] );
		}
		Fltd_Db::delete( 'workflows', array( 'id' => $id ) );
		self::flush();
	}

	/**
	 * Duplicates a workflow as paused.
	 *
	 * @param int $id Id.
	 * @return int New id.
	 */
	public static function duplicate( $id ) {
		$wf = self::get( $id );
		if ( ! $wf ) {
			return 0;
		}
		$config = $wf['config'];
		unset( $config['recipe'] );
		/* translators: %s: workflow title */
		return self::save( 0, sprintf( __( '%s (copy)', 'edevrun-customer-lifecycle-automation' ), $wf['title'] ), 'paused', $config );
	}

	/**
	 * Notes a finished trigger match.
	 *
	 * @param int $id Id.
	 */
	public static function count_run( $id ) {
		Fltd_Db::query( Fltd_Db::prepare( 'UPDATE %i SET runs = runs + 1, last_run = %s WHERE id = %d', Fltd_Db::table( 'workflows' ), Fltd_Db::now(), absint( $id ) ) );
	}

	/**
	 * Default config for a new workflow.
	 *
	 * @return array
	 */
	public static function blank() {
		return self::sanitize_config( array() );
	}

	/**
	 * Sanitizes a full config with allow-lists.
	 *
	 * @param array $in Raw config.
	 * @return array
	 */
	public static function sanitize_config( $in ) {
		$in       = is_array( $in ) ? $in : array();
		$triggers = Fltd_Catalog::triggers();
		$trig     = isset( $in['trigger'] ) && is_array( $in['trigger'] ) ? $in['trigger'] : array();
		$type     = sanitize_key( $trig['type'] ?? '' );
		if ( ! isset( $triggers[ $type ] ) ) {
			$type = 'order_status_changed';
		}
		$statuses = Fltd_Catalog::order_statuses();
		$from     = sanitize_key( $trig['from'] ?? 'any' );
		$to       = sanitize_key( $trig['to'] ?? 'completed' );
		$out      = array(
			'trigger'       => array(
				'type' => $type,
				'from' => ( 'any' === $from || isset( $statuses[ $from ] ) ) ? $from : 'any',
				'to'   => ( 'any' === $to || isset( $statuses[ $to ] ) ) ? $to : 'any',
				'days' => min( 1095, max( 7, absint( $trig['days'] ?? 90 ) ) ),
			),
			'match'         => ( isset( $in['match'] ) && 'any' === $in['match'] ) ? 'any' : 'all',
			'conditions'    => self::sanitize_conditions( $in['conditions'] ?? array() ),
			'actions'       => self::sanitize_actions( $in['actions'] ?? array() ),
			'transactional' => ! empty( $in['transactional'] ) && 'false' !== $in['transactional'],
		);
		$recipe   = sanitize_key( (string) ( $in['recipe'] ?? '' ) );
		if ( '' !== $recipe ) {
			$out['recipe'] = substr( $recipe, 0, 32 );
		}
		return $out;
	}

	/**
	 * Sanitizes a condition list.
	 *
	 * @param mixed $items Raw list.
	 * @return array
	 */
	public static function sanitize_conditions( $items ) {
		$out  = array();
		$defs = Fltd_Catalog::conditions();
		foreach ( array_slice( is_array( $items ) ? $items : array(), 0, 20 ) as $c ) {
			if ( ! is_array( $c ) ) {
				continue;
			}
			$type = sanitize_key( $c['type'] ?? '' );
			if ( ! isset( $defs[ $type ] ) ) {
				continue;
			}
			$op    = sanitize_key( $c['op'] ?? 'gt' );
			$op    = in_array( $op, array( 'gt', 'lt', 'between' ), true ) ? $op : 'gt';
			$clean = array(
				'type'   => $type,
				'op'     => $op,
				'value'  => '',
				'value2' => '',
				'items'  => array(),
			);
			switch ( $defs[ $type ][1] ) {
				case 'money':
					$clean['value']  = wc_format_decimal( $c['value'] ?? 0, wc_get_price_decimals() );
					$clean['value2'] = wc_format_decimal( $c['value2'] ?? 0, wc_get_price_decimals() );
					break;
				case 'number':
					$clean['value']  = (string) absint( $c['value'] ?? 0 );
					$clean['value2'] = (string) absint( $c['value2'] ?? 0 );
					break;
				case 'products':
				case 'categories':
					$clean['items'] = array_values( array_filter( array_map( 'absint', (array) ( $c['items'] ?? array() ) ) ) );
					break;
				case 'countries':
					$known          = WC()->countries ? WC()->countries->get_countries() : array();
					$clean['items'] = array_values(
						array_filter(
							array_map( 'strtoupper', array_map( 'sanitize_key', (array) ( $c['items'] ?? array() ) ) ),
							function ( $code ) use ( $known ) {
								return isset( $known[ $code ] );
							}
						)
					);
					break;
				case 'gateways':
					$clean['items'] = array_values( array_filter( array_map( 'sanitize_key', (array) ( $c['items'] ?? array() ) ) ) );
					break;
				case 'text':
					$clean['value'] = wc_format_coupon_code( sanitize_text_field( (string) ( $c['value'] ?? '' ) ) );
					break;
				case 'tag':
					$clean['value'] = self::clean_tag( $c['value'] ?? '' );
					break;
			}
			$out[] = $clean;
		}
		return $out;
	}

	/**
	 * Sanitizes an action list.
	 *
	 * @param mixed $items Raw list.
	 * @param int   $depth Nesting depth (branches).
	 * @return array
	 */
	public static function sanitize_actions( $items, $depth = 0 ) {
		$out   = array();
		$defs  = Fltd_Catalog::actions();
		$units = Fltd_Catalog::units();
		foreach ( array_slice( is_array( $items ) ? $items : array(), 0, 20 ) as $a ) {
			if ( ! is_array( $a ) ) {
				continue;
			}
			$type = sanitize_key( $a['type'] ?? '' );
			if ( ! isset( $defs[ $type ] ) ) {
				continue;
			}
			$delay = isset( $a['delay'] ) && is_array( $a['delay'] ) ? $a['delay'] : array();
			$unit  = sanitize_key( $delay['unit'] ?? 'hours' );
			$clean = array(
				'type'  => $type,
				'delay' => array(
					'value' => min( 365, absint( $delay['value'] ?? 0 ) ),
					'unit'  => isset( $units[ $unit ] ) ? $unit : 'hours',
				),
			);
			switch ( $type ) {
				case 'email':
					$clean['subject'] = sanitize_text_field( (string) ( $a['subject'] ?? '' ) );
					$clean['heading'] = sanitize_text_field( (string) ( $a['heading'] ?? '' ) );
					$clean['body']    = wp_kses_post( (string) ( $a['body'] ?? '' ) );
					$clean['button']  = sanitize_text_field( (string) ( $a['button'] ?? '' ) );
					$link             = (string) ( $a['link'] ?? '' );
					$clean['link']    = preg_match( '/^\{[a-z_.]+\}$/', $link ) ? $link : esc_url_raw( $link );
					break;
				case 'coupon':
					$dt                      = sanitize_key( $a['discount_type'] ?? 'percent' );
					$clean['discount_type']  = in_array( $dt, array( 'percent', 'fixed_cart' ), true ) ? $dt : 'percent';
					$amount                  = (float) wc_format_decimal( $a['amount'] ?? 10 );
					$clean['amount']         = wc_format_decimal( 'percent' === $clean['discount_type'] ? min( 100, max( 0, $amount ) ) : max( 0, $amount ), wc_get_price_decimals() );
					$clean['expiry_days']    = min( 365, absint( $a['expiry_days'] ?? 14 ) );
					$clean['prefix']         = substr( preg_replace( '/[^A-Z0-9-]/', '', strtoupper( (string) ( $a['prefix'] ?? '' ) ) ), 0, 12 );
					$clean['min_spend']      = wc_format_decimal( $a['min_spend'] ?? '', wc_get_price_decimals() );
					$clean['individual_use'] = ! empty( $a['individual_use'] ) && 'false' !== $a['individual_use'];
					$clean['free_shipping']  = ! empty( $a['free_shipping'] ) && 'false' !== $a['free_shipping'];
					$clean['shareable']      = ! empty( $a['shareable'] ) && 'false' !== $a['shareable'];
					$clean['uses']           = min( 100, max( 1, absint( $a['uses'] ?? 5 ) ) );
					break;
				case 'order_note':
					$clean['note']     = sanitize_textarea_field( (string) ( $a['note'] ?? '' ) );
					$clean['customer'] = ! empty( $a['customer'] ) && 'false' !== $a['customer'];
					break;
				case 'order_status':
					$st              = sanitize_key( $a['status'] ?? '' );
					$clean['status'] = isset( Fltd_Catalog::order_statuses()[ $st ] ) ? $st : 'completed';
					break;
				case 'add_tag':
				case 'remove_tag':
					$clean['tag'] = self::clean_tag( $a['tag'] ?? '' );
					break;
				case 'webhook':
					$url          = esc_url_raw( trim( (string) ( $a['url'] ?? '' ) ), array( 'https', 'http' ) );
					$clean['url'] = $url;
					break;
				default:
					/**
					 * Sanitizes a Pro action.
					 *
					 * @param array $clean Clean base (type + delay).
					 * @param array $a     Raw action.
					 * @param int   $depth Nesting depth.
					 */
					$clean = apply_filters( 'fltd_sanitize_action', $clean, $a, $depth );
			}
			if ( is_array( $clean ) && ! empty( $clean['type'] ) ) {
				$out[] = $clean;
			}
		}
		return $out;
	}

	/**
	 * Cleans a tag name.
	 *
	 * @param mixed $tag Raw.
	 * @return string
	 */
	public static function clean_tag( $tag ) {
		return substr( sanitize_title( (string) $tag ), 0, 40 );
	}

	/**
	 * Delay of an action in seconds.
	 *
	 * @param array $action Action.
	 * @return int
	 */
	public static function delay_seconds( $action ) {
		$units = Fltd_Catalog::units();
		$v     = absint( $action['delay']['value'] ?? 0 );
		$u     = $action['delay']['unit'] ?? 'hours';
		return $v * ( $units[ $u ] ?? HOUR_IN_SECONDS );
	}
}
